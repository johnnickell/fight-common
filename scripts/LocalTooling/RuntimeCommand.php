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
            echo 'Actions: up, down, docker, inspect, image-name, check-consumers, finish'.PHP_EOL;

            return 0;
        }
        if ($phase !== null) {
            self::guardPhase($root, $phase, $action, $selector, $argv);
            $selector = $root;
        }
        if ($action === 'check-consumers' || $action === 'finish') {
            return self::removal($root, $action, $selector, $buildOnly, $argv);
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
        if ($action === 'docker' && $argv[0] !== 'compose') {
            $runtime->guard();

            return self::plainDocker($root, $checkout, $argv, $phase);
        }
        if ($action === 'inspect') {
            $runtime->guard();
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
        [$command, $environment] = $checkout->compose($root);
        $runtime->guard();
        if ($action === 'up') {
            Native::require($argv === [], 'Unexpected up arguments');
            self::up($root, $checkout, $command, $environment, $phase, $buildOnly);

            return 0;
        }
        if ($phase === 'composer' || $phase === 'quality') {
            return self::containerPhase($checkout, $phase, $command, $environment, $argv);
        }

        return Native::status([...$command, ...array_slice($argv, 1)], $checkout->path, $environment);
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
                        ['up', 'down', 'inspect', 'docker', 'image-name', 'check-consumers', 'finish'],
                        true
                    ),
                    'Expected runtime action: up, down, inspect, docker, image-name, check-consumers or finish'
                );
                if ($action === 'check-consumers' || $action === 'finish') {
                    $argv = array_slice($arguments, $index + 1);
                    break;
                }
            } else {
                $argv[] = $argument;
            }
        }
        Native::require($action !== '', 'Expected a runtime action; see ./bin/runtime --help');

        return [$action, $selector, $buildOnly, $argv];
    }

    /**
     * Dispatches guarded checkout actions without forwarding their options to Docker
     *
     * @phpstan-param list<string> $arguments
     */
    private static function removal(
        string $root,
        string $action,
        ?string $selector,
        bool $buildOnly,
        array $arguments
    ): int {
        $options = ['--worktree' => $selector, '--outcome' => null, '--published-oid' => null, '--pr' => null];
        $unexpected = false;
        for ($index = 0; $index < count($arguments); $index++) {
            $argument = $arguments[$index];
            if ($argument === '--') {
                $unexpected = true;
                break;
            }
            if ($argument === '--help' || $argument === '-h') {
                echo 'Usage: ./bin/runtime check-consumers --worktree PATH'.PHP_EOL;
                $finish = './bin/runtime finish --worktree PATH --outcome PATH --published-oid FULL_OID --pr URL';
                echo '       '.$finish.PHP_EOL;

                return 0;
            }
            if ($argument === '--build-only') {
                $buildOnly = true;
                continue;
            }
            [$name, $value] = array_pad(explode('=', $argument, 2), 2, null);
            if (!array_key_exists($name, $options)) {
                $unexpected = true;
                continue;
            }
            if ($value === null) {
                $value = $arguments[++$index] ?? null;
                if ($value === null || ($value !== '-' && str_starts_with($value, '-'))) {
                    fwrite(STDERR, 'Expected a value for '.$name.PHP_EOL);

                    return 2;
                }
            }
            $options[$name] = $value;
        }
        $path = $options['--worktree'];
        $outcome = $options['--outcome'];
        $oid = $options['--published-oid'];
        $pr = $options['--pr'];
        if ($action === 'check-consumers') {
            Native::require(
                !$unexpected && !$buildOnly && $path !== null && $path !== ''
                && ($outcome ?? '') === '' && ($oid ?? '') === '' && ($pr ?? '') === '',
                'check-consumers requires only --worktree PATH'
            );
            $checkout = Checkout::resolve($root, $path);
            Native::require(
                $checkout->path === $path,
                'Expected the absolute path of a live registered linked worktree'
            );
            $checkout->verifyLinked();
            new SourceProtection($checkout)->checkConsumers();
            echo Native::encode(['checkout' => $path, 'consumers_absent' => true]).PHP_EOL;

            return 0;
        }
        Native::require(
            !$unexpected && $path !== null && $path !== '' && $outcome !== null && $outcome !== ''
            && $oid !== null && $oid !== '' && $pr !== null && $pr !== '',
            'finish requires --worktree, --outcome, --published-oid and --pr'
        );
        WorktreeRemoval::finish($root, $path, $oid, $outcome, $pr);

        return 0;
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
    private static function plainDocker(string $root, Checkout $checkout, array $argv, ?string $phase): int
    {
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
     * @phpstan-param non-empty-list<string> $command
     * @phpstan-param array<string, string> $environment
     * @phpstan-param list<string> $argv
     */
    private static function containerPhase(
        Checkout $checkout,
        string $phase,
        array $command,
        array $environment,
        array $argv
    ): int {
        $ps = [...$command, 'ps', '--status', 'running', '--quiet', 'php'];
        $running = Native::run($ps, $checkout->path, $environment, capture: true);
        Native::require($running !== '', 'service "php" is not running; use ./bin/build to prepare this checkout');
        $exec = [...$command, ...array_slice($argv, 1, 3)];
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
