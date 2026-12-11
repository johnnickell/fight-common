<?php

declare(strict_types=1);

use Fight\Common\Tooling\Identity\AssetFiles;
use Fight\Common\Tooling\Identity\Generator;

require __DIR__.'/Identity/AssetFiles.php';
require __DIR__.'/Identity/Geometry.php';
require __DIR__.'/Identity/Raster.php';
require __DIR__.'/Identity/Generator.php';

$identity = dirname(__DIR__).'/docs/assets/identity';
$output = $identity;
$check = false;
$usage = 'Usage: generate_identity_assets.php [--output DIRECTORY] [--check]';
$arguments = array_slice($argv ?? [], 1);
for ($index = 0; $index < count($arguments); $index++) {
    $argument = $arguments[$index];
    if ($argument === '--help' || $argument === '-h') {
        fwrite(STDOUT, $usage.PHP_EOL);
        exit(0);
    }
    if ($argument === '--check') {
        $check = true;
        continue;
    }
    if ($argument === '--output' && isset($arguments[$index + 1]) && !str_starts_with($arguments[$index + 1], '-')) {
        $output = $arguments[++$index];
        continue;
    }
    if (str_starts_with($argument, '--output=')) {
        $output = substr($argument, strlen('--output='));
        continue;
    }
    fwrite(STDERR, $usage.PHP_EOL);
    exit(2);
}
$output = rtrim($output, '/');
if ($output === '') {
    fwrite(STDERR, 'Identity output must name an asset directory, not the filesystem root'.PHP_EOL);
    exit(2);
}

try {
    $generator = new Generator();
    $assets = $generator->render($identity.'/'.AssetFiles::SOURCE);
    if ($check) {
        $drift = $generator->drift($output, $assets);
        foreach ($drift as $name) {
            fwrite(STDERR, "Identity asset drift: $name".PHP_EOL);
        }
        exit($drift === [] ? 0 : 1);
    }
    $generator->write($output, $assets);
} catch (DomainException | RuntimeException | JsonException $error) {
    fwrite(STDERR, 'Identity asset generation failed: '.$error->getMessage().PHP_EOL);
    exit(1);
}
