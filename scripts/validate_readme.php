<?php

declare(strict_types=1);

use Fight\Common\Tooling\Readme\Preview;
use Fight\Common\Tooling\Readme\Validator;

require __DIR__.'/Readme/Markdown.php';
require __DIR__.'/Readme/Preview.php';
require __DIR__.'/Readme/Validator.php';

$usage = 'Usage: validate_readme.php ROOT [--output PATH] [--theme auto|light|dark]'.PHP_EOL;
$arguments = array_slice($argv ?? [], 1);
$directory = null;
$options = ['--output' => null, '--theme' => 'auto'];
while ($arguments !== []) {
    $argument = array_shift($arguments);
    if (in_array($argument, ['-h', '--help'], true)) {
        fwrite(STDOUT, $usage);
        exit(0);
    }
    [$option, $value] = array_pad(explode('=', $argument, 2), 2, null);
    if (array_key_exists($option, $options)) {
        $value ??= array_shift($arguments);
        if ($value === null || $value === '' || str_starts_with($value, '--')) {
            fwrite(STDERR, $usage);
            exit(2);
        }
        $options[$option] = $value;
    } elseif ($directory === null && !str_starts_with($argument, '-')) {
        $directory = $argument;
    } else {
        fwrite(STDERR, $usage);
        exit(2);
    }
}
if ($directory === null || !in_array($options['--theme'], ['auto', 'light', 'dark'], true)) {
    fwrite(STDERR, $usage);
    exit(2);
}

try {
    $html = new Validator()->validate($directory);
    if ($options['--output'] !== null) {
        Preview::write($options['--output'], $html, $options['--theme']);
    }
} catch (JsonException | RuntimeException | ValueError $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}

fwrite(STDOUT, 'README validation and GitHub-safe render passed'.PHP_EOL);
