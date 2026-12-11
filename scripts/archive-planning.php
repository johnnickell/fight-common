<?php

declare(strict_types=1);

use Fight\Common\Tooling\Planning\ArchivePlanning;

require __DIR__.'/Planning/bootstrap.php';
require __DIR__.'/Planning/ArchiveLinks.php';
require __DIR__.'/Planning/ArchivePlanning.php';

try {
    if (!isset($argv[3])) {
        throw new InvalidArgumentException('use bin/archive-planning to select records');
    }
    [, $writing, $kind] = $argv;
    exit(new ArchivePlanning(dirname(__DIR__))->run($writing === 'yes', $kind, array_slice($argv, 3)));
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, 'Archive refused: '.$exception->getMessage().PHP_EOL);
    exit(2);
} catch (RuntimeException $exception) {
    fwrite(STDERR, 'Archive failed: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
