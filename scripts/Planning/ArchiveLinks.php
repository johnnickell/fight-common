<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Planning;

use InvalidArgumentException;
use RuntimeException;

/**
 * Class ArchiveLinks
 */
final readonly class ArchiveLinks
{
    private const string INLINE_LINK = <<<'REGEX'
        @
        # Skip top-level fenced blocks, including a block left open at EOF.
        ^[ ]{0,3}(?:(?<backtick>`{3,}+)[^`\r\n]*|(?<tilde>~{3,}+)[^\r\n]*)\r?\n
        (?:[^\n]*+\n)*?(?:^[ ]{0,3}(?(backtick)\k<backtick>`*|\k<tilde>~*)[ \t]*\r?$|[^\n]*+\z)
        (*SKIP)(*F)
        | \\[\\`] (*SKIP)(*F)
        # Scan each ATX heading by itself without its line ending.
        | (?(DEFINE)(?<atx>^[ ]{0,3}\#{1,6}(?=[ \t]|\r?$)))
          (?<heading>(?&atx)[^\r\n]*)(?=\r?\n)
        # Code spans close on an equal-length run without crossing a block boundary.
        | (?<!`)(?<ticks>`++)
          (?:[^`\r\n]++|\r?\n(?!(?&atx)|[ \t]*\r?$|[ ]{0,3}(?:`{3,}|~{3,}|(?:=+|-+)[ \t]*\r?$))|`++)*?
          (?<!`)\k<ticks>(?!`)
          (*SKIP)(*F)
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
     * Updates affected links without treating code or separate headings as continuous text
     *
     * @phpstan-param array<string, string> $moves
     */
    private function rewrite(string $text, string $source, string $destination, array $moves): string
    {
        $rewritten = preg_replace_callback(
            self::INLINE_LINK,
            function (array $matches) use ($source, $destination, $moves): string {
                if (($matches['heading'] ?? '') !== '') {
                    return $this->rewrite($matches['heading'], $source, $destination, $moves);
                }

                return $this->rebase($matches, $source, $destination, $moves);
            },
            $text
        );
        if ($rewritten === null) {
            throw new RuntimeException('Cannot rebase Markdown links in '.$source);
        }

        return $rewritten;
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
