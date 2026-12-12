<?php

declare(strict_types=1);

use Fight\Common\Tooling\DocsWorkflow\Validator;

$arguments = array_slice($argv ?? [], 1);
if (count($arguments) !== 1) {
    fwrite(STDERR, 'Usage: validate_docs_workflow.php WORKFLOW_PATH'.PHP_EOL);
    exit(2);
}

try {
    $autoload = '/usr/share/php/Symfony/Component/Yaml/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Symfony YAML is unavailable; run the validator in the docs image');
    }
    require $autoload;
    require __DIR__.'/DocsWorkflow/Validator.php';
    new Validator()->validate($arguments[0]);
} catch (RuntimeException $runtimeException) {
    fwrite(STDERR, 'Documentation workflow validation failed: '.$runtimeException->getMessage().PHP_EOL);
    exit(1);
}
