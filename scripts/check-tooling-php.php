<?php

declare(strict_types=1);

fwrite(STDOUT, PHP_BINARY.' PHP '.PHP_VERSION.' ('.PHP_SAPI.')'.PHP_EOL);
if (
    PHP_SAPI !== 'cli'
    || !str_starts_with(PHP_VERSION, '8.5.')
    || version_compare(PHP_VERSION, '8.5.14') < 0
) {
    fwrite(STDERR, 'Tooling requires PHP CLI 8.5.14 or a later 8.5 patch.'.PHP_EOL);
    exit(1);
}
