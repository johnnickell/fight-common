<?php

declare(strict_types=1);

use Fight\Common\Tooling\LocalTooling\ReleaseWorkspace;

require __DIR__.'/LocalTooling/Native.php';
require __DIR__.'/LocalTooling/Checkout.php';
require __DIR__.'/LocalTooling/Runtime.php';
require __DIR__.'/LocalTooling/ReleaseWorkspace.php';

$root = dirname(__DIR__);
try {
    $arguments = array_slice($_SERVER['argv'] ?? [], 1);
    if ($arguments === ['setup']) {
        ReleaseWorkspace::setup($root);
    } elseif ($arguments === ['cleanup']) {
        ReleaseWorkspace::cleanup($root);
    } else {
        throw new RuntimeException('Expected release workspace setup or cleanup');
    }
} catch (RuntimeException | JsonException | TypeError | ValueError $exception) {
    fwrite(STDERR, 'bin/release: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
