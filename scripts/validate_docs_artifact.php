<?php

declare(strict_types=1);

use Fight\Common\Tooling\DocsArtifact\Artifact;
use Fight\Common\Tooling\DocsArtifact\Validator;

require __DIR__.'/DocsArtifact/Artifact.php';
require __DIR__.'/DocsArtifact/Contract.php';
require __DIR__.'/DocsArtifact/Document.php';
require __DIR__.'/DocsArtifact/Fonts.php';
require __DIR__.'/DocsArtifact/Stylesheet.php';
require __DIR__.'/DocsArtifact/Articles.php';
require __DIR__.'/DocsArtifact/Validator.php';

$arguments = array_slice($argv ?? [], 1);
if (count($arguments) !== 1) {
    fwrite(STDERR, 'Usage: validate_docs_artifact.php SITE_DIRECTORY'.PHP_EOL);
    exit(2);
}

try {
    new Validator(new Artifact($arguments[0]))->validate();
} catch (RuntimeException $runtimeException) {
    fwrite(STDERR, 'Documentation artifact validation failed: '.$runtimeException->getMessage().PHP_EOL);
    exit(1);
}
