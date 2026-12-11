<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Planning;

use Generator;
use InvalidArgumentException;
use RuntimeException;

/**
 * Class ArchiveLinks
 */
final readonly class ArchiveLinks
{
    private const string QUOTE_MARKER = '[ ]{0,3}>[ \t]?';
    private const string FENCE_OPENING = '~^(`{3,}+)[^`]*$|^(\x7e{3,}+).*~D';
    private const string INLINE_OPAQUE = <<<'REGEX'
        \\[\\`|<] (*SKIP)(*F)
        | (?<comment><!--(?s:.*?)-->) (*SKIP)(*F)
        | (?<!`)(?<ticks>`++) (?> (?&comment) | [^`<]++ | < | `++ )*? (?<!`)\k<ticks>(?!`) (*SKIP)(*F)
        REGEX;
    private const string INLINE_LINK = '@'.self::INLINE_OPAQUE.<<<'REGEX'
        | (?<prefix>!?\[[^\]]*\]\((?<angle><)?)
          (?<target>(?(angle)[^<>\r\n]*|[^\s)]+))(?(angle)>)
          (?:\h+(?:"(?:[^"\\\n]|\\.)*"|'(?:[^'\\\n]|\\.)*'|\((?:[^()\\\n]|\\.)*\)))?\)
        @xmu
        REGEX;

    /**
     * @var array<string, true>
     */
    private array $documents;

    /**
     * Constructs ArchiveLinks
     */
    public function __construct(private string $root)
    {
        $this->documents = $this->documents();
    }

    /**
     * Stages affected Markdown edits at their eventual paths before any move happens
     *
     * @phpstan-param  array<string, string> $moves
     * @phpstan-return array<string, string>
     */
    public function rewrites(array $moves): array
    {
        if (array_diff_key($moves, $this->documents) !== []) {
            throw new InvalidArgumentException('cannot move an ignored planning record');
        }
        $this->checkDestinations(array_values($moves));
        $rewrites = [];
        foreach (array_keys($this->documents) as $source) {
            $destination = $moves[$source] ?? $source;
            $text        = Markdown::read($source);
            $rewritten   = $this->rewrite($text, $source, $destination, $moves);
            if ($rewritten !== $text) {
                if (!is_writable($source)) {
                    throw new RuntimeException('Cannot rewrite Markdown links in '.$source);
                }
                $rewrites[$destination] = $rewritten;
            }
        }

        return $rewrites;
    }

    /**
     * Checks every proposed refresh write against the same Git scope as link rewrites
     *
     * @phpstan-param list<string> $paths
     * @phpstan-param array<string, string> $moves
     */
    public function checkRefreshPaths(array $paths, array $moves): void
    {
        foreach ($paths as $path) {
            if (!isset($this->documents[$path]) && !in_array($path, $moves, true)) {
                $relative = substr($path, strlen($this->root) + 1);
                throw new InvalidArgumentException('cannot refresh Markdown outside archive Git scope: '.$relative);
            }
        }
    }

    /**
     * Checks prospective archive paths against the checkout's Git ignore rules
     *
     * @phpstan-param list<string> $destinations
     */
    private function checkDestinations(array $destinations): void
    {
        $command = ['git', '-c', 'safe.directory='.$this->root, 'check-ignore', '--no-index', '--'];
        foreach ($destinations as $destination) {
            $command[] = substr($destination, strlen($this->root) + 1);
        }
        $process = proc_open($command, [1 => ['file', '/dev/null', 'w']], $pipes, $this->root);
        if ($process === false) {
            throw new RuntimeException('Cannot check archive destinations with Git');
        }
        $status = proc_close($process);
        if ($status === 0) {
            throw new InvalidArgumentException('an archive destination is ignored by Git');
        }
        if ($status !== 1) {
            throw new RuntimeException('Cannot check archive destinations with Git');
        }
    }

    /**
     * Lists tracked and unignored regular Markdown files from the exact checkout
     *
     * @phpstan-return array<string, true>
     */
    private function documents(): array
    {
        $command = [
            'git', '-c', 'safe.directory='.$this->root, 'ls-files', '--cached', '--others', '--exclude-standard', '-z'
        ];
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes, $this->root);
        if ($process === false) {
            throw new RuntimeException('Cannot list checkout Markdown with Git');
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0 || $output === false) {
            throw new RuntimeException('Cannot list checkout Markdown with Git');
        }
        $paths = [];
        foreach (array_unique(explode("\0", $output)) as $name) {
            $path = $this->root.'/'.$name;
            if (str_ends_with($name, '.md') && is_file($path) && realpath($path) === $path) {
                $paths[$path] = true;
            }
        }

        return $paths;
    }

    /**
     * Updates affected links one inline block at a time
     *
     * @phpstan-param array<string, string> $moves
     */
    private function rewrite(string $text, string $source, string $destination, array $moves): string
    {
        $rewritten = '';
        foreach ($this->blocks($text) as [$block, $inline]) {
            if (!$inline) {
                $rewritten .= $block;
                continue;
            }
            $updated = preg_replace_callback(
                self::INLINE_LINK,
                fn (array $matches): string => $this->rebase($matches, $source, $destination, $moves),
                $block
            );
            if ($updated === null) {
                throw new RuntimeException('Cannot rebase Markdown links in '.$source);
            }
            $rewritten .= $updated;
        }

        return $rewritten;
    }

    /**
     * Returns inline blocks and opaque Markdown regions
     *
     * @phpstan-return Generator<int, array{string, bool}>
     */
    private function blocks(string $text): Generator
    {
        $paragraph     = [];
        $quoteDepth    = 0;
        $itemIndent    = 0;
        $itemQuotes    = 0;
        $bodyIndent    = 0;
        $nextLine      = 0;
        $commentEnd    = 0;
        $fence         = '';
        $fencePrefix   = '';
        $fenceBlank    = '';
        $wideTable     = false;
        foreach (explode("\n", $text) as $index => $line) {
            $original = ($index === 0 ? '' : "\n").$line;
            $lineStart = $nextLine;
            $lineEnd   = $lineStart + strlen($line);
            $nextLine  = $lineEnd + 1;
            if ($commentEnd > $lineStart) {
                if ($commentEnd > $lineEnd) {
                    yield [$original, false];
                    continue;
                }
                $length = $commentEnd - $lineStart;
                yield [substr($original, 0, $length + 1), false];
                $line = substr($line, $length);
                $original = $line;
                $lineStart = $commentEnd;
            }
            // Expand tabs for block decisions only; link matching and output use the original bytes.
            $line = $this->expandTabs($line);
            if ($fence !== '') {
                if (preg_match('~^(?:'.$fencePrefix.'(.*)|'.$fenceBlank.')$~D', $line, $inFence) === 1) {
                    yield [$original, false];
                    $closing = preg_quote($fence, '~').preg_quote($fence[0], '~').'*';
                    if (preg_match('~^[ ]{0,3}'.$closing.'[ \t]*$~D', $inFence[1] ?? '') === 1) {
                        $fence = '';
                    }
                    continue;
                }
                $fence      = '';
                $itemIndent = 0;
                $wideTable  = false;
            }

            $beforeItem = '(?:'.self::QUOTE_MARKER.'){'.$itemQuotes.'}';
            $inItemQuote = false;
            if (
                $itemIndent > 0 && preg_match(
                    '~^'.$beforeItem.'[ ]{'.$itemIndent.'}((?:'.self::QUOTE_MARKER.')+)([ ]*)~',
                    $line,
                    $prefixes
                ) === 1
            ) {
                $inItemQuote = true;
            } else {
                preg_match('~^((?:'.self::QUOTE_MARKER.')*)([ ]*)~', $line, $prefixes);
            }
            $depth    = substr_count($prefixes[1], '>') + ($inItemQuote ? $itemQuotes : 0);
            $indent   = strlen($prefixes[2]) + ($inItemQuote ? $itemIndent : 0);
            $content  = substr($line, strlen($prefixes[0]));
            // Fewer quote markers can be a lazy paragraph continuation, not a new block.
            $newQuote = $depth > $quoteDepth;
            $relative = $indent;
            if (($inItemQuote || !$newQuote) && $indent >= $itemIndent) {
                $relative -= $itemIndent;
            }

            $blank = trim($content, " \t\r") === '';
            $startsComment = $relative <= 3 && str_starts_with($content, '<!--');
            $opensFence = $relative <= 3 && preg_match(self::FENCE_OPENING, $content, $opening) === 1;
            if ($depth < $quoteDepth || $indent < $itemIndent || ($blank && !$newQuote)) {
                $wideTable = false;
            } elseif (!$newQuote && count($paragraph) === 1 && $this->tableColumns($paragraph[0][1], $content) > 1) {
                yield from $this->tableRow($paragraph[0][0]);
                $paragraph = [];
                $wideTable = true;
            }
            // MkDocs consumes the rest of a multi-column table's block as rows, even without pipes.
            // SuperFences replaces a fence in that block with one row; keep its source bytes opaque.
            if ($wideTable && !$startsComment && (!$opensFence || $newQuote)) {
                yield from $this->tableRow($original);
                continue;
            }

            // Python-Markdown strips four columns per list or extension body before testing for code.
            $bodyColumns = $inItemQuote ? strlen($prefixes[2]) : $indent - ($newQuote ? 0 : $bodyIndent);
            if (!$blank && !$inItemQuote && ($newQuote || $indent < $bodyIndent) && $depth >= $quoteDepth) {
                $bodyIndent = $newQuote ? 0 : intdiv($indent, 4) * 4;
            }
            if (($paragraph === [] || $newQuote) && $bodyColumns >= 4) {
                if ($paragraph !== []) {
                    yield from $this->inlineBlocks($paragraph);
                    $paragraph = [];
                }
                $quoteDepth = $depth;
                yield [$original, false];
                continue;
            }
            if ($bodyColumns < 4 && str_starts_with($content, '<!--')) {
                // A standalone comment splits paragraphs even with no adjacent blank line.
                $raw = ltrim($original, "\n");
                $open = strpos($raw, '<!--');
                $end = $open === false ? false : strpos($text, '-->', $lineStart + $open + 4);
                if ($end !== false) {
                    if ($paragraph !== []) {
                        yield from $this->inlineBlocks($paragraph);
                        $paragraph = [];
                    }
                    $commentEnd = $end + 3;
                    $quoteDepth = $depth;
                    $wideTable  = false;
                    if ($commentEnd >= $lineEnd) {
                        yield [$original, false];
                        continue;
                    }
                    $length = $commentEnd - $lineStart + (int) str_starts_with($original, "\n");
                    yield [substr($original, 0, $length), false];
                    $original = substr($original, $length);
                    $content = ltrim($this->expandTabs($original));
                    $blank = $content === '';
                }
            }

            $separator = $blank || ($relative <= 3 && preg_match(
                '~^(?:=+|-+|(?:\*[ \t]*){3,}|(?:_[ \t]*){3,}|(?:-[ \t]*){3,})[ \t]*$~D',
                $content
            ) === 1);
            $newItem   = false;
            $outdent   = !$newQuote && $indent < $itemIndent;
            if (!$separator && ($relative <= 3 || $outdent)) {
                // An ordered list with a start other than 1 cannot interrupt a paragraph.
                $canStart = $paragraph === [] || $newQuote || $outdent;
                $number   = $canStart ? '[0-9]{1,9}' : '0{0,8}1';
                $padding  = $canStart ? '(?:[ \t]+|$)' : '[ \t]+(?=\S)';
                if (preg_match('~^(?:[-+*]|'.$number.'[.)])'.$padding.'~D', $content, $marker) === 1) {
                    $newItem    = true;
                    $itemIndent = $indent + strlen($marker[0]);
                    $itemQuotes = $depth;
                    $bodyIndent = (intdiv($indent, 4) + 1) * 4;
                    $content    = substr($content, strlen($marker[0]));
                    preg_match('~^(?:'.self::QUOTE_MARKER.')*~', $content, $nestedQuote);
                    $depth   += substr_count($nestedQuote[0], '>');
                    $content  = substr($content, strlen($nestedQuote[0]));
                }
            }

            $bodyOpening = $bodyColumns < 4 && preg_match('~^(?:(?:!!!|\?\?\?\+?) +[\w-]+|=== +")~', $content) === 1;
            if ($bodyOpening) {
                $bodyIndent = $indent + 4;
            }
            $heading = ($newItem || $relative <= 3) && preg_match('~^#{1,6}(?:[ \t]|$)~D', $content) === 1;
            if ($newItem) {
                $opensFence = preg_match(self::FENCE_OPENING, $content, $opening) === 1;
            }
            if ($newQuote || $newItem || $separator || $heading || $opensFence || $bodyOpening) {
                if ($paragraph !== []) {
                    yield from $this->inlineBlocks($paragraph);
                    $paragraph = [];
                }
            }
            if ($paragraph === []) {
                $quoteDepth = $depth;
                if (!$newItem && !$inItemQuote && ($newQuote || (!$separator && $indent < $itemIndent))) {
                    $itemIndent = 0;
                }
            }
            if ($opensFence) {
                $fence = $opening[1] !== '' ? $opening[1] : $opening[2];
                $outerQuotes = $itemIndent === 0 ? $depth : $itemQuotes;
                $innerQuotes = max(0, $depth - $outerQuotes);
                $outerPrefix = '(?:'.self::QUOTE_MARKER.'){'.$outerQuotes.'}';
                $fencePrefix = $outerPrefix.'[ ]{'.$itemIndent.'}(?:'.self::QUOTE_MARKER.'){'.$innerQuotes.'}';
                $fenceBlank  = $innerQuotes === 0 ? $outerPrefix.'[ \t]*' : $fencePrefix.'[ \t]*';
            }
            if ($separator || $opensFence || $heading || $bodyOpening) {
                yield [$original, $heading || $bodyOpening];
            } else {
                $paragraph[] = [$original, $content];
            }
        }
        if ($paragraph !== []) {
            yield from $this->inlineBlocks($paragraph);
        }
    }

    /**
     * Returns a wrapped paragraph or the separate inline cells of a pipe table
     *
     * @phpstan-param  non-empty-list<array{string, string}> $paragraph
     * @phpstan-return Generator<int, array{string, bool}>
     */
    private function inlineBlocks(array $paragraph): Generator
    {
        if (!$this->isTable($paragraph)) {
            yield [implode('', array_column($paragraph, 0)), true];

            return;
        }
        foreach ($paragraph as [$original]) {
            yield from $this->tableRow($original);
        }
    }

    /**
     * Returns each table cell and its delimiter without changing the original bytes
     *
     * @phpstan-return Generator<int, array{string, bool}>
     */
    private function tableRow(string $row): Generator
    {
        foreach ($this->splitCells($row) as $column => $cell) {
            if ($column !== 0) {
                yield ['|', false];
            }
            yield [$cell, true];
        }
    }

    /**
     * Checks for a pipe table in a buffered paragraph
     *
     * @phpstan-param non-empty-list<array{string, string}> $paragraph
     */
    private function isTable(array $paragraph): bool
    {
        $columns = $this->tableColumns($paragraph[0][1], $paragraph[1][1] ?? '');
        if ($columns === 0) {
            return false;
        }
        // Common's Markdown renderer requires a border on every row of a one-column table.
        if ($columns === 1) {
            foreach ($paragraph as [, $content]) {
                $cells = $this->splitCells(trim($content));
                if (count($cells) === 1 || ($cells[0] !== '' && end($cells) !== '')) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Returns the number of table columns when header and divider agree
     */
    private function tableColumns(string $header, string $divider): int
    {
        $divider = trim($divider);
        if ($divider === '' || strspn($divider, ' |:-') !== strlen($divider)) {
            return 0;
        }
        $headerCells = $this->splitCells(trim($header));
        $bordered    = $headerCells[0] === '' || end($headerCells) === '';
        $columns     = $this->columnCount($headerCells, $bordered);

        return $columns === $this->columnCount(explode('|', $divider), $bordered) ? $columns : 0;
    }

    /**
     * Returns the number of columns without optional border pipes
     *
     * @phpstan-param non-empty-list<string> $cells
     */
    private function columnCount(array $cells, bool $bordered): int
    {
        $count = count($cells);
        if ($bordered && $count > 1) {
            $count -= (int) ($cells[0] === '');
            $count -= (int) ($count > 1 && end($cells) === '');
        }

        return $count;
    }

    /**
     * Returns the cells separated by pipes outside escapes, comments and code spans
     *
     * @phpstan-return non-empty-list<string>
     */
    private function splitCells(string $row): array
    {
        $cells = preg_split('@'.self::INLINE_OPAQUE.'| \\| @x', $row);
        if ($cells === false) {
            throw new RuntimeException('Cannot split Markdown table cells');
        }

        return $cells;
    }

    /**
     * Returns a line with tabs expanded to four-column stops for block parsing
     */
    private function expandTabs(string $line): string
    {
        $segments = explode("\t", $line);
        $expanded = array_shift($segments);
        foreach ($segments as $segment) {
            $expanded .= str_repeat(' ', 4 - strlen($expanded) % 4).$segment;
        }

        return $expanded;
    }

    /**
     * Updates one affected local link while keeping its original fragment and title
     *
     * @phpstan-param array<int|string, string> $matches
     * @phpstan-param array<string, string> $moves
     */
    private function rebase(array $matches, string $source, string $destination, array $moves): string
    {
        $link   = $matches[0];
        $target = $matches['target'];
        $parts = explode('#', $target, 2);
        $path  = $parts[0];
        if ($path === '' || preg_match('~^(?:/|[a-z][a-z0-9+.-]*:)~i', $path) === 1) {
            return $link;
        }
        $original = PlanningFiles::normalize(dirname($source).'/'.$path);
        $moved    = $moves[$original] ?? $original;
        if ($source === $destination && $original === $moved) {
            return $link;
        }
        $from = explode('/', dirname($destination));
        $to   = explode('/', $moved);
        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }
        $relative = str_repeat('../', count($from)).implode('/', $to);
        if ($relative === '') {
            $relative = '.';
        }
        if (isset($parts[1])) {
            $relative .= '#'.$parts[1];
        }

        return substr_replace($link, $relative, strlen($matches['prefix']), strlen($target));
    }
}
