<?php

declare(strict_types=1);

// Start the writer outside the invoking terminal's signal group. Only an exec
// that demonstrably never happened may clear a dispatch marker here.
$argv = $_SERVER['argv'] ?? [];
$mode = $argv[1] ?? '';
$command = $argv[2] ?? '';
$arguments = array_slice($argv, 3);
if (posix_setsid() !== -1) {
    if (str_contains($command, '/')) {
        @pcntl_exec($command, $arguments);
    } else {
        foreach (explode(PATH_SEPARATOR, getenv('PATH') ?: '/usr/bin:/bin') as $directory) {
            $candidate = ($directory === '' ? '.' : $directory).'/'.$command;
            if (is_file($candidate) && is_executable($candidate)) {
                @pcntl_exec($candidate, $arguments);
                break;
            }
        }
    }
}
if ($mode === 'pending') {
    unlink('var/build.pending');
}
fwrite(STDERR, 'Could not start detached command: '.$command.PHP_EOL);
exit(127);
