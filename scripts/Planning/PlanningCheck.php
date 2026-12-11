<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Planning;

use Closure;
use RuntimeException;

/**
 * Class PlanningCheck
 */
final readonly class PlanningCheck
{
    private const string BLOCK = '~<!-- planning:([a-z-]+) -->\n[\s\S]*?<!-- /planning:\1 -->~';

    /**
     * Constructs PlanningCheck
     */
    public function __construct(private string $root, private PlanningFiles $files = new PlanningFiles())
    {
    }

    /**
     * Validates records and views before applying any requested writes
     *
     * @phpstan-param (Closure(list<string>): void)|null $beforeWrite Archive apply with its refresh write set
     */
    public function run(bool $writing, ?Closure $beforeWrite = null): int
    {
        $planning      = $this->root.'/planning';
        $recordLoader  = new Records($this->root, $this->files);
        [$records, $errors] = $recordLoader->load();
        [$decisions, $decisionErrors] = new Wayfinder($this->root, $this->files)->load();
        $errors = [...$errors, ...$decisionErrors, ...$this->linkErrors($planning)];
        if (!$this->ignoresScratch()) {
            $errors[] = '.runs/ must be gitignored';
        }
        $closures = [];
        $pending  = [];
        if ($errors === []) {
            $closures = $recordLoader->closures($records);
            if ($writing && $beforeWrite === null) {
                $pending = $closures;
            } else {
                foreach (array_keys($closures) as $path) {
                    $guidance = 'parent completion out of sync; run ./bin/planning-check --write';
                    $errors[] = $this->relative($path).': '.$guidance;
                }
            }
            if ($beforeWrite === null || $errors === []) {
                $originalBlocks = $beforeWrite === null ? [] : $this->originalBlocks($planning);
                $views = new Views($planning, $records, $decisions, $this->files);
                foreach ($views->blocks() as [$path, $name, $content]) {
                    $refresh = $writing && ($originalBlocks[$path][$name] ?? null) !== $content;
                    $this->checkBlock($path, $name, $content, $refresh, $pending, $errors);
                }
            }
            foreach (array_keys($pending) as $path) {
                if (!$this->files->canWrite($path, $planning)) {
                    $errors[] = $this->relative($path).': cannot write view or record in this checkout';
                }
            }
        }
        if ($errors !== []) {
            echo "Planning validation failed:\n- ".implode("\n- ", $errors)."\n";

            return 1;
        }
        if ($writing && $beforeWrite !== null) {
            $beforeWrite(array_keys($pending));
        }
        foreach ($pending as $path => $text) {
            if (file_put_contents($path, $text) !== strlen($text)) {
                throw new RuntimeException('Could not write '.$this->relative($path));
            }
        }
        foreach (array_keys($closures) as $path) {
            echo 'Completed parent: '.$this->relative($path)."\n";
        }
        $active = array_filter(
            $records,
            static fn (array $record): bool => !Records::terminal($record['fields']['status'])
        );
        printf(
            "Local planning validation passed (offline): %d records, %d active; generated views %s\n",
            count($records),
            count($active),
            $writing ? 'refreshed' : 'current'
        );

        return 0;
    }

    /**
     * Renders the original blocks so archive apply does not repair unrelated stale views
     *
     * @phpstan-return array<string, array<string, string>>
     */
    private function originalBlocks(string $planning): array
    {
        $files = new PlanningFiles();
        [$records, $errors] = new Records($this->root, $files)->load();
        [$decisions, $decisionErrors] = new Wayfinder($this->root, $files)->load();
        if ($errors !== [] || $decisionErrors !== []) {
            $diagnostics = implode('; ', [...$errors, ...$decisionErrors]);
            throw new RuntimeException('Cannot determine archive refresh scope: '.$diagnostics);
        }
        $blocks = [];
        foreach (new Views($planning, $records, $decisions, $files)->blocks() as [$path, $name, $content]) {
            $blocks[$path][$name] = $content;
        }

        return $blocks;
    }

    /**
     * Checks a generated block or stages its replacement in memory
     *
     * @phpstan-param array<string, string> $pending
     * @phpstan-param list<string>          $errors
     */
    private function checkBlock(
        string $path,
        string $name,
        string $content,
        bool $writing,
        array &$pending,
        array &$errors
    ): void {
        if (!$this->files->isFile($path)) {
            $errors[] = 'missing view: '.$this->relative($path);

            return;
        }
        $text = $pending[$path] ?? $this->files->read($path);
        preg_match_all(self::BLOCK, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $blocks = array_values(array_filter($matches, static fn (array $match): bool => $match[1][0] === $name));
        if (count($blocks) !== 1) {
            $errors[] = $this->relative($path).': requires one planning:'.$name.' block';

            return;
        }
        [$found, $offset] = $blocks[0][0];
        $expected = '<!-- planning:'.$name." -->\n".$content."\n<!-- /planning:".$name.' -->';
        if ($found !== $expected) {
            if ($writing) {
                $pending[$path] = substr_replace($text, $expected, $offset, strlen($found));
            } else {
                $errors[] = $this->relative($path).': stale '.$name.' view; run ./bin/planning-check --write';
            }
        }
    }

    /**
     * Reports missing destinations of local Markdown links
     *
     * @phpstan-return list<string>
     */
    private function linkErrors(string $planning): array
    {
        $errors = [];
        $links  = new MarkdownLinks();
        foreach ($this->files->paths($planning) as $path) {
            if (str_starts_with(basename($path), '_')) {
                continue;
            }
            foreach ($links->targets($this->files->read($path), $path) as $target) {
                $destination = explode('#', $target, 2)[0];
                if (
                    str_ends_with($destination, '.md') && preg_match('~^(?:/|https?:|mailto:)~', $destination) !== 1
                    && !$this->files->isFile(dirname($path).'/'.$destination)
                ) {
                    $errors[] = $this->relative($path).': broken local Markdown link '.$target;
                }
            }
        }

        return $errors;
    }

    /**
     * Checks the actual checkout's Git ignore rules without querying a remote
     */
    private function ignoresScratch(): bool
    {
        $command = ['git', '-c', 'safe.directory='.$this->root, 'check-ignore', '-q', '.runs/planning-check'];
        $process = proc_open($command, [], $pipes, $this->root);

        return $process !== false && proc_close($process) === 0;
    }

    /**
     * Returns the checkout-relative diagnostic path
     */
    private function relative(string $path): string
    {
        return substr($path, strlen($this->root) + 1);
    }
}
