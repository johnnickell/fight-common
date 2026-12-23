<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

/**
 * Class RuntimeCommand
 */
final class RuntimeCommand
{
    /**
     * Dispatches the native checkout runtime command
     *
     * @phpstan-param list<string> $arguments
     */
    public static function run(string $root, array $arguments): int
    {
        umask(0077);
        $phase = null;
        if (($arguments[0] ?? null) === '--build-phase') {
            Native::require(count($arguments) >= 3, 'Missing build phase');
            $phase = $arguments[1];
            $arguments = array_slice($arguments, 2);
        }
        [$action, $selector, $buildOnly, $argv] = self::arguments($arguments);
        if ($action === 'help') {
            echo 'Usage: ./bin/runtime ACTION [--worktree SELECTOR] [ARGS ...]'.PHP_EOL;
            echo 'Actions: up, down, docker, inspect, image-name'.PHP_EOL;
            echo 'For managed published checkout retirement, use fight-project down.'.PHP_EOL;

            return 0;
        }
        if ($phase !== null) {
            self::guardPhase($root, $phase, $action, $selector, $argv);
            $selector = $root;
        }
        if ($action === 'docker' && !in_array($argv[0] ?? null, ['compose', 'run', 'ps'], true)) {
            if ($selector !== null) {
                Checkout::resolve($root, $selector);
            }

            return Native::status(['docker', ...$argv], $root);
        }
        $checkout = Checkout::resolve(
            $root,
            $selector,
            main: in_array($action, ['up', 'down'], true),
            removed: in_array($action, ['down', 'inspect'], true),
            retiredLocatorRequired: $action === 'inspect'
        );
        $runtime = new Runtime($checkout);
        if ($action === 'image-name') {
            Native::require(
                count($argv) === 1 && preg_match('/^[a-z0-9-]*[a-z0-9][a-z0-9-]*$/iD', $argv[0]) === 1,
                'Expected one image role'
            );
            echo $checkout->project.'-'.$argv[0].PHP_EOL;

            return 0;
        }
        if ($action === 'down') {
            Native::require($argv === [], 'Unexpected down arguments');
            $runtime->down($root);

            return 0;
        }
        $engine = $checkout->managedEngine();
        if ($action === 'inspect') {
            if ($engine === null) {
                $runtime->guard();
            } else {
                $runtime->managedContainers($engine);
            }
            $resources = [];
            foreach (['containers', 'networks', 'volumes'] as $kind) {
                $resources[$kind] = $runtime->ids($kind);
            }
            echo Native::encode([
                'checkout'  => $checkout->path,
                'project'   => $checkout->project,
                'runtime'   => $checkout->state(),
                'resources' => $resources
            ]).PHP_EOL;

            return 0;
        }
        if ($engine !== null) {
            return self::managed($checkout, $runtime, $engine, $action, $argv, $phase);
        }
        if ($action === 'docker' && $argv[0] !== 'compose') {
            $runtime->guard();

            return self::plainDocker($root, $checkout, $argv, $phase);
        }
        [$command, $environment] = $checkout->compose($root);
        $runtime->guard();
        if ($action === 'up') {
            Native::require($argv === [], 'Unexpected up arguments');
            self::up($root, $checkout, $command, $environment, $phase, $buildOnly);

            return 0;
        }
        if ($phase === 'composer' || $phase === 'quality') {
            $ps = [...$command, 'ps', '--status', 'running', '--quiet', 'php'];
            $running = Native::run($ps, $checkout->path, $environment, capture: true);
            Native::require($running !== '', 'service "php" is not running; use ./bin/build to prepare this checkout');
            $exec = [...$command, ...array_slice($argv, 1, 3)];

            return self::containerPhase($checkout, $phase, $exec, $environment, $argv);
        }

        return Native::status([...$command, ...array_slice($argv, 1)], $checkout->path, $environment);
    }

    /**
     * Dispatches application tooling without preparing or regenerating the managed runtime
     *
     * @phpstan-param list<string> $argv
     */
    private static function managed(
        Checkout $checkout,
        Runtime $runtime,
        string $engine,
        string $action,
        array $argv,
        ?string $phase
    ): int {
        if ($action === 'up' && $phase === 'services') {
            $runtime->managedExec($runtime->managedContainers($engine), 'php');

            return 0;
        }
        Native::require($action === 'docker', 'Use fight-project for managed lifecycle and status');
        $containers = $runtime->managedContainers($engine);
        if ($argv[0] !== 'compose') {
            return self::plainDocker($checkout->path, $checkout, $argv, $phase, managed: true);
        }
        Native::require(
            array_slice($argv, 0, 3) === ['compose', 'exec', '-T'] && isset($argv[4]),
            'Use fight-project for managed lifecycle and status; wrappers support non-interactive exec'
        );
        $exec = $runtime->managedExec($containers, $argv[3]);
        if ($phase === 'composer' || $phase === 'quality') {
            return self::containerPhase($checkout, $phase, $exec, Checkout::environment(), $argv);
        }

        return Native::status([...$exec, ...array_slice($argv, 4)], $checkout->path);
    }

    /**
     * Parses wrapper options without rewriting the forwarded Docker tokens
     *
     * @phpstan-param list<string> $arguments
     *
     * @return array{string, ?string, bool, list<string>}
     */
    private static function arguments(array $arguments): array
    {
        $action = '';
        $selector = null;
        $buildOnly = false;
        $argv = [];
        $count = count($arguments);
        for ($index = 0; $index < $count; $index++) {
            $argument = $arguments[$index];
            if ($action === 'docker' && $argument === '--') {
                // A separator within the native command also belongs to Docker.
                $argv = [...$argv, ...array_slice($arguments, $argv === [] ? $index + 1 : $index)];
                break;
            }
            if (($action !== 'docker' || $argv === []) && ($argument === '--help' || $argument === '-h')) {
                return ['help', null, false, []];
            }
            if ($argument === '--worktree' || str_starts_with($argument, '--worktree=')) {
                if ($argument === '--worktree') {
                    $selector = $arguments[++$index] ?? null;
                    Native::require(
                        $selector !== null && !str_starts_with($selector, '--'),
                        'Expected a --worktree selector'
                    );
                } else {
                    $selector = substr($argument, 11);
                }
                Native::require($selector !== '', 'Expected a --worktree selector');
            } elseif ($argument === '--build-only' && ($action !== 'docker' || $argv === [])) {
                $buildOnly = true;
            } elseif ($action === '') {
                $action = $argument;
                Native::require(
                    in_array(
                        $action,
                        ['up', 'down', 'inspect', 'docker', 'image-name'],
                        true
                    ),
                    'Expected runtime action: up, down, inspect, docker or image-name; see ./bin/runtime --help'
                );
            } else {
                $argv[] = $argument;
            }
        }
        Native::require($action !== '', 'Expected a runtime action; see ./bin/runtime --help');

        return [$action, $selector, $buildOnly, $argv];
    }

    /**
     * Validates the private command and its admitted checkout
     *
     * @phpstan-param list<string> $argv
     */
    private static function guardPhase(
        string $root,
        string $phase,
        string $action,
        ?string $selector,
        array $argv
    ): void {
        $valid = match ($phase) {
            'services'        => $action === 'up',
            'docs-validation' => $action === 'docker' && ($argv[0] ?? null) === 'run',
            'composer' => $action === 'docker'
                && array_slice($argv, 0, 5) === ['compose', 'exec', '-T', 'php', 'composer'],
            'quality' => $action === 'docker'
                && array_slice($argv, 0, 6) === ['compose', 'exec', '-T', 'php', 'php', 'scripts/quality.php'],
            default           => false
        };
        Native::require($valid, 'Invalid runtime build phase');
        Native::require(
            $selector === null || realpath($selector) === $root,
            'Build phases must use the admitted checkout'
        );
    }

    /**
     * Dispatches labeled Docker jobs and project-scoped listings
     *
     * @phpstan-param list<string> $argv
     */
    private static function plainDocker(
        string $root,
        Checkout $checkout,
        array $argv,
        ?string $phase,
        bool $managed = false
    ): int {
        if ($argv[0] === 'ps') {
            return Native::status([
                'docker', 'ps', '--filter', 'label=com.docker.compose.project='.$checkout->project,
                ...array_slice($argv, 1)
            ], $root);
        }
        $command = [
            'docker',
            'run',
            '--label',
            'com.docker.compose.project='.$checkout->project,
            '--label', 'io.fight.checkout='.$checkout->path
        ];
        if ($managed) {
            array_push($command, '--label', 'com.docker.compose.project.working_dir='.$checkout->path);
        }
        if ((Checkout::configuration($root)['mount_git'] ?? true) && is_file($checkout->path.'/.git')) {
            $common = $checkout->gitCommon();
            $command = [...$command, '--mount', 'type=bind,source='.$common.',target='.$common.',readonly'];
        }
        $command = [...$command, ...array_slice($argv, 1)];
        if ($phase === 'docs-validation') {
            return Admission::dockerPhase($root, $phase, $command, containerCompletion: true);
        }

        return Native::status($command, $root);
    }

    /**
     * Builds the selected services and starts them when requested
     *
     * @phpstan-param non-empty-list<string> $command
     * @phpstan-param array<string, string> $environment
     */
    private static function up(
        string $root,
        Checkout $checkout,
        array $command,
        array $environment,
        ?string $phase,
        bool $buildOnly
    ): void {
        $configuration = Checkout::configuration($root);
        foreach ($configuration['directories'] ?? [] as $directory) {
            Native::directory($checkout->outputPath($directory), 0777);
        }
        if (!empty($configuration['startup'])) {
            Native::run($configuration['startup'], $checkout->path, $environment);
        }
        // Keep immutable local image IDs stable when executable layers match.
        $buildEnvironment = [...$environment, 'BUILDX_NO_DEFAULT_ATTESTATIONS' => '1'];
        self::prepareServices($checkout, [...$command, 'build', '--pull'], $buildEnvironment, $phase);
        if (!empty($configuration['setup'])) {
            Native::run($configuration['setup'], $checkout->path, $environment);
        }
        if (!$buildOnly) {
            $up = [...$command, 'up', '--detach', '--no-build', '--wait', '--wait-timeout', '120'];
            self::prepareServices($checkout, $up, $environment, $phase);
            printf('Compose ready: %s; inspect ports with ./bin/runtime docker compose ps'.PHP_EOL, $checkout->project);
        }
    }

    /**
     * Dispatches service preparation with a hold inside an admitted build
     *
     * @phpstan-param non-empty-list<string> $command
     * @phpstan-param array<string, string> $environment
     */
    private static function prepareServices(
        Checkout $checkout,
        array $command,
        array $environment,
        ?string $phase
    ): void {
        if ($phase === 'services') {
            $status = Admission::dockerPhase($checkout->path, $phase, $command, $environment, timeout: 1800);
            Native::require($status === 0, 'Docker service preparation failed (exit '.$status.')');
        } else {
            Native::run($command, $checkout->path, $environment);
        }
    }

    /**
     * Verifies the PHP supervisor before arming a container writer
     *
     * @phpstan-param non-empty-list<string> $exec
     * @phpstan-param array<string, string> $environment
     * @phpstan-param list<string> $argv
     */
    private static function containerPhase(
        Checkout $checkout,
        string $phase,
        array $exec,
        array $environment,
        array $argv
    ): int {
        Native::run(
            [...$exec, '/bin/sh', '-c', 'test -x "$(command -v quality-supervisor)"'],
            $checkout->path,
            $environment,
            capture: true,
            timeout: 30
        );

        return Admission::dockerPhase(
            $checkout->path,
            $phase,
            [...$exec, 'quality-supervisor', '0', '--complete', Admission::PENDING, ...array_slice($argv, 4)],
            $environment,
            containerCompletion: true
        );
    }
}
