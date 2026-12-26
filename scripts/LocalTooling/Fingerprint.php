<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use Closure;

/**
 * Class Fingerprint
 */
final class Fingerprint
{
    /**
     * Computes a digest of bytes, modes and resolved link targets
     *
     * @phpstan-param (Closure(string): bool)|null $exclude
     * @phpstan-param array<string, true> $ancestors
     */
    public static function tree(string $path, ?Closure $exclude = null, array $ancestors = []): string
    {
        clearstatcache(true, $path);
        Native::require(!isset($ancestors[$path]), 'Cyclic input link');
        $info = @lstat($path);
        Native::require($info !== false, 'Missing or unreadable input');
        $mode = $info['mode'] & 07777;
        $ancestors[$path] = true;
        if (is_link($path)) {
            $link = @readlink($path);
            $target = realpath($path);
            Native::require($link !== false && $target !== false, 'Missing, unreadable or cyclic input link');

            return self::digest(['link', $mode, $link, self::tree($target, ancestors: $ancestors)]);
        }
        if (is_dir($path)) {
            $names = @scandir($path, SCANDIR_SORT_ASCENDING);
            Native::require($names !== false, 'Unreadable input directory');
            $children = [];
            foreach ($names as $name) {
                $child = $path.'/'.$name;
                if ($name !== '.' && $name !== '..' && !($exclude !== null && $exclude($child))) {
                    $children[] = [$name, self::tree($child, $exclude, $ancestors)];
                }
            }

            return self::digest(['directory', $mode, $children]);
        }
        Native::require(($info['mode'] & 0170000) === 0100000, 'Special input file disables caching');
        $digest = @hash_file('sha256', $path);
        Native::require($digest !== false, 'Unreadable input file');

        return self::digest(['file', $mode, $digest]);
    }

    /**
     * Computes a digest of sources, dependencies and tracked files in output trees
     *
     * @phpstan-param list<string> $outputs
     */
    public static function source(string $root, array $outputs): string
    {
        $excluded = [
            '.git', '.runs', 'var', '.idea', '.vscode', '.DS_Store', 'graphify-out', '__pycache__',
            '.phpcs-cache', '.phpunit.cache', '.phpunit.result.cache', ...$outputs
        ];
        Native::require(is_file($root.'/vendor/autoload.php'), 'Installed dependencies are missing');
        $tracked = Native::run(['git', 'ls-files', '-z', '--', 'var', ...$outputs], $root, capture: true);
        $trackedRuntime = [];
        foreach (explode("\0", $tracked) as $name) {
            if ($name !== '') {
                $trackedRuntime[$name] = self::tree($root.'/'.$name);
            }
        }
        $source = self::tree($root, static function (string $path) use ($root, $excluded): bool {
            $relative = substr($path, strlen($root) + 1);
            $parts = explode('/', $relative);
            if (
                in_array($parts[0], $excluded, true) || in_array($relative, $excluded, true)
                || in_array(basename($path), ['.DS_Store', '__pycache__'], true)
                || in_array($relative, ['client/node_modules/.cache', 'client/node_modules/.vite-temp'], true)
            ) {
                return true;
            }
            if ($parts[0] !== 'planning' || !is_file($path) || is_link($path)) {
                return false;
            }
            $name = basename($path);

            return str_ends_with($name, '.md')
                && !in_array($name, ['CONVENTIONS.md', 'AGENTS.md', 'CLAUDE.md', 'SKILL.md'], true)
                && !str_ends_with($name, '_TEMPLATE.md') && array_intersect(['agents', 'adr'], $parts) === [];
        });

        return self::digest([$source, $trackedRuntime]);
    }

    /**
     * Computes fingerprints of runtime configuration and current fixture data
     *
     * @phpstan-param array<mixed> $config
     *
     * @return array{string, string}
     */
    public static function runtime(string $root, array $config): array
    {
        $checkout = Checkout::resolve($root, null);
        $runtime = new Runtime($checkout);
        $engine = $checkout->managedEngine();
        if ($engine === null) {
            [$command, $environment] = $checkout->compose($root);
            $runtime->guard();
            $inspect = $runtime->containers(...);
            $nativeModel = Native::run([...$command, 'config', '--format=json'], $root, $environment, capture: true);
            $model = Native::decode($nativeModel);
            Native::require(
                isset($model['services']) && is_array($model['services']),
                'Runtime service model unavailable'
            );
            $probeCommand = static fn (array $args): array => [...$command, ...$args];
        } else {
            $inspect = static fn (): array => $runtime->managedContainers($engine);
            $environment = Checkout::environment();
            $model = null;
        }
        $containers = $inspect();
        $running = $config['running'] ?? [];
        $identities = self::identities($containers, $checkout->project, $running);
        $images = [];
        if ($model === null) {
            $probeCommand = static fn (array $args): array => [
                ...$runtime->managedExec($containers, $args[2]), ...array_slice($args, 3)
            ];
            foreach ($containers as $container) {
                $service = $container['Config']['Labels']['com.docker.compose.service'] ?? null;
                if (in_array($service, $running, true)) {
                    $images[$service] = self::imageId($root, $container['Config']['Image']);
                }
            }
        } else {
            foreach ($model['services'] as $name => $service) {
                $images[$name] = self::imageId($root, $service['image']);
            }
        }
        foreach ($config['extra_images'] ?? [] as $role) {
            $variable = $config['extra_image_environment'][$role] ?? '';
            $image = ($variable === '' ? false : getenv($variable)) ?: $checkout->project.'-'.$role;
            $images[$role] = self::imageId($root, $image);
        }
        $probes = [];
        foreach ($config['runtime_probes'] ?? [] as $probe) {
            $probes[] = Native::run($probeCommand($probe), $root, $environment, capture: true);
        }
        $data = [];
        foreach ($config['data_probes'] ?? [] as $probe) {
            $data[] = Native::run($probeCommand($probe), $root, $environment, capture: true);
        }
        $tools = ['php' => self::tree(PHP_BINARY)];
        foreach (['docker', 'git'] as $tool) {
            $path = Native::run(['/bin/sh', '-c', 'command -v "$1"', 'tool-identity', $tool], $root, capture: true);
            Native::require($path !== '' && is_executable($path), 'Missing runtime tool: '.$tool);
            $tools[$tool] = self::tree($path);
        }
        $daemon = Native::query(['docker', 'info', '--format=json'], $root);
        Native::require(
            isset($daemon['ID'], $daemon['ServerVersion'], $daemon['KernelVersion']),
            'Docker daemon identity unavailable'
        );
        $observation = [
            'model'       => $model,
            'images'      => $images,
            'containers'  => $identities,
            'probes'      => $probes,
            'tools'       => $tools,
            'php'         => [PHP_VERSION, get_loaded_extensions(), ini_get_all(null, false)],
            'os'          => php_uname(),
            'daemon'      => [$daemon['ID'], $daemon['ServerVersion'], $daemon['KernelVersion']],
            'environment' => getenv()
        ];
        Native::require(
            self::digest($identities) === self::digest(self::identities($inspect(), $checkout->project, $running)),
            'Runtime changed during evidence collection'
        );

        return [self::digest($observation), self::digest([...$observation, 'probes' => [...$probes, ...$data]])];
    }

    /**
     * Computes fingerprints of the required gate outputs
     *
     * @phpstan-param list<string> $outputs
     *
     * @return array<string, string>
     */
    public static function artifacts(Checkout $checkout, array $outputs): array
    {
        $artifacts = [];
        foreach ($outputs as $path) {
            $artifacts[$path] = self::tree($checkout->outputPath($path));
        }

        return $artifacts;
    }

    /**
     * Gets the immutable image identity behind the selected runtime tag
     */
    private static function imageId(string $root, string $image): string
    {
        $id = Native::query(['docker', 'image', 'inspect', $image], $root)[0]['Id'] ?? null;
        Native::require(is_string($id) && $id !== '', 'Image identity unavailable');

        return $id;
    }

    /**
     * Returns complete identities after verifying the required services are running
     *
     * @phpstan-param list<array<mixed>> $containers
     * @phpstan-param list<string> $running
     *
     * @return array<string, array<mixed>>
     */
    private static function identities(array $containers, string $project, array $running): array
    {
        $identities = [];
        $services = [];
        foreach ($containers as $container) {
            $labels = $container['Config']['Labels'] ?? [];
            if (($labels['com.docker.compose.project'] ?? null) !== $project) {
                continue;
            }
            $identity = [];
            foreach (['Id', 'Created', 'Image', 'Config', 'HostConfig', 'Mounts'] as $key) {
                Native::require(array_key_exists($key, $container), 'Incomplete runtime identity');
                $identity[$key] = $container[$key];
            }
            Native::require(
                isset($container['State']['StartedAt'], $container['State']['Running']),
                'Missing container state'
            );
            $identity['StartedAt'] = $container['State']['StartedAt'];
            $identities[$container['Id']] = $identity;
            $services[$labels['com.docker.compose.service'] ?? $container['Id']] = $container['State']['Running'];
        }
        foreach ($running as $service) {
            Native::require(($services[$service] ?? false) === true, 'Required service is not running: '.$service);
        }

        return $identities;
    }

    /**
     * Computes a stable digest, including non-UTF-8 filesystem names
     */
    private static function digest(mixed $value): string
    {
        return hash('sha256', serialize(self::ordered($value)));
    }

    /**
     * Sorts maps without changing list order or discarding object identity
     */
    private static function ordered(mixed $value): mixed
    {
        if (is_object($value)) {
            $fields = get_object_vars($value);
            ksort($fields, SORT_STRING);

            return (object) array_map(self::ordered(...), $fields);
        }
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::ordered(...), $value);
    }
}
