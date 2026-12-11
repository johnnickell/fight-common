<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Planning;

use Generator;

/**
 * Class Views
 *
 * @phpstan-import-type PlanningRecord from Records
 * @phpstan-import-type Decision from Wayfinder
 * @phpstan-type TaskRow array{id: string, path: string, fields: array<string, string>, blockers: list<string>}
 */
final readonly class Views
{
    /**
     * Constructs Views
     *
     * @phpstan-param array<string, PlanningRecord> $records
     * @phpstan-param array<string, Decision>       $decisions
     */
    public function __construct(
        private string $planning,
        private array $records,
        private array $decisions,
        private PlanningFiles $files
    ) {
    }

    /**
     * Returns the generated file, block name and contents in baseline order
     *
     * @phpstan-return Generator<int, array{string, string, string}>
     */
    public function blocks(): Generator
    {
        $board   = $this->planning.'/tasks/BOARD.md';
        $roadmap = $this->planning.'/ROADMAP.md';
        $groups  = $this->groups();
        $ordered = $this->records;
        ksort($ordered, SORT_STRING);
        yield [$board, 'board', $this->board($board, $groups)];
        yield [$board, 'next', $this->routingSummary($board, $groups)];
        foreach (Records::KINDS as $directory => $kind) {
            foreach ([false, true] as $archived) {
                $source = $this->planning.'/'.$directory.($archived ? '/archive/README.md' : '/README.md');
                $rows   = [];
                foreach ($ordered as $identifier => ['path' => $path, 'fields' => $fields]) {
                    if (!str_starts_with($identifier, $kind.'-') || Records::archived($path) !== $archived) {
                        continue;
                    }
                    $parent = ($fields['ticket'] ?? '') !== '' ? $fields['ticket'] : ($fields['epic'] ?? '');
                    $rows[] = [
                        Markdown::linked($source, $path, $identifier),
                        Markdown::cell($fields['title']),
                        Markdown::cell($fields['status']),
                        $parent === '' ? '—' : Markdown::linked($source, $this->records[$parent]['path'], $parent)
                    ];
                }
                yield [$source, 'records', Markdown::table(['ID', 'Title', 'Status', 'Parent'], $rows)];
            }
        }
        yield [$roadmap, 'execution', $this->routingSummary($roadmap, $groups)];
        yield from $this->roadmap($roadmap, $ordered);
        foreach ($this->records as $identifier => ['path' => $path]) {
            if (Records::archived($path) || str_starts_with($identifier, 'TASK-')) {
                continue;
            }
            $rows = [];
            foreach ($this->children($identifier, $ordered) as $child => ['path' => $childPath, 'fields' => $fields]) {
                $rows[] = [
                    Markdown::linked($path, $childPath, $child),
                    Markdown::cell($fields['title']),
                    Markdown::cell($fields['status'])
                ];
            }
            yield [$path, 'children', Markdown::table(['ID', 'Title', 'Status'], $rows)];
        }
        yield from $this->wayfinder();
    }

    /**
     * Returns live TASK groups by status and blocker state in priority order
     *
     * @phpstan-return array<string, list<TaskRow>>
     */
    private function groups(): array
    {
        $tasks = array_filter(
            $this->records,
            static fn (array $record, string $identifier): bool => str_starts_with($identifier, 'TASK-')
                && !Records::archived($record['path']),
            ARRAY_FILTER_USE_BOTH
        );
        // Stable sort preserves ID order for equal priorities, even beyond integer precision.
        ksort($tasks, SORT_STRING);
        uasort($tasks, static function (array $left, array $right): int {
            $first  = $left['order'];
            $second = $right['order'];

            $ranked = ($first === '') <=> ($second === '');

            return $ranked ?: (strlen($first) <=> strlen($second) ?: strcmp($first, $second));
        });
        $groups = array_fill_keys(
            [
                'Active Work', 'Ready Frontier', 'Waiting', 'Needs Info', 'Human Action', 'Needs Triage',
                'Recently Closed'
            ],
            []
        );
        foreach ($tasks as $identifier => ['path' => $path, 'fields' => $fields]) {
            $blockers = array_values(array_filter(
                Records::blockers($fields),
                fn (string $blocker): bool => !Records::terminal($this->records[$blocker]['fields']['status'])
            ));
            $group = match ($fields['status']) {
                'in-progress'     => 'Active Work',
                'needs-info'      => 'Needs Info',
                'ready-for-human' => 'Human Action',
                'needs-triage'    => 'Needs Triage',
                'done', 'wontfix' => 'Recently Closed',
                default           => $blockers === [] ? 'Ready Frontier' : 'Waiting'
            };
            $groups[$group][] = ['id' => $identifier, 'path' => $path, 'fields' => $fields, 'blockers' => $blockers];
        }

        return $groups;
    }

    /**
     * Formats blocker links or an empty cell
     *
     * @phpstan-param list<string> $blockers
     */
    private function blockers(string $source, array $blockers): string
    {
        if ($blockers === []) {
            return '—';
        }

        return implode(', ', array_map(
            fn (string $blocker): string => Markdown::linked($source, $this->records[$blocker]['path'], $blocker),
            $blockers
        ));
    }

    /**
     * Renders current work without inferring review or delivery state
     *
     * @phpstan-param array<string, list<TaskRow>> $groups
     */
    private function routingSummary(string $source, array $groups): string
    {
        $selected = ['Human Action' => $groups['Human Action'], 'Needs Info' => $groups['Needs Info']];
        $active   = $groups['Active Work'];
        $ready    = $groups['Ready Frontier'];
        if ($active !== []) {
            $selected['Active Work'] = $active;
        } elseif ($ready !== []) {
            $selected['Ready Frontier'] = [$ready[0]];
        } else {
            foreach (['Needs Triage', 'Waiting'] as $name) {
                $selected[$name] = array_slice($groups[$name], 0, 1);
            }
        }
        $rows = [];
        foreach ($selected as $name => $tasks) {
            foreach ($tasks as ['id' => $identifier, 'path' => $path, 'fields' => $fields, 'blockers' => $blockers]) {
                $rows[] = [
                    $name,
                    Markdown::linked($source, $path, $identifier),
                    Markdown::cell($fields['title']),
                    Markdown::cell($fields['status']),
                    $this->blockers($source, $blockers)
                ];
            }
        }
        $summary = Markdown::table(['Route', 'TASK', 'Title', 'Status', 'Blocked by'], $rows);
        if ($active === [] && $ready === []) {
            $summary .= "\n\nNo TASK is currently executable; unresolved work may remain.";
        }

        return $summary;
    }

    /**
     * Renders the Board sections
     *
     * @phpstan-param array<string, list<TaskRow>> $groups
     */
    private function board(string $board, array $groups): string
    {
        $sections = [];
        foreach ($groups as $name => $tasks) {
            $rows = [];
            foreach ($tasks as ['id' => $identifier, 'path' => $path, 'fields' => $fields, 'blockers' => $blockers]) {
                $parent = $fields['ticket'] ?? '';
                $label  = '— (standalone '.($fields['kind'] ?? 'task').')';
                if ($parent !== '') {
                    $entry = $this->records[$parent];
                    $label = Markdown::linked($board, $entry['path'], $parent.' — '.$entry['fields']['title']);
                }
                $pull = $fields['pr'] ?? '';
                $rows[] = [
                    Markdown::cell($fields['order'] ?? ''),
                    Markdown::linked($board, $path, $identifier),
                    Markdown::cell($fields['title']),
                    $label,
                    Markdown::cell($fields['status']),
                    $this->blockers($board, $blockers),
                    $pull === '' ? '—' : '[PR #'.basename($pull).']('.$pull.')'
                ];
            }
            $sections[] = '## '.$name."\n\n".Markdown::table(
                ['Order', 'TASK ID', 'Title', 'Parent TICKET', 'Status', 'Blocked by', 'PR'],
                $rows
            );
        }

        return implode("\n\n", $sections);
    }

    /**
     * Renders the Roadmap EPICs and decomposition frontier
     *
     * @phpstan-param  array<string, PlanningRecord> $ordered
     * @phpstan-return Generator<int, array{string, string, string}>
     */
    private function roadmap(string $roadmap, array $ordered): Generator
    {
        $epics    = [];
        $frontier = [];
        foreach ($ordered as $identifier => ['path' => $path, 'fields' => $fields]) {
            $isEpic = str_starts_with($identifier, 'EPIC-');
            if ($isEpic && !Records::archived($path)) {
                $epics[] = [
                    Markdown::linked($roadmap, $path, $identifier),
                    Markdown::cell($fields['title']),
                    Markdown::cell($fields['target'] ?? ''),
                    Markdown::cell($fields['status'])
                ];
            }
            if (
                !str_starts_with($identifier, 'TASK-') && !Records::terminal($fields['status'])
                && $this->children($identifier, $ordered) === []
            ) {
                $frontier[] = [
                    Markdown::linked($roadmap, $path, $identifier),
                    Markdown::cell($fields['title']),
                    Markdown::cell($fields['status']),
                    $isEpic ? 'Decompose into TICKETs' : 'Decompose into TASKs'
                ];
            }
        }
        yield [$roadmap, 'epics', Markdown::table(['EPIC ID', 'Title', 'Target', 'Status'], $epics)];
        yield [$roadmap, 'frontier', Markdown::table(['Parent ID', 'Title', 'Status', 'Planning action'], $frontier)];
    }

    /**
     * Returns live and archived child records of a parent
     *
     * @phpstan-param  array<string, PlanningRecord> $records
     * @phpstan-return array<string, PlanningRecord>
     */
    private function children(string $identifier, array $records): array
    {
        $field = str_starts_with($identifier, 'EPIC-') ? 'epic' : 'ticket';

        return array_filter(
            $records,
            static fn (array $record): bool => ($record['fields'][$field] ?? '') === $identifier
        );
    }

    /**
     * Renders Wayfinder maps and their decision tables
     *
     * @phpstan-return Generator<int, array{string, string, string}>
     */
    private function wayfinder(): Generator
    {
        $directory = $this->planning.'/wayfinder';
        $indexes   = ['README.md' => [], 'archive/maps/README.md' => []];
        foreach ($this->files->paths($directory) as $path) {
            if (str_starts_with(basename($path), '_')) {
                continue;
            }
            $text = $this->files->read($path);
            if (preg_match(Markdown::MAP_LABEL, $text) !== 1) {
                continue;
            }
            $realPath = $this->files->resolve($path);
            $rows     = [];
            foreach ($this->decisions as $decision => $data) {
                if ($data['owner'] !== $realPath) {
                    continue;
                }
                $deps = array_map(
                    static fn (string $target): string =>
                        Markdown::linked($path, $target, Wayfinder::identifier($target)),
                    $data['targets']
                );
                $rows[] = [
                    Markdown::linked($path, $decision, Wayfinder::identifier($decision)),
                    Markdown::cell($data['title']),
                    Markdown::cell($data['labels']),
                    Markdown::cell($data['mode']),
                    Markdown::cell($data['status']),
                    $deps === [] ? '—' : implode(', ', $deps)
                ];
            }
            $table = Markdown::table(['Decision ID', 'Title', 'Type', 'Mode', 'Status', 'Depends on'], $rows);
            yield [$path, 'decisions', $table];
            $index = Records::archived($path) ? 'archive/maps/README.md' : 'README.md';
            $indexes[$index][] = [
                Markdown::linked($directory.'/'.$index, $path, basename($path, '.md')),
                Markdown::cell(Markdown::metadata($text, 'Status'))
            ];
        }
        foreach ($indexes as $index => $rows) {
            yield [$directory.'/'.$index, 'maps', Markdown::table(['Map', 'Status'], $rows)];
        }
    }
}
