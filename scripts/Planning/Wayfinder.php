<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Planning;

/**
 * Class Wayfinder
 *
 * @phpstan-type Decision array{
 *     owner: string|false, title: string, labels: string, mode: string, status: string, targets: list<string>
 * }
 */
final readonly class Wayfinder
{
    /**
     * Constructs Wayfinder
     */
    public function __construct(private string $root, private PlanningFiles $files)
    {
    }

    /**
     * Returns the decision ID from its filename
     */
    public static function identifier(string $path): string
    {
        return substr(basename($path), 0, 6);
    }

    /**
     * Loads the decision graph and validates the map and dependency links
     *
     * @phpstan-return array{array<string, Decision>, list<string>}
     */
    public function load(): array
    {
        $paths      = $this->files->paths($this->root.'/planning/wayfinder/tickets', 'WF-');
        $byRealPath = [];
        foreach ($paths as $path) {
            $realPath = $this->files->resolve($path);
            if ($realPath !== false) {
                $byRealPath[$realPath] = $path;
            }
        }
        $decisions  = [];
        $errors     = [];
        $seen       = [];
        $successors = [];
        foreach ($paths as $path) {
            $identifier = self::identifier($path);
            $relative   = substr($path, strlen($this->root) + 1);
            if (isset($seen[$identifier])) {
                $errors[] = 'duplicate Wayfinder identifier: '.$identifier;
            }
            $seen[$identifier] = true;
            $text   = $this->files->read($path);
            $fields = [];
            foreach (['Map', 'Status', 'Mode', 'Labels', 'Depends on'] as $field) {
                $fields[$field] = Markdown::metadata($text, $field);
                if ($fields[$field] === '') {
                    $errors[] = $relative.': missing '.$field;
                }
            }
            $map   = Markdown::links($fields['Map'])[0] ?? null;
            $owner = $map === null ? false : $this->resolveLink($path, $map);
            if (
                $owner === false || !$this->files->isFile($owner)
                || preg_match(Markdown::MAP_LABEL, $this->files->read($owner)) !== 1
            ) {
                $errors[] = $relative.': requires an owning Wayfinder map';
            }
            $targets = [];
            foreach (Markdown::links($fields['Depends on']) as $target) {
                $linked = $this->resolveLink($path, $target);
                if ($linked === false || !isset($byRealPath[$linked])) {
                    $errors[] = $relative.': invalid Wayfinder dependency '.$target;

                    continue;
                }
                $targets[] = $linked;
                $successors[$path] ??= [];
                $successors[$byRealPath[$linked]][] = $path;
            }
            $decisions[$path] = [
                'owner'   => $owner,
                'title'   => ltrim(explode("\n", $text, 2)[0], '# '),
                'labels'  => str_replace('`', '', $fields['Labels']),
                'mode'    => $fields['Mode'],
                'status'  => $fields['Status'],
                'targets' => $targets
            ];
        }
        $states = [];
        $stack  = [];
        foreach (array_keys($successors) as $path) {
            $cycle = $this->cycle($path, $successors, $states, $stack);
            if ($cycle !== []) {
                // Walked prerequisite-first to match the baseline's DFS; report depends-on order.
                $identifiers = array_map(self::identifier(...), array_reverse($cycle));
                $errors[] = 'Wayfinder dependency cycle: '.implode(' -> ', $identifiers);

                break;
            }
        }

        return [$decisions, $errors];
    }

    /**
     * Resolves the destination of an existing relative or absolute link
     */
    private function resolveLink(string $path, string $destination): string|false
    {
        $target = str_starts_with($destination, '/') ? $destination : dirname($path).'/'.$destination;

        return $this->files->resolve($target);
    }

    /**
     * Finds the first cycle in graphlib's insertion-order traversal
     *
     * @phpstan-param  array<string, list<string>> $successors
     * @phpstan-param  array<string, int>          $states
     * @phpstan-param  list<string>                $stack
     * @phpstan-return list<string>
     */
    private function cycle(string $path, array $successors, array &$states, array &$stack): array
    {
        if (isset($states[$path])) {
            return $states[$path] < 0 ? [] : [...array_slice($stack, $states[$path]), $path];
        }
        $states[$path] = count($stack);
        $stack[]       = $path;
        foreach ($successors[$path] as $successor) {
            $cycle = $this->cycle($successor, $successors, $states, $stack);
            if ($cycle !== []) {
                return $cycle;
            }
        }
        array_pop($stack);
        $states[$path] = -1;

        return [];
    }
}
