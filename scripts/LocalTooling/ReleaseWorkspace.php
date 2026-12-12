<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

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
        [$configuration, $roles] = Checkout::imageConfiguration($root);
        Native::require(
            is_string($configuration->project ?? null)
                && preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $configuration->project) === 1,
            'Invalid export tooling configuration project'
        );
        self::verifyImageRoles($root, (array) $configuration, $roles);
        $permissions = @fileperms($path);
        Native::require($permissions !== false, 'Cannot read tooling configuration permissions');
        $configuration->project = self::project($root);
        $content = json_encode(
            $configuration,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION
        );
        Native::privateFile($path, $content.PHP_EOL, static function (string $temporary) use ($permissions): void {
            Native::require(
                @chmod($temporary, $permissions & 0777),
                'Cannot preserve tooling configuration permissions'
            );
        });
        printf("%s\t%s\n", $root, $configuration->project);
    }

    /**
     * Runs the candidate's native teardown and verifies release-specific resource absence
     */
    public static function cleanup(string $root): void
    {
        [$configuration, $roles] = Checkout::imageConfiguration($root);
        $roles = self::verifyImageRoles($root, (array) $configuration, $roles);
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
     * @phpstan-param array<mixed> $configuration
     * @phpstan-param non-empty-list<string> $roles
     *
     * @return non-empty-list<string>
     */
    private static function verifyImageRoles(string $root, array $configuration, array $roles): array
    {
        // bin/docs builds this role outside Compose. An image override does not grant cleanup ownership.
        $expected = [...Checkout::standaloneBuiltImageRoles($root, self::project($root), $configuration), 'docs'];
        sort($expected);
        sort($roles);
        Native::require($roles === $expected, 'Tooling image roles do not match the release image producers');

        return $roles;
    }

    /**
     * Requires the same verified inventory before selecting or checking tags
     *
     * @phpstan-param non-empty-list<string> $admittedRoles
     *
     * @return list<string>
     */
    private static function imageTags(Runtime $runtime, string $root, array $admittedRoles): array
    {
        [$configuration, $roles] = Checkout::imageConfiguration($root);
        $roles = self::verifyImageRoles($root, (array) $configuration, $roles);
        Native::require($roles === $admittedRoles, 'Release image roles changed during cleanup; retain source');

        return $runtime->imageTags($root, $admittedRoles);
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
     * Derives the isolated release project from the physical export path
     */
    private static function project(string $root): string
    {
        return 'fight-common-release-'.substr(hash('sha256', $root), 0, 16);
    }
}
