<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Class WorktreeRemoval
 */
final readonly class WorktreeRemoval
{
    private const string DOWN_HOOK = '{{ primary_worktree_path }}/bin/down --worktree {{ worktree_path }}';

    /**
     * Constructs WorktreeRemoval
     */
    private function __construct(
        private Checkout $checkout,
        private string $expectedOid,
        private ?Publication $publication
    ) {
    }

    /**
     * Removes an exact delivered checkout from its canonical safe checkout
     */
    public static function finish(string $root, string $selector, string $oid, string $outcome, string $pr): void
    {
        $checkout = Checkout::resolve($root, $selector, removed: true);
        new self($checkout, $oid, new Publication($outcome, $pr))->remove($root);
    }

    /**
     * Removes a caller-owned generated local fixture without an application runtime
     */
    public static function removeFixture(string $root, string $path, string $oid): void
    {
        $checkout = Checkout::resolve($root, $path, removed: true);
        Native::require($checkout->path === $path, 'Expected the exact absolute fixture path');
        new self($checkout, $oid, null)->remove($root);
    }

    /**
     * Runs runtime teardown, source and publication guards, and native removal
     */
    private function remove(string $root): void
    {
        $checkout = $this->checkout;
        Native::require($root === $checkout->safe, 'Run source removal from canonical safe checkout');
        Native::require($checkout->isolated(), 'Main checkout is never disposable');
        // Even down can overwrite an outcome stored at a generated configuration path.
        $this->publication?->checkOutcomeLocation($checkout);
        $this->teardown();

        $entry = $checkout->registration ?? $checkout->locatedRegistration();
        if ($entry === null) {
            $this->checkAbsent('');
            $this->removeEmptyState();
            $this->report(['already_absent' => true], 'not_observed');

            return;
        }
        $cwd = getcwd();
        Native::require(
            $cwd !== false && !Native::contains($checkout->path, Native::physical($cwd)),
            'Current checkout is never disposable; runtime qualification completed'
        );
        $branch = $entry['branch'];
        Native::require(
            $this->publication !== null || !str_starts_with($branch, 'qa/'),
            'Runtime-free fixture mode cannot remove a QA-purpose ref'
        );
        $ref = $branch === '' ? null : 'refs/heads/'.$branch;
        if ($ref !== null) {
            Native::run(['git', 'check-ref-format', $ref], $root, capture: true);
        }
        $present = $checkout->registration !== null;
        clearstatcache(true);
        Native::require(
            $present === file_exists($checkout->path) && !is_link($checkout->path),
            'Source path/registration mismatch; inspect partial effects'
        );
        Native::require(Checkout::isFullOid($this->expectedOid), 'Expected a full published/source object identifier');
        if (!$present && $this->refOid($ref) === '') {
            $this->publication?->verify($checkout, $this->expectedOid, $ref);
            $this->complete($branch, $ref, 'already_absent');

            return;
        }

        $this->checkSource($present, $branch, $ref);
        $this->publication?->verify($checkout, $this->expectedOid, $ref);
        $help = Native::run(['wt', 'remove', '--help'], $root, capture: true);
        foreach (['--yes', '--foreground', '--format'] as $option) {
            Native::require(
                str_contains($help, $option),
                'Installed Worktrunk lacks qualified noninteractive removal support'
            );
        }
        $protection = new SourceProtection($checkout);
        fwrite(STDERR, 'Checking checkout and runtime consumers'.PHP_EOL);
        if ($present) {
            $protection->check();
        }
        $this->checkSource($present, $branch, $ref);
        if ($this->publication === null) {
            $this->teardown();
        }
        $this->publication?->verify($checkout, $this->expectedOid, $ref);
        $this->checkHooks($present);
        $this->checkSource($present, $branch, $ref);
        $protection->checkConsumers();
        $this->publication?->checkOutcomeLocation($checkout);
        $outcome = $this->removeNative($present, $branch);
        $this->complete($branch, $ref, $outcome);
    }

    /**
     * Runs public down or proves that a generated fixture has no runtime
     */
    private function teardown(): void
    {
        $checkout = $this->checkout;
        $safe = $checkout->safe;
        if ($this->publication !== null) {
            // Source, hook and publication holds must not suppress public down.
            Native::run([$safe.'/bin/down', '--worktree', $checkout->path], $safe);

            return;
        }
        Native::require(
            Native::run(['git', 'remote'], $safe, capture: true) === '',
            'Runtime-free fixture must be a local generated repository without remotes'
        );
        clearstatcache(true);
        foreach ([$safe, $checkout->path] as $directory) {
            $declarations = ['bin/down', 'compose.yaml', 'compose.yml', 'docker-compose.yaml', 'docker-compose.yml'];
            foreach ($declarations as $name) {
                $path = $directory.'/'.$name;
                Native::require(
                    !file_exists($path) && !is_link($path),
                    'Runtime-free fixture has an application lifecycle declaration; use its owning teardown'
                );
            }
        }
        foreach ([$checkout->state(), $checkout->legacyCache()] as $path) {
            Native::require(
                !file_exists($path) && !is_link($path),
                'Runtime-free fixture has generated runtime state; use its owning teardown'
            );
        }
        $runtime = new Runtime($checkout);
        foreach (['containers', 'volumes', 'networks'] as $kind) {
            Native::require(
                $runtime->ids($kind) === [],
                'Runtime-free fixture has native project '.$kind.'; use its owning teardown'
            );
        }
        $tags = Native::run(['docker', 'image', 'ls', '--format', '{{.Repository}}:{{.Tag}}'], $safe, capture: true);
        foreach (explode("\n", $tags) as $tag) {
            Native::require(
                !str_starts_with($tag, $checkout->project.'-'),
                'Runtime-free fixture has task image tags; use its owning teardown'
            );
        }
        $builders = Native::run(['docker', 'buildx', 'ls', '--format', '{{.Name}}'], $safe, capture: true);
        $cache = Native::run([
            'docker', 'volume', 'ls', '-q', '--filter', 'name=^buildx_buildkit_'.$checkout->project.'0_state$'
        ], $safe, capture: true);
        Native::require(
            !in_array($checkout->project, explode("\n", $builders), true) && $cache === '',
            'Runtime-free fixture has a task builder/cache; use its owning teardown'
        );
    }

    /**
     * Checks the effective hook inventories in both relevant contexts
     */
    private function checkHooks(bool $present): void
    {
        $safe = $this->checkout->safe;
        foreach ($present ? [$safe, $this->checkout->path] : [$safe] as $directory) {
            foreach (['pre-remove', 'post-remove'] as $phase) {
                $output = Native::run(['wt', 'hook', 'show', $phase, '--format=json'], $directory, capture: true);
                // Do not accept an empty JSON object as an empty native inventory.
                Native::require(str_starts_with(ltrim($output), '['), 'Worktrunk hook inventory unavailable');
                $context = $directory === $safe ? 'canonical' : 'target';
                $runtime = $this->publication === null ? 'runtime absence qualified' : 'Docker teardown completed';
                foreach (Native::decode($output) as $hook) {
                    Native::require(
                        $this->publication !== null && $phase === 'pre-remove'
                        && ($hook['type'] ?? null) === $phase && ($hook['source'] ?? null) === 'project'
                        && ($hook['name'] ?? null) === 'runtime' && ($hook['template'] ?? null) === self::DOWN_HOOK,
                        'Unqualified Worktrunk '.$phase.' hook in '.$context.' context; source retained, '.$runtime
                    );
                }
            }
        }
    }

    /**
     * Verifies the exact source, registration and ref immediately before removal
     */
    private function checkSource(bool $present, string $branch, ?string $ref): void
    {
        $checkout = $this->checkout;
        $safe = $checkout->safe;
        if ($present) {
            $current = Checkout::resolve($safe, $checkout->path);
            Native::require(
                $current->registration === $checkout->registration,
                'Source registration changed before removal'
            );
            $located = $current->locatedRegistration();
            Native::require($located === null || $located['branch'] === $branch, 'Runtime locator branch changed');
            Native::require(
                Native::run(['git', 'rev-parse', 'HEAD'], $checkout->path, capture: true) === $this->expectedOid,
                'Source OID changed; unique work retained'
            );
            Native::require(Native::run(
                ['git', 'status', '--porcelain', '--untracked-files=all'],
                $checkout->path,
                capture: true
            ) === '', 'Dirty/unique source retained');
            if ($this->publication === null) {
                Native::require(
                    Native::run(
                        ['git', 'ls-files', '--others', '--ignored', '--exclude-standard'],
                        $checkout->path,
                        capture: true
                    ) === '',
                    'Ignored/private output remains; dispose only known temporary output after consumers end'
                );
            }
        } else {
            $this->checkAbsent($branch);
            Native::require(
                ($checkout->locatedRegistration()['branch'] ?? null) === $branch,
                'Runtime locator changed; retain ref'
            );
            Native::require(
                !file_exists($safe.'/'.$branch) && !is_link($safe.'/'.$branch),
                'Surviving ref also names a local path; retain ref'
            );
        }
        Native::require(
            $ref === null || $this->refOid($ref) === $this->expectedOid,
            'Exact source ref/OID changed; unique work retained'
        );
        if ($this->publication === null) {
            Native::run(['git', 'merge-base', '--is-ancestor', $this->expectedOid, 'HEAD'], $safe);
        }
    }

    /**
     * Reads only the named full local ref, without Git revision guessing
     */
    private function refOid(?string $ref): string
    {
        if ($ref === null) {
            return '';
        }
        $rows = Native::run(
            ['git', 'for-each-ref', '--format=%(refname) %(objectname)', $ref],
            $this->checkout->safe,
            capture: true
        );
        foreach (explode("\n", $rows) as $row) {
            if (str_starts_with($row, $ref.' ')) {
                return substr($row, strlen($ref) + 1);
            }
        }

        return '';
    }

    /**
     * Runs one foreground native removal and qualifies its actual result
     */
    private function removeNative(bool $present, string $branch): string
    {
        $target = $present ? $this->checkout->path : $branch;
        Native::require($target !== '', 'No exact native removal target');
        fwrite(STDERR, 'Starting guarded Worktrunk removal'.PHP_EOL);
        [$status, $output, $diagnostics] = Native::observe([
            'wt', 'remove', '--foreground', '--format=json', '--yes', '--', $target
        ], $this->checkout->safe, 120);
        if ($diagnostics !== '') {
            fwrite(STDERR, $diagnostics);
        }
        Native::require($status === 0, 'Worktrunk removal failed; inspect partial effects without force');
        $results = Native::decode($output);
        Native::require(
            array_is_list($results) && count($results) === 1 && is_array($results[0]),
            'Unknown Worktrunk removal result; inspect partial effects'
        );
        $actual = $results[0];
        $outcome = $actual['branch_outcome'] ?? null;
        $eligible = ['deleted', 'retained_unmerged'];
        $matchingTarget = ($actual['path'] ?? null) === $this->checkout->path;
        if (!$present) {
            $matchingTarget = array_key_exists('detached_worktree', $actual) && $actual['detached_worktree'] === null
                && is_bool($actual['pruned'] ?? null);
        }
        Native::require(
            ($actual['kind'] ?? null) === ($present ? 'worktree' : 'branch_only')
            && ($actual['branch'] ?? null) === $branch && array_key_exists('branch_checked_out_at', $actual)
            && $actual['branch_checked_out_at'] === null && $matchingTarget
            && is_string($outcome) && in_array($outcome, $eligible, true),
            'Unqualified Worktrunk removal outcome; inspect actual source/ref/registration, never force'
        );

        return $outcome;
    }

    /**
     * Verifies retired source, registration, ref and runtime before cleaning config
     */
    private function complete(string $branch, ?string $ref, string $branchOutcome): void
    {
        $retained = $branchOutcome === 'retained_unmerged' ? $this->expectedOid : null;
        $this->checkAbsent($branch);
        Native::require($this->refOid($ref) === ($retained ?? ''), 'Worktrunk ref postcondition changed');
        $this->publication?->checkOutcomeLocation($this->checkout);
        $this->teardown();
        $this->checkAbsent($branch);
        Native::require($this->refOid($ref) === ($retained ?? ''), 'Worktrunk ref postcondition changed');
        $this->removeConfig();
        $this->report(['ref' => $ref, 'retained_oid' => $retained], $branchOutcome);
    }

    /**
     * Verifies that neither source nor a conflicting registration remains
     */
    private function checkAbsent(string $branch): void
    {
        $path = $this->checkout->path;
        $registrations = Checkout::registrations($this->checkout->safe);
        Native::require(
            !file_exists($path) && !is_link($path),
            'Source path remains or reappeared; inspect actual outcome, never force'
        );
        foreach ($registrations as $entry) {
            Native::require(
                $entry['path'] !== $path && ($branch === '' || $entry['branch'] !== $branch),
                'Source or ref has a registered owner; inspect actual outcome, never force'
            );
        }
    }

    /**
     * Removes an empty terminal directory after the native absence check in down
     */
    private function removeEmptyState(): void
    {
        $checkout = $this->checkout;
        $state = $checkout->state();
        if ($checkout->emptyRetiredState()) {
            $protection = new SourceProtection($checkout);
            $protection->checkTree($state);
            $protection->checkConsumers();
            $this->checkAbsent('');
            Native::require(
                $checkout->emptyRetiredState() && @rmdir($state),
                'Unlocated configuration changed or remains; retain it'
            );
        }
        clearstatcache(true);
        Native::require(
            !file_exists($checkout->state()) && !file_exists($checkout->legacyCache()),
            'Unlocated generated configuration remains; inspect exact state, never infer retirement'
        );
    }

    /**
     * Removes only checkout-owned generated configuration, leaving the locator last
     */
    private function removeConfig(): void
    {
        clearstatcache(true);
        $state = $this->checkout->state();
        $cache = $this->checkout->legacyCache();
        if (!is_dir($state) && !is_dir($cache)) {
            return;
        }
        $locator = $this->checkout->locatedRegistration();
        Native::require($locator !== null, 'Cannot retire unlocated configuration');
        $files = @scandir($state);
        $known = ['down.json', 'override.yaml', 'locator.json'];
        $external = $this->checkout->externalRuntime();
        $allowed = $external ? [...$known, 'output'] : $known;
        Native::require(
            $files !== false && array_diff($files, ['.', '..', ...$allowed]) === [],
            'Unknown generated configuration entries; retain state'
        );
        foreach ($known as $file) {
            Native::require(
                !is_link($state.'/'.$file) && (!file_exists($state.'/'.$file) || is_file($state.'/'.$file)),
                'Unexpected generated configuration entry; retain state'
            );
        }
        $protection = new SourceProtection($this->checkout);
        $protection->checkTree($state);
        if (is_dir($cache)) {
            Native::require(@scandir($cache) === ['.', '..'], 'Unknown legacy Compose scratch; preserve its contents');
            $protection->checkTree($cache);
        }
        $protection->checkConsumers();
        Native::require($this->checkout->locatedRegistration() === $locator, 'Runtime locator changed before disposal');
        $this->publication?->checkOutcomeLocation($this->checkout);
        if ($external && file_exists($state.'/output')) {
            Native::require(is_dir($state.'/output') && !is_link($state.'/output'), 'Unexpected runtime output');
            $this->removeOutput($state.'/output');
        }
        if (is_dir($cache)) {
            Native::require(@rmdir($cache), 'Legacy Compose scratch remains');
        }
        foreach ($known as $file) {
            Native::unlink($state.'/'.$file);
        }
        Native::require(@rmdir($state), 'Generated configuration remains; inspect exact state');
        clearstatcache(true);
        Native::require(!file_exists($state) && !is_link($state), 'Generated configuration reappeared');
    }

    /**
     * Removes the disposable output tree without following symlinks
     */
    private function removeOutput(string $output): void
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($output, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $path = $entry->getPathname();
            if (!$entry->isLink() && $entry->isDir()) {
                Native::require(@rmdir($path), 'Runtime output directory remains');
            } else {
                Native::unlink($path);
            }
        }
        Native::require(@rmdir($output), 'Runtime output remains');
    }

    /**
     * Reports only verified closeout observations
     *
     * @phpstan-param array<string, bool|string|null> $detail
     */
    private function report(array $detail, string $branchOutcome): void
    {
        echo Native::encode([
            'project'             => $this->checkout->project,
            'eligible_closeout'   => true,
            'source_absent'       => true,
            'registration_absent' => true,
            'runtime_absent'      => true,
            'config_absent'       => true,
            'branch_outcome'      => $branchOutcome,
            ...$detail
        ]).PHP_EOL;
    }
}
