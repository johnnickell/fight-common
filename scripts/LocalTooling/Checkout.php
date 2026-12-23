<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use stdClass;

/**
 * Class Checkout
 */
final readonly class Checkout
{
    /**
     * Constructs Checkout
     *
     * @phpstan-param array{path: string, branch: string}|null $registration
     */
    private function __construct(
        public string $safe,
        public string $path,
        public string $project,
        private string $runtime,
        public ?array $registration
    ) {
    }

    /**
     * Reads the calling checkout's tooling settings
     *
     * @return array<mixed>
     */
    public static function configuration(string $root): array
    {
        return Native::decode(Native::read($root.'/etc/local-tooling.json'));
    }

    /**
     * Reads tooling settings with a well-formed image-role list
     *
     * @return array{stdClass, non-empty-list<string>, string}
     */
    public static function imageConfiguration(string $root): array
    {
        // Associative decoding would also accept a JSON object with numeric keys as a list.
        $source = Native::read($root.'/etc/local-tooling.json');
        $configuration = self::configurationObject($source);
        $roles = $configuration->images ?? null;
        Native::require(is_array($roles) && $roles !== [], 'Expected a non-empty tooling image-role list');
        foreach ($roles as $role) {
            Native::require(
                is_string($role) && preg_match('/\A[a-z0-9]+(?:(?:[._]|__|-+)[a-z0-9]+)*\z/', $role) === 1,
                'Invalid tooling image role'
            );
        }
        Native::require(count(array_unique($roles)) === count($roles), 'Duplicate tooling image roles');

        return [$configuration, $roles, $source];
    }

    /**
     * Resolves a native Git registration or the exact path of retired source
     */
    public static function resolve(
        string $root,
        ?string $selector,
        bool $main = false,
        bool $removed = false,
        bool $retiredLocatorRequired = false
    ): self {
        Native::require($selector !== '', 'Expected a --worktree selector');
        $registrations = self::registrations($root);
        $primary = $registrations[0];
        $safe = $primary['path'];
        $selector ??= $main ? $safe : self::gitPath($root, '--show-toplevel');
        $found = [];
        foreach ($registrations as $entry) {
            if (in_array($selector, [$entry['path'], $entry['branch'], basename($entry['path'])], true)) {
                $found[] = $entry;
            }
        }
        Native::require(count($found) <= 1, 'Ambiguous worktree; use the exact registered path');
        if ($found !== []) {
            $entry = $found[0];
            $checkout = $entry['path'];
            $project = $checkout === $safe ? self::configuration($safe)['project'] : self::identity($safe, $checkout);
            Native::require(
                is_string($project) && preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $project) === 1,
                'Invalid Compose project'
            );

            $selection = new self($safe, $checkout, $project, self::runtimePath($safe, $checkout, $project), $entry);
            if ($selection->isolated()) {
                $selection->verifyLinked();
            }
            $selection->locator();

            return $selection;
        }
        Native::require(
            $removed && str_starts_with($selector, '/') && Native::physical($selector) === $selector
            && !self::guardDirectory($selector, 'Expected a registered worktree or exact retired absolute path'),
            'Expected a registered worktree or exact retired absolute path'
        );
        $project = self::identity($safe, $selector);
        $selection = new self($safe, $selector, $project, self::runtimePath($safe, $selector, $project), null);
        $selection->locator($retiredLocatorRequired);

        return $selection;
    }

    /**
     * Removes ambient Compose selectors from native execution
     *
     * @return array<string, string>
     */
    public static function environment(): array
    {
        return array_filter(
            getenv(),
            static fn (string $key): bool => !str_starts_with($key, 'COMPOSE_'),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Reads NUL-delimited native registrations without path unquoting
     *
     * @return non-empty-list<array{path: string, branch: string}>
     */
    public static function registrations(string $root): array
    {
        clearstatcache(true);
        $raw = Native::run(['git', 'worktree', 'list', '--porcelain', '-z'], $root, capture: true);
        $registrations = [];
        foreach (explode("\0\0", $raw) as $block) {
            $fields = [];
            foreach (explode("\0", $block) as $field) {
                [$key, $value] = array_pad(explode(' ', $field, 2), 2, '');
                $fields[$key] = $value;
            }
            if (isset($fields['worktree'])) {
                $branch = $fields['branch'] ?? '';
                $registrations[] = [
                    'path'   => $fields['worktree'],
                    'branch' => str_starts_with($branch, 'refs/heads/') ? substr($branch, 11) : $branch
                ];
            }
        }
        Native::require($registrations !== [], 'No registered Git worktrees');
        $safe = $registrations[0]['path'];
        Native::require(
            realpath($safe) === $safe && self::gitPath($safe, '--show-toplevel') === $safe
            && self::gitPath($safe, '--git-common-dir') === self::gitPath($root, '--git-common-dir'),
            'Canonical checkout and Git common directory do not match'
        );

        return $registrations;
    }

    /**
     * Lists image roles that Compose can build without creating runtime state
     *
     * @return list<string>
     */
    public static function standaloneBuiltImageRoles(string $root, string $project, stdClass $config): array
    {
        [$command, $environment] = self::composeInput($root, $project, $config, false);
        $model = Native::query([...$command, 'config', '--format=json'], $root, $environment);
        Native::require(
            isset($model['services']) && is_array($model['services']) && $model['services'] !== [],
            'Native Compose service model unavailable'
        );
        $roles = [];
        foreach ($model['services'] as $name => $service) {
            Native::require(is_string($name) && is_array($service), 'Invalid native Compose service');
            if (!empty($service['build'])) {
                $roles[] = $name;
            }
        }

        return $roles;
    }

    /**
     * Reads the surviving locator of an exact retired source path
     *
     * @return array{path: string, branch: string}|null
     */
    public function locatedRegistration(): ?array
    {
        $entry = $this->locator();
        if ($entry === null) {
            return null;
        }
        $branch = $entry['branch'] ?? null;
        Native::require(is_string($branch), 'Runtime locator branch unavailable; retain source and ref');

        return ['path' => $this->path, 'branch' => $branch];
    }

    /**
     * Verifies both sides of a live linked checkout registration
     */
    public function verifyLinked(): void
    {
        clearstatcache(true);
        $marker = $this->path.'/.git';
        Native::require(
            $this->registration !== null && $this->isolated() && realpath($this->path) === $this->path
            && is_file($marker) && !is_link($marker),
            'Expected the absolute path of a live registered linked worktree'
        );
        $identity = Native::run([
            'git', 'rev-parse', '--path-format=absolute', '--show-toplevel', '--git-common-dir', '--absolute-git-dir'
        ], $this->path, capture: true);
        [$top, $common, $admin] = array_pad(explode("\n", $identity, 3), 3, '');
        $expected = Native::run(
            ['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'],
            $this->safe,
            capture: true
        );
        Native::require(
            $top === $this->path && $common === $expected && dirname($admin) === $common.'/worktrees',
            'Checkout registration mismatch'
        );
        $backlink = rtrim(Native::read($admin.'/gitdir'), "\n");
        $backlink = str_starts_with($backlink, '/') ? $backlink : $admin.'/'.$backlink;
        Native::require(realpath($backlink) === $marker, 'Checkout registration points elsewhere');
    }

    /**
     * Reports whether this checkout owns disposable runtime resources
     */
    public function isolated(): bool
    {
        return $this->safe !== $this->path;
    }

    /**
     * Returns the canonical generated Compose state directory
     */
    public function state(): string
    {
        clearstatcache(true);
        Native::require(
            $this->runtime === self::runtimePath($this->safe, $this->path, $this->project),
            'Runtime configuration location changed'
        );

        return $this->runtime;
    }

    /**
     * Checks for the empty directory left after the final locator unlink
     */
    public function emptyRetiredState(): bool
    {
        $state = $this->state();
        $cache = $this->legacyCache();

        return $this->isolated() && $this->registration === null
            && !file_exists($this->path) && !is_link($this->path)
            && !file_exists($cache) && !is_link($cache)
            && is_dir($state) && @scandir($state) === ['.', '..'];
    }

    /**
     * Returns the legacy Compose scratch slot without moving its contents
     */
    public function legacyCache(): string
    {
        return $this->safe.'/.runs/compose/'.$this->project;
    }

    /**
     * Reports whether the runtime uses the sibling layout
     */
    public function externalRuntime(): bool
    {
        return $this->state() !== $this->safe.'/var/worktrees/'.$this->project;
    }

    /**
     * Resolves checkout-local or sibling runtime output for host tooling
     */
    public function outputPath(string $relative): string
    {
        if ($this->externalRuntime() && in_array($relative, ['var/cache/composer', 'var/reports'], true)) {
            return $this->state().'/output/'.substr($relative, 4);
        }

        return $this->path.'/'.$relative;
    }

    /**
     * Returns the engine recorded by the shared Compose allocation, if present
     */
    public function managedEngine(): ?string
    {
        $locator = $this->locator();
        if (!array_key_exists('compose_daemon', $locator ?? [])) {
            return null;
        }
        $engine = $locator['compose_daemon'];
        Native::require(
            is_string($engine) && $engine !== '' && ($locator['main'] ?? null) === $this->safe
            && $this->registration !== null && ($locator['branch'] ?? null) === $this->registration['branch'],
            'Managed runtime does not match this checkout; use the original fight-project assignment'
        );

        return $engine;
    }

    /**
     * Composes explicit project options and writes the native override and locator
     *
     * @return array{non-empty-list<string>, array<string, string>}
     */
    public function compose(string $root): array
    {
        Native::require(is_dir($this->path), 'Selected source is absent');
        $this->guardMutableTrees();
        Native::require($this->managedEngine() === null, 'Use fight-project to manage this checkout');
        $config = self::configurationObject(Native::read($root.'/etc/local-tooling.json'));
        [$command, $environment, $mountGit] = self::composeInput(
            $this->path,
            $this->project,
            $config,
            $this->isolated()
        );
        $model = Native::query([...$command, 'config', '--format=json'], $this->path, $environment);
        $state = $this->state();
        $this->writeLocator();
        Native::privateFile($state.'/override.yaml', $this->override($model, $mountGit));

        return [[...$command, '--file', $state.'/override.yaml'], $environment];
    }

    /**
     * Records the registered checkout before creating or retiring its runtime
     */
    public function writeLocator(): void
    {
        Native::require($this->registration !== null, 'Cannot create a locator for unregistered source');
        $state = $this->state();
        $locator = [...$this->registration, 'project' => $this->project];
        if ($this->externalRuntime()) {
            $locator['runtime'] = $state;
        }
        // Stage the first sibling locator outside its slot so interruption leaves the slot empty.
        $stagingDirectory = $this->externalRuntime() && $this->locator() === null ? dirname($state) : null;
        Native::privateFile(
            $state.'/locator.json',
            Native::encode($locator).PHP_EOL,
            stagingDirectory: $stagingDirectory
        );
    }

    /**
     * Returns the physical common Git metadata directory
     */
    public function gitCommon(): string
    {
        return self::gitPath($this->path, '--git-common-dir');
    }

    /**
     * Reads one absolute Git metadata path
     */
    private static function gitPath(string $path, string $option): string
    {
        return Native::run(['git', 'rev-parse', '--path-format=absolute', $option], $path, capture: true);
    }

    /**
     * Checks stored spelling and distinguishes confirmed absence from unresolved identity
     */
    private static function exactEntryExists(string $path, string $error): bool
    {
        // realpath may preserve a case alias instead of returning the stored name.
        $entries = @scandir(dirname($path), SCANDIR_SORT_NONE);
        Native::require($entries !== false, $error);
        $exact = in_array(basename($path), $entries, true);
        if (@lstat($path) !== false) {
            Native::require($exact, $error);

            return true;
        }
        Native::require(!$exact && !posix_access($path, POSIX_F_OK) && posix_get_last_error() === PCNTL_ENOENT, $error);

        return false;
    }

    /**
     * Resolves one runtime location without moving existing generated state
     */
    private static function runtimePath(string $safe, string $checkout, string $project): string
    {
        $workspace = dirname($safe).'/.worktrees/'.basename($safe);
        $legacy = $safe.'/var/worktrees/'.$project;
        $external = $workspace.'/runtime/'.$project;
        $cache = $safe.'/.runs/compose/'.$project;
        $hasLegacy = self::guardDirectory($legacy);
        $hasExternal = self::guardDirectory($external);
        $hasCache = self::guardDirectory($cache);
        $hasLegacy = $hasLegacy || $hasCache;
        $externalSlot = dirname($checkout) === $workspace.'/source';
        Native::require(!$hasExternal || ($externalSlot && !$hasLegacy), 'Competing or foreign runtime state');

        return $externalSlot && !$hasLegacy ? $external : $legacy;
    }

    /**
     * Verifies exact directories up to the path or the first missing component
     */
    private static function guardDirectory(string $path, ?string $error = null): bool
    {
        $parent = '';
        foreach (explode('/', ltrim($path, '/')) as $name) {
            $parent .= '/'.$name;
            $message = $error ?? 'Unsafe runtime configuration directory: '.$parent;
            if (!self::exactEntryExists($parent, $message)) {
                return false;
            }
            Native::require(
                !is_link($parent) && is_dir($parent) && is_readable($parent) && is_executable($parent),
                $message
            );
        }

        return true;
    }

    /**
     * Reads settings without losing the distinction between objects and lists
     */
    private static function configurationObject(string $source): stdClass
    {
        $config = json_decode($source, flags: JSON_THROW_ON_ERROR);
        Native::require($config instanceof stdClass, 'Expected a tooling configuration object');

        return $config;
    }

    /**
     * Composes explicit native model inputs for the selected checkout
     *
     * @return array{non-empty-list<string>, array<string, string>, bool}
     */
    private static function composeInput(string $path, string $project, stdClass $config, bool $isolated): array
    {
        $mountGit = property_exists($config, 'mount_git') ? $config->mount_git : true;
        Native::require(is_bool($mountGit), 'Expected a boolean tooling mount_git setting');
        $uid = (string) posix_getuid();
        $gid = (string) posix_getgid();
        $environment = self::environment();
        $configured = property_exists($config, 'environment') ? $config->environment : new stdClass();
        Native::require($configured instanceof stdClass, 'Expected a tooling environment map');
        foreach ((array) $configured as $key => $value) {
            Native::require(
                is_string($key) && preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $key) === 1,
                'Invalid tooling environment name'
            );
            Native::require(is_string($value) && !str_contains($value, "\0"), 'Invalid tooling environment value');
            $environment[$key] = strtr($value, [
                '{project}'  => $project,
                '{checkout}' => $path,
                '{uid}'      => $uid,
                '{gid}'      => $gid
            ]);
        }
        $environment['FIGHT_CHECKOUT'] = $path;
        $environment['FIGHT_PROJECT'] = $project;
        $environment['FIGHT_UID'] = $uid;
        $environment['FIGHT_GID'] = $gid;
        $environment['FIGHT_AGENT_OS_DEFAULT_USER'] = $uid.':'.$gid;
        $dotEnv = $path.'/.env';
        $command = [
            'docker', 'compose', '--project-directory', $path, '--project-name', $project,
            '--env-file', !$isolated && is_file($dotEnv) ? $dotEnv : '/dev/null', '--file', $path.'/compose.yaml'
        ];

        return [$command, $environment, $mountGit];
    }

    /**
     * Derives stable project identity from both physical paths
     */
    private static function identity(string $safe, string $checkout): string
    {
        return 'fight-wt-'.substr(hash('sha256', $safe."\0".$checkout), 0, 12);
    }

    /**
     * Reads the path and project binding used by native runtime teardown
     *
     * @return array<mixed>|null
     */
    private function locator(bool $required = false): ?array
    {
        $locator = $this->state().'/locator.json';
        if (!is_dir($this->runtime) || !self::exactEntryExists($locator, 'Unexpected runtime locator')) {
            Native::require(!$required, 'Exact retired checkout locator required');
            Native::require(
                !$this->externalRuntime() || !is_dir($this->runtime) || @scandir($this->runtime) === ['.', '..'],
                'Unlocated sibling runtime state; resolve its ownership first'
            );

            return null;
        }
        Native::require(!is_link($locator) && is_file($locator), 'Unexpected runtime locator');
        $entry = Native::decode(Native::read($locator));
        Native::require(
            ($entry['path'] ?? null) === $this->path && ($entry['project'] ?? null) === $this->project
            && ($entry['runtime'] ?? ($this->externalRuntime() ? null : $this->runtime)) === $this->runtime,
            'Locator identity mismatch'
        );

        return $entry;
    }

    /**
     * Rejects aliases or outbound links in checkout-local writable trees
     */
    private function guardMutableTrees(): void
    {
        foreach (['vendor', 'var', 'client/node_modules'] as $relative) {
            $base = $this->path.'/'.$relative;
            Native::require(
                Native::physical($base) === $base && !is_link($base) && (!file_exists($base) || is_dir($base)),
                'Mutable tree must belong to this checkout: '.$relative
            );
            if (!is_dir($base)) {
                continue;
            }
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($entries as $entry) {
                Native::require(
                    !$entry->isLink() || Native::contains($this->path, Native::physical($entry->getPathname())),
                    'Mutable-tree symlink escapes this checkout'
                );
            }
        }
    }

    /**
     * Renders the checkout ownership override for the resolved native model
     *
     * @param array<mixed> $model
     */
    private function override(array $model, bool $mountGit): string
    {
        $labels = ['io.fight.checkout' => $this->path];
        $lines = ['services:'];
        Native::require(
            isset($model['services']) && is_array($model['services']),
            'Native Compose service model unavailable'
        );
        foreach ($model['services'] as $name => $service) {
            $lines[] = '  '.$name.':';
            $lines[] = '    labels: '.Native::encode($labels);
            if (!empty($service['build'])) {
                $lines[] = '    image: '.Native::encode($this->project.'-'.$name);
            }
            if ($this->isolated() && !empty($service['ports'])) {
                $ports = [];
                foreach ($service['ports'] as $port) {
                    $ports[] = [
                        'target'    => $port['target'],
                        'published' => '0',
                        'host_ip'   => '127.0.0.1',
                        'protocol'  => $port['protocol'] ?? 'tcp'
                    ];
                }
                $lines[] = '    ports: !override '.Native::encode($ports);
            }
            foreach ($service['volumes'] ?? [] as $mount) {
                if ($mount['type'] === 'bind') {
                    Native::require(
                        Native::contains($this->path, Native::physical($mount['source'])),
                        'Source configuration references storage outside this checkout'
                    );
                }
            }
            $mounts = [];
            if ($mountGit && is_file($this->path.'/.git')) {
                $common = $this->gitCommon();
                $mounts[] = ['type' => 'bind', 'source' => $common, 'target' => $common, 'read_only' => true];
            }
            if ($name === 'php' && $this->externalRuntime()) {
                foreach (['var/cache/composer', 'var/reports'] as $relative) {
                    $output = $this->outputPath($relative);
                    self::guardDirectory($output);
                    Native::directory($output);
                    $mounts[] = ['type' => 'bind', 'source' => $output, 'target' => '/app/'.$relative];
                }
            }
            if ($mounts !== []) {
                $lines[] = '    volumes: '.Native::encode($mounts);
            }
        }
        foreach (['volumes', 'networks'] as $group) {
            if (empty($model[$group])) {
                continue;
            }
            $lines[] = $group.':';
            foreach ($model[$group] as $name => $resource) {
                Native::require(empty($resource['external']), 'Shared external resources require a separate operator');
                $lines[] = '  '.$name.':';
                $lines[] = '    name: '.Native::encode($this->project.'_'.$name);
                $lines[] = '    labels: '.Native::encode($labels);
            }
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }
}
