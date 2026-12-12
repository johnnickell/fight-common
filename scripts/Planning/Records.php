<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Planning;

use UnexpectedValueException;

/**
 * Class Records
 *
 * @phpstan-type PlanningRecord array{path: string, fields: array<string, string>, order: string}
 */
final readonly class Records
{
    public const array KINDS = ['epics' => 'EPIC', 'tickets' => 'TICKET', 'tasks' => 'TASK'];

    private const array STATUSES = [
        'needs-triage', 'needs-info', 'ready-for-agent', 'ready-for-human', 'in-progress', 'done', 'wontfix'
    ];

    /**
     * Constructs Records
     */
    public function __construct(private string $root, private PlanningFiles $files)
    {
    }

    /**
     * Returns whether the record is archived
     */
    public static function archived(string $path): bool
    {
        return in_array('archive', explode('/', $path), true);
    }

    /**
     * Returns whether work in this status is closed
     */
    public static function terminal(string $status): bool
    {
        return $status === 'done' || $status === 'wontfix';
    }

    /**
     * Returns the comma-separated blocker IDs
     *
     * @phpstan-param  array<string, string> $fields
     * @phpstan-return list<string>
     */
    public static function blockers(array $fields): array
    {
        $blockers = array_map(Markdown::trim(...), explode(',', $fields['blocked_by'] ?? ''));

        return array_values(array_filter($blockers, static fn (string $blocker): bool => $blocker !== ''));
    }

    /**
     * Loads records in baseline traversal order and reports invalid metadata and references
     *
     * @phpstan-return array{array<string, PlanningRecord>, list<string>}
     */
    public function load(): array
    {
        $records = [];
        $errors  = [];
        foreach (self::KINDS as $directory => $kind) {
            foreach ($this->files->paths($this->root.'/planning/'.$directory) as $path) {
                $filename = basename($path);
                if (str_starts_with($filename, '_') || in_array($filename, ['README.md', 'BOARD.md'], true)) {
                    continue;
                }
                try {
                    $record     = $this->record($path, $filename, $kind, $records);
                    $identifier = $record['fields']['id'];
                    $records[$identifier] = $record;
                } catch (UnexpectedValueException $exception) {
                    $errors[] = substr($path, strlen($this->root) + 1).': '.$exception->getMessage();
                }
            }
        }

        return [$records, [...$errors, ...$this->referenceErrors($records)]];
    }

    /**
     * Calculates eligible parent closures bottom-up without changing the filesystem
     *
     * @phpstan-param  array<string, PlanningRecord> $records
     * @phpstan-return array<string, string>
     */
    public function closures(array &$records): array
    {
        $pending = [];
        $ordered = $records;
        ksort($ordered, SORT_STRING);
        foreach (['TICKET-' => 'ticket', 'EPIC-' => 'epic'] as $prefix => $parentField) {
            foreach ($ordered as $identifier => ['path' => $path, 'fields' => $fields]) {
                if (
                    !str_starts_with($identifier, $prefix) || self::archived($path)
                    || self::terminal($fields['status'])
                ) {
                    continue;
                }
                $children = array_filter(
                    $records,
                    static fn (array $child): bool => ($child['fields'][$parentField] ?? '') === $identifier
                );
                $hasOpenChild = array_any(
                    $children,
                    static fn (array $child): bool => !self::terminal($child['fields']['status'])
                );
                if ($children === [] || $hasOpenChild) {
                    continue;
                }
                $allWontfix = array_all(
                    $children,
                    static fn (array $child): bool => $child['fields']['status'] === 'wontfix'
                );
                $status = $allWontfix ? 'wontfix' : 'done';
                [$header, $body] = Markdown::splitHeader($this->files->read($path));
                $header = preg_replace('/^status:[^\n]*$/m', 'status: '.$status, $header, 1);
                $pending[$path] = "---\n".$header."\n---\n".$body;
                $fields['status'] = $status;
                $records[$identifier] = [
                    'path'   => $path,
                    'fields' => $fields,
                    'order'  => $ordered[$identifier]['order']
                ];
            }
        }

        return $pending;
    }

    /**
     * Validates one record's own fields
     *
     * @phpstan-param  array<string, PlanningRecord> $records
     * @phpstan-return PlanningRecord
     */
    private function record(string $path, string $filename, string $kind, array $records): array
    {
        $fields     = Markdown::frontmatter($this->files->read($path));
        $identifier = $fields['id'] ?? '';
        if (preg_match('/^'.$kind.'-(\d{5})$/uD', $identifier, $matches) !== 1) {
            throw new UnexpectedValueException('invalid '.$kind.' identifier: '.$identifier);
        }
        if ($filename !== $matches[1].'-'.$kind.'.md') {
            throw new UnexpectedValueException('filename and identifier disagree');
        }
        if (isset($records[$identifier])) {
            throw new UnexpectedValueException('duplicate identifier: '.$identifier);
        }
        if (!in_array($fields['status'] ?? '', self::STATUSES, true) || ($fields['title'] ?? '') === '') {
            throw new UnexpectedValueException('missing title or invalid status');
        }
        $order = $fields['order'] ?? '';
        if ($order !== '') {
            $order = $this->decimalOrder($order);
            if ($order === '') {
                throw new UnexpectedValueException('order must be a positive integer');
            }
        }
        if (($fields['pr'] ?? '') !== '' && preg_match('~^https://[^\s|)]+/pull/\d+$~uD', $fields['pr']) !== 1) {
            throw new UnexpectedValueException('pr must be a pull-request URL');
        }
        if (self::archived($path) && !self::terminal($fields['status'])) {
            throw new UnexpectedValueException('archived record is not terminal');
        }

        return ['path' => $path, 'fields' => $fields, 'order' => $order];
    }

    /**
     * Normalizes decimal digits without limiting a priority to PHP integer size
     */
    private function decimalOrder(string $order): string
    {
        if (preg_match('/^\p{Nd}+$/uD', $order) !== 1) {
            return '';
        }

        $decimal = preg_replace_callback('/[^0-9]/u', static function (array $matches): string {
            // Unicode decimal digits occur in ordered runs of ten, sometimes adjacent.
            $encoded   = json_encode($matches[0], JSON_THROW_ON_ERROR);
            $codePoint = hexdec(substr($encoded, 3, 4));
            if (strlen($encoded) > 8) {
                $codePoint = 0x10000 + (($codePoint - 0xd800) << 10) + hexdec(substr($encoded, 9, 4)) - 0xdc00;
            }
            $distance = 0;
            while (true) {
                $previous = html_entity_decode('&#'.($codePoint - $distance - 1).';', ENT_QUOTES, 'UTF-8');
                if (preg_match('/^\p{Nd}$/uD', $previous) !== 1) {
                    break;
                }
                ++$distance;
            }

            return (string) ($distance % 10);
        }, $order);

        return ltrim($decimal ?? '', '0');
    }

    /**
     * Reports invalid parents, invalid blockers and dependency cycles
     *
     * @phpstan-param  array<string, PlanningRecord> $records
     * @phpstan-return list<string>
     */
    private function referenceErrors(array $records): array
    {
        $errors = [];
        foreach ($records as $identifier => ['fields' => $fields]) {
            $isTask      = str_starts_with($identifier, 'TASK-');
            $parentField = $isTask ? 'ticket' : 'epic';
            $parent      = $fields[$parentField] ?? '';
            $prefix      = $isTask ? 'TICKET-' : 'EPIC-';
            if ($parent !== '' && (!isset($records[$parent]) || !str_starts_with($parent, $prefix))) {
                $errors[] = $identifier.': invalid '.$parentField.' parent '.$parent;
            }
            if ($isTask && $parent === '' && !in_array($fields['kind'] ?? '', ['chore', 'bug'], true)) {
                $errors[] = $identifier.': requires a TICKET parent or explicit standalone chore/bug kind';
            }
            if (str_starts_with($identifier, 'TICKET-') && $parent === '') {
                $errors[] = $identifier.': requires an EPIC parent';
            }
            if (isset($fields['prd'])) {
                $errors[] = $identifier.': legacy prd field must be ticket';
            }
            foreach (self::blockers($fields) as $blocker) {
                if (!isset($records[$blocker]) || !str_starts_with($blocker, 'TASK-')) {
                    $errors[] = $identifier.': invalid TASK blocker '.$blocker;
                }
            }
        }
        $states = [];
        foreach (array_keys($records) as $identifier) {
            $this->visit($identifier, $records, $states, $errors);
        }

        return $errors;
    }

    /**
     * Checks blocker edges for re-entry into a visiting record
     *
     * @phpstan-param array<string, PlanningRecord> $records
     * @phpstan-param array<string, bool>           $states
     * @phpstan-param list<string>                  $errors
     */
    private function visit(string $identifier, array $records, array &$states, array &$errors): void
    {
        if (($states[$identifier] ?? false) === true) {
            $errors[] = 'dependency cycle at '.$identifier;

            return;
        }
        if (isset($states[$identifier]) || !isset($records[$identifier])) {
            return;
        }
        $states[$identifier] = true;
        foreach (self::blockers($records[$identifier]['fields']) as $blocker) {
            $this->visit($blocker, $records, $states, $errors);
        }
        $states[$identifier] = false;
    }
}
