<?php

declare(strict_types=1);

use Fight\Common\Tooling\LocalTooling\Admission;
use Fight\Common\Tooling\LocalTooling\Build;
use Fight\Common\Tooling\LocalTooling\LegacyDatabaseReceipt;
use Fight\Common\Tooling\LocalTooling\Native;
use Fight\Common\Tooling\LocalTooling\RuntimeCommand;

require __DIR__.'/LocalTooling/Native.php';
require __DIR__.'/LocalTooling/Admission.php';
require __DIR__.'/LocalTooling/Checkout.php';
require __DIR__.'/LocalTooling/LegacyDatabaseIdentity.php';
require __DIR__.'/LocalTooling/LegacyDatabaseReceipt.php';
require __DIR__.'/LocalTooling/LegacyDatabaseRecovery.php';
require __DIR__.'/LocalTooling/LegacyDatabaseWriteFailure.php';
require __DIR__.'/LocalTooling/Runtime.php';
require __DIR__.'/LocalTooling/SourceProtection.php';
require __DIR__.'/LocalTooling/Publication.php';
require __DIR__.'/LocalTooling/WorktreeRemoval.php';
require __DIR__.'/LocalTooling/RuntimeCommand.php';
require __DIR__.'/LocalTooling/Fingerprint.php';
require __DIR__.'/LocalTooling/Build.php';

$argv = $_SERVER['argv'] ?? [];
$action = $argv[1] ?? '';
$arguments = array_slice($argv, 2);
$root = dirname(__DIR__);
try {
    if ($action === 'quality') {
        if ($arguments !== [] && $arguments !== ['--serial']) {
            fwrite(STDERR, 'Usage: ./bin/quality [--serial] (run from the desired checkout)'.PHP_EOL);
            exit(2);
        }
        exit(Admission::run($root, static function ($lock, Closure $checkpoint) use ($root, $arguments): int {
            $status = Native::status([
                './bin/runtime', '--build-phase', 'quality', 'docker', 'compose',
                'exec', '-T', 'php', 'php', 'scripts/quality.php', ...$arguments
            ], $root, detached: true, lock: $lock);
            $checkpoint();

            return $status;
        }));
    }
    if ($action === 'docs-image') {
        Native::require($arguments !== [], 'Invalid docs image preparation command');
        exit(Admission::dockerPhase($root, $action, $arguments));
    }
    if ($action === 'runtime') {
        exit(RuntimeCommand::run($root, $arguments));
    }
    if ($action === 'recover-database') {
        LegacyDatabaseReceipt::recoverOne($root, $arguments);
        exit(0);
    }
    Native::require($action === 'build', 'Expected build, quality, docs-image, runtime or recover-database');
    exit(Build::run($root, $arguments));
} catch (RuntimeException | JsonException | TypeError | ValueError $exception) {
    $prefix = match ($action) {
        'runtime'          => 'Runtime incomplete: ',
        'recover-database' => 'Historical cleanup held: ',
        default            => 'Build incomplete: '
    };
    fwrite(STDERR, $prefix.$exception->getMessage().PHP_EOL);
    exit(1);
}
