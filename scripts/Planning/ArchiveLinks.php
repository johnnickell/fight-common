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
     * Constructs ArchiveLinks
     */
    public function __construct(private string $root)
    {
    }

    /**
     * Stages affected Markdown edits at their eventual paths before any move happens
     *
     * @phpstan-param  array<string, string> $moves
     * @phpstan-return array<string, string>
     */
    public function rewrites(array $moves): array
    {
        $documents = $this->documents();
        if (array_diff(array_keys($moves), $documents) !== []) {
            throw new InvalidArgumentException('cannot move an ignored planning record');
        }
        $this->checkDestinations(array_values($moves));
        $rewrites = [];
        foreach ($documents as $source) {
            $destination = $moves[$source] ?? $source;
            $text        = Markdown::read($source);
            $rewritten   = preg_replace_callback(
                Markdown::LINK,
                fn (array $matches): string => $this->rebase($matches, $source, $destination, $moves),
                $text
            );
            if ($rewritten === null) {
                throw new RuntimeException('Cannot rebase Markdown links in '.$source);
            }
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
     * @phpstan-return list<string>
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
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * Updates one affected local link while keeping its original fragment
     *
     * @phpstan-param array{string, string}  $matches
     * @phpstan-param array<string, string> $moves
     */
    private function rebase(array $matches, string $source, string $destination, array $moves): string
    {
        [$link, $target] = $matches;
        $parts = explode('#', $target, 2);
        $path  = $parts[0];
        if ($path === '' || preg_match('~^(?:/|https?:|mailto:)~', $path) === 1) {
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

        return substr_replace($link, $relative, -strlen($target) - 1, strlen($target));
    }
}
