<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use stdClass;

/**
 * Class ReleaseWorkspace
 */
final class ReleaseWorkspace
{
    /**
     * Assigns the physical product export its own Compose project before preparation
     */
    public static function setup(string $root): void
    {
        $path = $root.'/etc/local-tooling.json';
        Native::require(
            Native::physical($path) === $path && is_file($path),
            'Expected export-local tooling configuration'
        );
        [$configuration, $roles, $source] = Checkout::imageConfiguration($root);
        Native::require(
            is_string($configuration->project ?? null)
                && preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $configuration->project) === 1,
            'Invalid export tooling configuration project'
        );
        $project = self::project($root);
        $content = self::replaceProject($source, $project);
        $roles = self::verifyImageRoles($root, $configuration, $roles);
        $binding = self::bindingPath($root);
        Native::require(!file_exists($binding), 'Release image roles are already bound');
        $permissions = @fileperms($path);
        Native::require($permissions !== false, 'Cannot read tooling configuration permissions');
        Native::privateFile($binding, self::roleBinding($root, $roles));
        Native::privateFile($path, $content, static function (string $temporary) use ($permissions): void {
            Native::require(
                @chmod($temporary, $permissions & 0777),
                'Cannot preserve tooling configuration permissions'
            );
        });
        printf("%s\t%s\n", $root, $project);
    }

    /**
     * Runs the candidate's native teardown and verifies release-specific resource absence
     */
    public static function cleanup(string $root): void
    {
        $roles = self::boundRoles($root);
        $checkout = self::selection($root);
        Native::run(['./bin/down', '--worktree', $checkout->path], $root);
        $runtime = new Runtime(self::selection($root));
        // Down treats the standalone export as main, so named volumes and tags remain.
        $runtime->guard();

        $tags = self::imageTags($runtime, $root, $roles);
        foreach ($runtime->ids('volumes') as $volume) {
            $runtime->guard();
            Native::run(['docker', 'volume', 'rm', $volume], $root);
        }
        foreach ($tags as $tag) {
            $runtime->guard();
            Native::run(['docker', 'image', 'rm', $tag], $root);
        }
        foreach (['containers', 'networks', 'volumes'] as $kind) {
            Native::require($runtime->ids($kind) === [], 'Release native retirement incomplete; retain source');
        }
        Native::require(
            self::imageTags($runtime, $root, $roles) === [],
            'Release image retirement incomplete; retain source'
        );
    }

    /**
     * Checks the declared inventory against both release image producers
     *
     * @phpstan-param non-empty-list<string> $roles
     *
     * @return non-empty-list<string>
     */
    private static function verifyImageRoles(string $root, stdClass $configuration, array $roles): array
    {
        // bin/docs builds this role outside Compose. An image override does not grant cleanup ownership.
        $expected = [...Checkout::standaloneBuiltImageRoles($root, self::project($root), $configuration), 'docs'];
        sort($expected);
        sort($roles);
        Native::require($roles === $expected, 'Tooling image roles do not match the release image producers');

        return $roles;
    }

    /**
     * Requires the producers admitted during workspace setup
     *
     * @return non-empty-list<string>
     */
    private static function boundRoles(string $root): array
    {
        [$configuration, $roles] = Checkout::imageConfiguration($root);
        $roles = self::verifyImageRoles($root, $configuration, $roles);
        $binding = self::bindingPath($root);
        Native::require(is_file($binding), 'Release image role binding missing; retain source');
        Native::require(
            Native::read($binding) === self::roleBinding($root, $roles),
            'Release image role binding changed; retain source'
        );

        return $roles;
    }

    /**
     * Checks the setup inventory on both sides of a native tag query
     *
     * @phpstan-param non-empty-list<string> $admittedRoles
     *
     * @return list<string>
     */
    private static function imageTags(Runtime $runtime, string $root, array $admittedRoles): array
    {
        Native::require(self::boundRoles($root) === $admittedRoles, 'Release image roles changed during cleanup');
        $tags = $runtime->imageTags($root, $admittedRoles);
        Native::require(self::boundRoles($root) === $admittedRoles, 'Release image roles changed during cleanup');

        return $tags;
    }

    /**
     * Resolves the binding inside the disposable export and out of source and handoff inputs
     */
    private static function bindingPath(string $root): string
    {
        $directory = $root.'/.git';
        $binding = $directory.'/release-image-roles';
        clearstatcache(true);
        Native::require(
            is_dir($directory) && !is_link($binding) && Native::physical($binding) === $binding,
            'Expected export-local release image role binding'
        );

        return $binding;
    }

    /**
     * Derives the binding from the sorted image roles and physical release export
     *
     * @phpstan-param non-empty-list<string> $roles
     */
    private static function roleBinding(string $root, array $roles): string
    {
        return hash('sha256', $root."\0".implode("\0", $roles)).PHP_EOL;
    }

    /**
     * Checks the standalone export and its exact project before native retirement
     */
    private static function selection(string $root): Checkout
    {
        $checkout = Checkout::resolve($root, $root);
        Native::require(
            $checkout->path === $root && !$checkout->isolated() && $checkout->project === self::project($root),
            'Release build project identity changed; retain source'
        );

        return $checkout;
    }

    /**
     * Replaces only the unique top-level project value in validated JSON
     */
    private static function replaceProject(string $source, string $project): string
    {
        // Only strings and structural tokens are needed; re-encoding JSON can round unrelated numbers.
        $count = preg_match_all('~"(?:[^"\\\\]++|\\\\.)*+"|[{}\[\]:]~s', $source, $tokens, PREG_OFFSET_CAPTURE);
        Native::require($count !== false, 'Cannot locate export tooling configuration project');
        $depth = 0;
        $value = null;
        foreach ($tokens[0] as $index => [$token]) {
            if ($token === '{' || $token === '[') {
                ++$depth;
            } elseif ($token === '}' || $token === ']') {
                --$depth;
            } elseif (
                $token === ':' && $depth === 1
                && json_decode($tokens[0][$index - 1][0], flags: JSON_THROW_ON_ERROR) === 'project'
            ) {
                Native::require($value === null, 'Ambiguous export tooling configuration project');
                $value = $tokens[0][$index + 1];
            }
        }
        Native::require($value !== null && str_starts_with($value[0], '"'), 'Cannot locate export project value');

        return substr_replace($source, Native::encode($project), $value[1], strlen($value[0]));
    }

    /**
     * Derives the isolated release project from the physical export path
     */
    private static function project(string $root): string
    {
        return 'fight-common-release-'.substr(hash('sha256', $root), 0, 16);
    }
}
