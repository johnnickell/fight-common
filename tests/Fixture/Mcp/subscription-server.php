<?php

declare(strict_types=1);

use Doctrine\DBAL\DriverManager;
use Fight\Common\Adapter\Mcp\Http\McpResponseEmitter;
use Fight\Test\Common\TestCase\Mcp\LifecycleTables;
use Fight\Test\Common\TestCase\Mcp\SubscriptionFixture;
use GuzzleHttp\Psr7\ServerRequest;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$directory = getenv('MCP_SUBSCRIPTION_DIRECTORY');
$scope = getenv('MCP_SUBSCRIPTION_SCOPE');
$params = json_decode(file_get_contents($directory.'/connection.json'), true, flags: JSON_THROW_ON_ERROR);
$connection = DriverManager::getConnection($params);
$tables = new LifecycleTables(json_decode(file_get_contents($directory.'/tables.json'), true, flags: JSON_THROW_ON_ERROR));
if ($connection->getDatabasePlatform() instanceof Doctrine\DBAL\Platforms\SQLitePlatform) { $connection->executeStatement('PRAGMA busy_timeout = 3000'); }
$fixture = new SubscriptionFixture($connection, $scope, (int) ($_GET['lifetime'] ?? 2), (int) ($_GET['frameBytes'] ?? 16384), prompts: ($_GET['prompts'] ?? '0') === '1', servePrompts: ($_GET['servePrompts'] ?? '0') === '1', noticeTables: $tables->notice, subscriptionTables: $tables->subscription);
$fixture->policy = static function ($filter, $uri, $notice) use ($directory, $scope): bool {
    clearstatcache();
    if ($filter === 'promptsListChanged' && ($notice?->metadata()->toArray()['app/concealed'] ?? false)) { return false; }
    return !file_exists($directory.'/revoke-'.$scope) && ($filter !== 'promptsListChanged' || !file_exists($directory.'/deny-prompt-signals-'.$scope));
};
$fixture->promptPolicy = static function () use ($directory, $scope): bool { clearstatcache(); return !file_exists($directory.'/hide-prompts-'.$scope); };
$fixture->queryPolicy = static function () use ($directory): void {
    clearstatcache();
    if (file_exists($directory.'/pause-source')) {
        file_put_contents($directory.'/source-paused', 'yes');
        $deadline = microtime(true) + 3;
        while (file_exists($directory.'/pause-source')) {
            if (microtime(true) > $deadline) { throw new RuntimeException('Fixture barrier timeout'); }
            usleep(10000); clearstatcache();
        }
    }
    // A paused read observes a source failure introduced before its release.
    if (file_exists($directory.'/source-failure')) { throw new RuntimeException('PRIVATE SOURCE SENTINEL'); }
};
$emitter = new McpResponseEmitter();
$response = $fixture->endpoint->handle(ServerRequest::fromGlobals());
try {
    if (isset($_GET['abrupt'])) {
        // Simulates external process death after a real opening/write without executing PHP finally blocks.
        echo ''; $emitter->prepare($response);
        header('Content-Type: text/event-stream');
        echo $response->getBody()->read(65536); flush();
        posix_kill(getmypid(), SIGKILL);
    }
    $emitter->emit($response);
} catch (RuntimeException $failure) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    http_response_code(500);
} finally {
    file_put_contents($directory.'/closed-'.$scope.'.json', json_encode(['time' => microtime(true), 'diagnostics' => $fixture->diagnostics, 'sapi' => PHP_SAPI, 'buffering' => ini_get('output_buffering'), 'compression' => ini_get('zlib.output_compression'), 'prompt_calls' => $fixture->visiblePrompt->calls, 'hidden_prompt_calls' => $fixture->hiddenPrompt->calls, 'prompt_metadata_calls' => $fixture->visiblePrompt->metadataCalls], JSON_THROW_ON_ERROR));
}
