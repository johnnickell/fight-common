<?php

declare(strict_types=1);

use Fight\Common\Tooling\LocalTooling\Native;
use Fight\Common\Tooling\LocalTooling\ReleaseHandoff;

require __DIR__.'/LocalTooling/Native.php';
require __DIR__.'/LocalTooling/ReleaseHandoff.php';

try {
    $arguments = array_slice($_SERVER['argv'] ?? [], 1);
    Native::require(count($arguments) === 6, 'Expected handoff paths and checkout guard');
    [$staged, $destination, $bash, $git, $commit, $checkoutGuard] = $arguments;
    $command = [$bash, '-euo', 'pipefail', '-c', $checkoutGuard, 'bin/release', $git, $commit];
    exit(ReleaseHandoff::place($staged, $destination, $command));
} catch (RuntimeException $runtimeException) {
    fwrite(STDERR, 'bin/release: '.$runtimeException->getMessage().PHP_EOL);
    exit(1);
}
