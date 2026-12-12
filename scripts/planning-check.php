<?php

declare(strict_types=1);

use Fight\Common\Tooling\Planning\PlanningCheck;

require __DIR__.'/Planning/bootstrap.php';

try {
    exit(new PlanningCheck(dirname(__DIR__))->run(($argv[1] ?? '') === '--write'));
} catch (RuntimeException $runtimeException) {
    fwrite(STDERR, 'Planning check failed: '.$runtimeException->getMessage().PHP_EOL);
    exit(1);
}
