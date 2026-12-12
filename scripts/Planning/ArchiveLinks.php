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
     * Updates affected destinations without altering the surrounding Markdown
     *
     * @phpstan-param array<string, string> $moves
     */
    private function rewrite(string $text, string $source, string $destination, array $moves): string
    {
        if (preg_match_all(Markdown::LINK, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
            throw new RuntimeException('Cannot match Markdown links in '.$source);
        }
        $rewritten = '';
        $cursor    = 0;
        foreach ($matches[1] as [$target, $offset]) {
            $updated = $this->rebase($target, $source, $destination, $moves);
            if ($updated !== $target) {
                $rewritten .= substr($text, $cursor, $offset - $cursor).$updated;
                $cursor = $offset + strlen($target);
            }
        }

        return $rewritten.substr($text, $cursor);
    }

    /**
     * Updates one affected local destination while keeping its original fragment
     *
     * @phpstan-param array<string, string> $moves
     */
    private function rebase(string $target, string $source, string $destination, array $moves): string
    {
        $parts = explode('#', $target, 2);
        $path  = $parts[0];
        if ($path === '' || preg_match('~^(?:/|https?:|mailto:)~', $path) === 1) {
            return $target;
        }
        $original = PlanningFiles::normalize(dirname($source).'/'.$path);
        $moved    = $moves[$original] ?? $original;
        if ($source === $destination && $original === $moved) {
            return $target;
        }
        $from = explode('/', dirname($destination));
        $to   = explode('/', $moved);
        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }
        $relative = rtrim(str_repeat('../', count($from)).implode('/', $to), '/');
        if ($relative === '') {
            $relative = '.';
        }
        if (isset($parts[1])) {
            $relative .= '#'.$parts[1];
        }

        return $relative;
    }
}
