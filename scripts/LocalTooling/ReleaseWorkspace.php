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
        $configuration = json_decode(Native::read($path), flags: JSON_THROW_ON_ERROR);
        Native::require(
            $configuration instanceof stdClass && is_string($configuration->project ?? null)
                && preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $configuration->project) === 1,
            'Invalid export tooling configuration project'
        );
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
        $checkout = self::selection($root);
        Native::run(['./bin/down', '--worktree', $checkout->path], $root);
        $runtime = new Runtime(self::selection($root));
        // Down treats the standalone export as main, so named volumes and tags remain.
        $runtime->guard();
        foreach ($runtime->ids('volumes') as $volume) {
            $runtime->guard();
            Native::run(['docker', 'volume', 'rm', $volume], $root);
        }
        foreach ($runtime->imageTags($root) as $tag) {
            $runtime->guard();
            Native::run(['docker', 'image', 'rm', $tag], $root);
        }
        foreach (['containers', 'networks', 'volumes'] as $kind) {
            Native::require($runtime->ids($kind) === [], 'Release native retirement incomplete; retain source');
        }
        Native::require($runtime->imageTags($root) === [], 'Release image retirement incomplete; retain source');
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
