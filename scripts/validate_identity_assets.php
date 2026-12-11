<?php

declare(strict_types=1);

use Fight\Common\Tooling\Identity\Validator;

require __DIR__.'/Identity/AssetFiles.php';
require __DIR__.'/Identity/Geometry.php';
require __DIR__.'/Identity/ImageDimensions.php';
require __DIR__.'/Identity/SvgDimensions.php';
require __DIR__.'/Identity/Validator.php';

$arguments = array_slice($argv ?? [], 1);
if (count($arguments) > 1) {
    fwrite(STDERR, 'Usage: validate_identity_assets.php [DIRECTORY]'.PHP_EOL);
    exit(2);
}

$directory = $arguments[0] ?? dirname(__DIR__).'/docs/assets/identity';
$trimmed = rtrim($directory, '/');
try {
    new Validator()->validate($trimmed === '' ? $directory : $trimmed);
} catch (RuntimeException $runtimeException) {
    fwrite(STDERR, 'Identity asset validation failed: '.$runtimeException->getMessage().PHP_EOL);
    exit(1);
}
