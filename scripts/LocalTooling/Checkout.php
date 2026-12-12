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
        $selector ??= $main ? $safe : $root;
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
            $project = $checkout === $safe ? self::configuration($root)['project'] : self::identity($safe, $checkout);
            Native::require(
                is_string($project) && preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $project) === 1,
                'Invalid Compose project'
            );

            return new self($safe, $checkout, $project, $entry);
        }
        Native::require(
            $removed && str_starts_with($selector, '/') && Native::physical($selector) === $selector,
            'Expected a registered worktree or exact retired absolute path'
        );
        $project = self::identity($safe, $selector);
        $selection = new self($safe, $selector, $project, null);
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
                    'path'   => Native::physical($fields['worktree']),
                    'branch' => str_starts_with($branch, 'refs/heads/') ? substr($branch, 11) : $branch
                ];
            }
        }
        Native::require($registrations !== [], 'No registered Git worktrees');

        return $registrations;
    }

    /**
     * Checks for a full Git object identifier without accepting a revision expression
     */
    public static function isFullOid(string $oid): bool
    {
        return preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/', $oid) === 1;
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
        clearstatcache(true);
        $path = $this->state().'/locator.json';
        Native::require(!is_link($path) && (!file_exists($path) || is_file($path)), 'Unexpected runtime locator');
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
            $this->registration !== null && $this->isolated() && is_file($marker) && !is_link($marker),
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
        $state = $this->safe.'/var/worktrees/'.$this->project;
        Native::require(Native::physical($state) === $state, 'Runtime configuration alias refused');

        return $state;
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
        $config = self::configurationObject(Native::read($root.'/etc/local-tooling.json'));
        [$command, $environment, $mountGit] = self::composeInput(
            $this->path,
            $this->project,
            $config,
            $this->isolated()
        );
        $model = Native::query([...$command, 'config', '--format=json'], $this->path, $environment);
        $override = $this->override($model, $mountGit);
        $state = $this->state();
        Native::privateFile($state.'/override.yaml', $override);
        $locator = [...($this->registration ?? []), 'project' => $this->project];
        Native::privateFile($state.'/locator.json', Native::encode($locator).PHP_EOL);

        return [[...$command, '--file', $state.'/override.yaml'], $environment];
    }

    /**
     * Returns the physical common Git metadata directory
     */
    public function gitCommon(): string
    {
        return Native::run(
            ['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'],
            $this->path,
            capture: true
        );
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
        if ($required) {
            Native::require(!is_link($locator), 'Unexpected runtime locator');
        }
        if (!is_file($locator)) {
            Native::require(!$required, 'Exact retired checkout locator required');

            return null;
        }
        $entry = Native::decode(Native::read($locator));
        Native::require(
            ($entry['path'] ?? null) === $this->path && ($entry['project'] ?? null) === $this->project,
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
            if ($mountGit && is_file($this->path.'/.git')) {
                $common = $this->gitCommon();
                $mount = ['type' => 'bind', 'source' => $common, 'target' => $common, 'read_only' => true];
                $lines[] = '    volumes: '.Native::encode([$mount]);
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
