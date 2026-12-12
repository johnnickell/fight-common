<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Planning;

use InvalidArgumentException;
use RuntimeException;

/**
 * Class ArchivePlanning
 */
final readonly class ArchivePlanning
{
    /**
     * Constructs ArchivePlanning
     */
    public function __construct(private string $root)
    {
    }

    /**
     * Handles preview or apply for the requested archive and refreshes the planning views
     *
     * @phpstan-param list<string> $identifiers
     */
    public function run(bool $apply, string $kind, array $identifiers): int
    {
        if ($kind === 'wayfinder') {
            $moves = $this->wayfinderMoves($identifiers[0]);
        } else {
            $moves = $this->recordMoves($kind, $identifiers);
        }
        foreach ($moves as $source => $destination) {
            if (file_exists($destination) || is_link($destination)) {
                throw new InvalidArgumentException('an archive destination already exists');
            }
            $this->checkLocation($source, $destination, $apply);
        }
        if ($apply) {
            $archiveLinks = new ArchiveLinks($this->root);
            $links        = $archiveLinks->rewrites($moves);
            $files        = new PlanningFiles($moves, $links);

            return new PlanningCheck($this->root, $files)->run(
                true,
                function (array $refreshPaths) use ($archiveLinks, $moves, $links): void {
                    $archiveLinks->checkRefreshPaths($refreshPaths, $moves);
                    $this->apply($moves, $links);
                }
            );
        }
        $this->report('Would archive', $moves);
        echo "Dry run only. Re-run with --apply after reviewing these moves.\n";

        return 0;
    }

    /**
     * Reports the planned moves in the caller's order
     *
     * @phpstan-param array<string, string> $moves
     */
    private function report(string $action, array $moves): void
    {
        foreach ($moves as $source => $destination) {
            printf("%s: %s -> %s\n", $action, $this->relative($source), $this->relative($destination));
        }
    }

    /**
     * Applies moves and link rewrites after the resulting planning tree has been validated
     *
     * @phpstan-param array<string, string> $moves
     * @phpstan-param array<string, string> $links
     */
    private function apply(array $moves, array $links): void
    {
        $this->report('Archive', $moves);
        foreach ($moves as $source => $destination) {
            $directory = dirname($destination);
            if (!is_dir($directory) && !mkdir($directory, 0777, true)) {
                throw new RuntimeException('Could not create '.$this->relative($directory));
            }
            if (!rename($source, $destination)) {
                throw new RuntimeException('Could not move '.$this->relative($source));
            }
        }
        foreach ($links as $path => $text) {
            if (file_put_contents($path, $text) !== strlen($text)) {
                throw new RuntimeException('Could not rewrite '.$this->relative($path));
            }
        }
    }

    /**
     * Returns only the requested terminal records, checking live children of parents
     *
     * @phpstan-param  list<string>          $identifiers
     * @phpstan-return array<string, string>
     */
    private function recordMoves(string $kind, array $identifiers): array
    {
        $records  = $this->records($kind);
        $children = match ($kind) {
            'epics' => $this->records('tickets'),
            'tickets' => $this->records('tasks'),
            default => [],
        };
        $parentField = $kind === 'epics' ? 'epic' : 'ticket';
        $moves = [];
        foreach ($identifiers as $identifier) {
            if (!isset($records[$identifier])) {
                throw new InvalidArgumentException("'".$identifier."'");
            }
            $record = $records[$identifier];
            $path   = $record['path'];
            $this->requireTerminal($path, $record['fields']);
            foreach ($children as $child) {
                if (($child['fields'][$parentField] ?? '') === $identifier) {
                    $this->requireTerminal($child['path'], $child['fields']);
                }
            }
            $moves[$path] = dirname($path).'/archive/'.basename($path);
        }

        return $moves;
    }

    /**
     * Reads live records of one kind, excluding archived records and templates without IDs
     *
     * @phpstan-return array<string, array{path: string, fields: array<string, string>}>
     */
    private function records(string $kind): array
    {
        $directory = $this->root.'/planning/'.$kind;
        if (!is_dir($directory)) {
            return [];
        }
        $names = scandir($directory);
        if ($names === false) {
            throw new RuntimeException('Cannot list '.$this->relative($directory));
        }
        $records = [];
        $suffix  = '-'.Records::KINDS[$kind].'.md';
        foreach ($names as $name) {
            $path = $directory.'/'.$name;
            if (!str_ends_with($name, $suffix) || !is_file($path)) {
                continue;
            }
            $text   = Markdown::read($path);
            $fields = str_starts_with($text, "---\n") ? Markdown::frontmatter($text) : [];
            if (($fields['id'] ?? '') !== '') {
                $records[$fields['id']] = ['path' => $path, 'fields' => $fields];
            }
        }

        return $records;
    }

    /**
     * Rejects a live record that has not reached a terminal state
     *
     * @phpstan-param array<string, string> $fields
     */
    private function requireTerminal(string $path, array $fields): void
    {
        if (!Records::terminal($fields['status'] ?? '')) {
            throw new InvalidArgumentException($this->relative($path).' is not terminal');
        }
    }

    /**
     * Returns a closed Wayfinder map, its closed decisions and any corresponding research
     *
     * @phpstan-return array<string, string>
     */
    private function wayfinderMoves(string $name): array
    {
        $wayfinder = $this->root.'/planning/wayfinder';
        $filename  = str_ends_with($name, '.md') ? $name : $name.'.md';
        $path      = $wayfinder.'/'.$filename;
        if (basename($filename) !== $filename || !is_file($path)) {
            throw new InvalidArgumentException('unknown Wayfinder map: '.$name);
        }
        $text     = Markdown::read($path);
        $relative = $this->relative($path);
        if (strtolower(Markdown::metadata($text, 'Status')) !== 'closed') {
            throw new InvalidArgumentException($relative.' is not Closed');
        }
        if (preg_match('/^## Frontier\s*\n+None\./mu', $text) !== 1) {
            throw new InvalidArgumentException($relative.' still has a Wayfinder frontier');
        }
        preg_match_all('~\]\(tickets/(WF-\d{3}[^)#/]+\.md)\)~mu', $text, $matches);
        if ($matches[1] === []) {
            throw new InvalidArgumentException($relative.' has no linked decision tickets');
        }
        $moves = [$path => $wayfinder.'/archive/maps/'.$filename];
        foreach ($matches[1] as $decision) {
            $ticket = $wayfinder.'/tickets/'.$decision;
            if (!is_file($ticket) || strtolower(Markdown::metadata(Markdown::read($ticket), 'Status')) !== 'closed') {
                throw new InvalidArgumentException($relative.' has unresolved decision tickets');
            }
            $moves[$ticket] = $wayfinder.'/tickets/archive/'.$decision;
            $research = substr($decision, 0, -3).'-research.md';
            if (is_file($wayfinder.'/research/'.$research)) {
                $moves[$wayfinder.'/research/'.$research] = $wayfinder.'/research/archive/'.$research;
            }
        }
        if (preg_match('~\]\(\.\./(?:epics|tickets|tasks)/~', $text) !== 1) {
            throw new InvalidArgumentException($relative.' lacks a linked implementation handoff');
        }

        return $moves;
    }

    /**
     * Checks that a move stays inside this checkout and is writable when applying
     */
    private function checkLocation(string $source, string $destination, bool $apply): void
    {
        $directory = dirname($destination);
        while (!file_exists($directory) && !is_link($directory)) {
            $directory = dirname($directory);
        }
        if (realpath($source) !== $source || realpath($directory) !== $directory || !is_dir($directory)) {
            throw new InvalidArgumentException('archive paths must stay in the selected checkout');
        }
        if ($apply && (!is_writable(dirname($source)) || !is_writable($directory))) {
            throw new RuntimeException('Cannot move '.$this->relative($source).' in this checkout');
        }
    }

    /**
     * Returns a checkout-relative path for diagnostics
     */
    private function relative(string $path): string
    {
        return substr($path, strlen($this->root) + 1);
    }
}
