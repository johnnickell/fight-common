<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use JsonException;
use RuntimeException;

/**
 * Class Runtime
 */
final readonly class Runtime
{
    /**
     * Constructs Runtime
     */
    public function __construct(private Checkout $checkout)
    {
    }

    /**
     * Lists all native containers, including stopped consumers
     *
     * @return list<array<mixed>>
     */
    public function containers(): array
    {
        $safe = $this->checkout->safe;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $ids = self::lines(Native::run(['docker', 'ps', '-aq'], $safe, capture: true));
            if ($ids === []) {
                return [];
            }
            try {
                $containers = Native::query(['docker', 'inspect', ...$ids], $safe);
                Native::require(
                    array_is_list($containers) && count($containers) === count($ids),
                    'Incomplete container inventory'
                );

                return $containers;
            } catch (RuntimeException | JsonException) {
                // Retry only when the native list shows a real concurrent --rm race.
                $current = self::lines(Native::run(['docker', 'ps', '-aq'], $safe, capture: true));
                Native::require(
                    array_diff($ids, $current) !== [] || array_diff($current, $ids) !== [],
                    'Docker container inventory unavailable'
                );
            }
        }

        throw new RuntimeException('Docker container inventory changed repeatedly; retry after concurrent jobs finish');
    }

    /**
     * Lists exact native IDs bearing the selected Compose project label
     *
     * @return list<string>
     */
    public function ids(string $kind): array
    {
        $command = match ($kind) {
            'containers' => ['docker', 'ps', '-aq'],
            'volumes'    => ['docker', 'volume', 'ls', '-q'],
            'networks'   => ['docker', 'network', 'ls', '-q'],
            default      => throw new RuntimeException('Unknown resource kind')
        };

        return self::lines(Native::run([
            ...$command, '--filter', 'label=com.docker.compose.project='.$this->checkout->project
        ], $this->checkout->safe, capture: true));
    }

    /**
     * Reads only containers in the shared allocation on its original engine
     *
     * @return list<array<mixed>>
     */
    public function managedContainers(string $engine): array
    {
        $root = $this->checkout->path;
        Native::require(
            Native::run(['docker', 'info', '--format', '{{.ID}}'], $root, capture: true) === $engine,
            'Original Docker engine does not match the managed checkout'
        );
        $ids = $this->ids('containers');
        if ($ids === []) {
            return [];
        }
        $containers = Native::query(['docker', 'container', 'inspect', ...$ids], $root);
        Native::require(count($containers) === count($ids), 'Incomplete selected container inventory');
        foreach ($containers as $container) {
            $labels = $container['Config']['Labels'] ?? [];
            Native::require(
                ($labels['com.docker.compose.project'] ?? null) === $this->checkout->project
                && ($labels['com.docker.compose.project.working_dir'] ?? null) === $root,
                'Managed container does not match this checkout'
            );
        }

        return $containers;
    }

    /**
     * Returns the exact running managed service command for non-interactive exec
     *
     * @phpstan-param list<array<mixed>> $containers
     * @return non-empty-list<string>
     */
    public function managedExec(array $containers, string $service): array
    {
        $matches = array_values(array_filter(
            $containers,
            static fn (array $container): bool => ($container['State']['Running'] ?? false) === true
                && ($container['Config']['Labels']['com.docker.compose.service'] ?? null) === $service
        ));
        $id = $matches[0]['Id'] ?? null;
        Native::require(
            count($matches) === 1 && is_string($id),
            'Expected one running managed service; check fight-project status: '.$service
        );

        return ['docker', 'exec', '-i', $id];
    }

    /**
     * Finds only the reserved task image tags that exist
     *
     * @phpstan-param non-empty-list<string>|null $roles
     *
     * @return list<string>
     */
    public function imageTags(string $root, ?array $roles = null): array
    {
        if ($roles === null) {
            [, $roles] = Checkout::imageConfiguration($root);
        }
        $expected = [];
        foreach ($roles as $role) {
            $expected[] = $this->checkout->project.'-'.$role.':latest';
        }
        $output = Native::run(['docker', 'image', 'ls', '--format', '{{.Repository}}:{{.Tag}}'], $root, capture: true);
        $tags = array_values(array_intersect($expected, self::lines($output)));
        sort($tags);

        return $tags;
    }

    /**
     * Requires exact project ownership and rejects foreign or stopped consumers
     */
    public function guard(): void
    {
        $containers = $this->containers();
        $owned = [];
        foreach ($containers as $container) {
            Native::require(
                isset($container['Config'], $container['Id'], $container['Mounts']),
                'Incomplete container inventory'
            );
            $labels = $container['Config']['Labels'] ?? [];
            if (($labels['com.docker.compose.project'] ?? null) !== $this->checkout->project) {
                continue;
            }
            Native::require(
                ($labels['io.fight.checkout'] ?? null) === $this->checkout->path,
                'Unknown/foreign project container; retain it'
            );
            foreach ($container['Mounts'] as $mount) {
                if ($mount['Type'] === 'bind' && $mount['Destination'] === '/app') {
                    Native::require(
                        Native::physical($mount['Source']) === $this->checkout->path,
                        'Project container mounts another checkout'
                    );
                }
            }
            $owned[$container['Id']] = true;
        }
        foreach (['volume' => 'volumes', 'network' => 'networks'] as $noun => $kind) {
            foreach ($this->ids($kind) as $resource) {
                $value = Native::query(['docker', $noun, 'inspect', $resource], $this->checkout->safe)[0] ?? [];
                Native::require(
                    ($value['Labels']['io.fight.checkout'] ?? null) === $this->checkout->path,
                    'Unknown/foreign project '.$kind.'; retain it'
                );
                foreach ($containers as $container) {
                    if (!isset($owned[$container['Id']])) {
                        $this->guardForeignConsumer($noun, $value, $container);
                    }
                }
            }
        }
    }

    /**
     * Removes only the selected runtime, independently of source availability
     */
    public function down(string $root): void
    {
        $checkout = $this->checkout;
        $safe = $checkout->safe;
        Native::require($checkout->managedEngine() === null, 'Use fight-project to manage this checkout');
        $this->guard();
        $state = $checkout->state();
        if (
            (!file_exists($state) || $checkout->emptyRetiredState()) && $this->absent(onlyDisposable: false)
            && (!$checkout->isolated() || $this->imageTags($root) === [])
        ) {
            echo 'Runtime already absent; shared images and caches retained'.PHP_EOL;

            return;
        }
        $locator = $checkout->locatedRegistration();
        Native::require(
            $checkout->registration !== null || $locator !== null,
            'Exact retired checkout locator required for remaining native resources or configuration'
        );
        if ($checkout->isolated() && $locator === null) {
            // Plain docker runs can leave owned resources without ever preparing Compose.
            $checkout->writeLocator();
            $locator = $checkout->registration;
        }
        // The empty model finds Compose orphans by native project labels, without live source.
        $cleanup = $state.'/down.json';
        $model = ['services' => (object) [], 'name' => $checkout->project];
        Native::privateFile($cleanup, Native::encode($model).PHP_EOL);
        $command = [
            'docker', 'compose', '--project-directory', $safe, '--project-name', $checkout->project,
            '--env-file', '/dev/null', '--file', $cleanup, 'down', '--remove-orphans'
        ];
        if ($checkout->isolated()) {
            $command[] = '--volumes';
        }
        Native::run($command, $safe, Checkout::environment());
        Native::require($checkout->locatedRegistration() === $locator, 'Runtime locator changed during teardown');
        $this->retireRemaining();
        Native::require($this->absent(onlyDisposable: true), 'Remaining project resources');
        if ($checkout->isolated()) {
            foreach ($this->imageTags($root) as $tag) {
                Native::run(['docker', 'image', 'rm', $tag], $safe);
            }
            Native::require($this->imageTags($root) === [], 'Remaining task image tags');
        }
        Native::require($checkout->locatedRegistration() === $locator, 'Runtime locator changed during teardown');
        echo 'Runtime retired; shared images and build caches retained'.PHP_EOL;
    }

    /**
     * Returns individual IDs from native line-oriented output
     *
     * @return list<string>
     */
    private static function lines(string $output): array
    {
        return $output === '' ? [] : explode("\n", $output);
    }

    /**
     * Rejects storage or network consumption by a container outside the project
     *
     * @phpstan-param array<mixed> $resource
     * @phpstan-param array<mixed> $container
     */
    private function guardForeignConsumer(string $noun, array $resource, array $container): void
    {
        if ($noun === 'volume') {
            Native::require(isset($resource['Name']), 'Incomplete volume inventory');
            foreach ($container['Mounts'] as $mount) {
                Native::require(
                    ($mount['Name'] ?? null) !== $resource['Name'],
                    'Volume has a foreign/stopped consumer'
                );
            }

            return;
        }
        Native::require(
            isset($resource['Id'], $container['NetworkSettings'])
                && array_key_exists('Networks', $container['NetworkSettings']),
            'Incomplete network inventory'
        );
        foreach ($container['NetworkSettings']['Networks'] ?? [] as $network) {
            Native::require(
                ($network['NetworkID'] ?? null) !== $resource['Id'],
                'Network has a foreign/stopped consumer'
            );
        }
    }

    /**
     * Checks native resource absence without guessing from the generated model
     */
    private function absent(bool $onlyDisposable): bool
    {
        foreach (['containers', 'networks', 'volumes'] as $kind) {
            if ($onlyDisposable && $kind === 'volumes' && !$this->checkout->isolated()) {
                continue;
            }
            if ($this->ids($kind) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Removes missed resources after rechecking native ownership
     */
    private function retireRemaining(): void
    {
        $safe = $this->checkout->safe;
        $this->guard();
        $remaining = $this->ids('containers');
        if ($remaining !== []) {
            Native::run(['docker', 'container', 'stop', ...$remaining], $safe);
            $this->guard();
            $remaining = $this->ids('containers');
            if ($remaining !== []) {
                Native::run(['docker', 'container', 'rm', ...$remaining], $safe);
            }
        }
        foreach (['network' => 'networks', 'volume' => 'volumes'] as $noun => $kind) {
            if ($kind === 'volumes' && !$this->checkout->isolated()) {
                continue;
            }
            foreach ($this->ids($kind) as $resource) {
                $this->guard();
                Native::run(['docker', $noun, 'rm', $resource], $safe);
            }
        }
    }
}
