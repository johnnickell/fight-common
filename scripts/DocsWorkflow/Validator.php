<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\DocsWorkflow;

use RuntimeException;
use stdClass;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Class Validator
 */
final class Validator
{
    private const string DEPLOY_CONDITION = "github.event_name == 'push' && github.ref == 'refs/heads/main'";
    private const string DEPLOY_URL = '${{ steps.deployment.outputs.page_url }}';
    private const string FULL_LANE = "steps.scope.outputs.lane == 'full'";
    private const string PR_GROUP = "format('pages-pr-{0}', github.event.pull_request.number)";

    /**
     * Validates the Pages workflow without executing it
     */
    public function validate(string $path): void
    {
        $source = is_file($path) ? @file_get_contents($path) : false;
        if ($source === false) {
            throw new RuntimeException('Documentation workflow cannot be read: '.$path);
        }

        // Check YAML's printable range before parsing can discard comments and whitespace.
        $forbiddenCharacters = '/[^\x09\x0A\x0D\x20-\x7E\x{85}\x{A0}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';
        if (preg_match($forbiddenCharacters, $source) !== 0) {
            throw new RuntimeException(
                'Documentation workflow YAML is invalid: expected valid UTF-8 without forbidden raw characters'
            );
        }

        $this->validateWorkflow($this->parse($source), $source);

        // Symfony also resolves spellings such as FaLsE as booleans. Require the same contract to
        // pass when noncanonical spellings resolve as strings instead. Keep the original parse
        // authoritative; the second view can only reject, and neither view rewrites the file.
        $disambiguated = preg_replace_callback(
            '/\b(?:false|true)(?=_*\b)/i',
            static function (array $match): string {
                $spelling = $match[0];
                if (in_array($spelling, ['false', 'False', 'FALSE', 'true', 'True', 'TRUE'], true)) {
                    return $spelling;
                }

                // Also extend occurrences inside identifiers so anchors and aliases stay paired
                // without making separate names like FaLsE and FaLsE_ collide.
                return $spelling.'_';
            },
            $source
        );
        if ($disambiguated === null) {
            throw new RuntimeException('Documentation workflow YAML boolean spellings could not be checked');
        }
        if ($disambiguated !== $source) {
            $this->validateWorkflow($this->parse($disambiguated), $source);
        }
    }

    /**
     * Parses the YAML without running workflow steps
     */
    private function parse(string $source): mixed
    {
        try {
            return Yaml::parse($source, Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $parseException) {
            throw new RuntimeException(
                'Documentation workflow YAML is invalid: '.$parseException->getMessage(),
                0,
                $parseException
            );
        }
    }

    /**
     * Validates the parsed workflow contract
     */
    private function validateWorkflow(mixed $parsed, string $source): void
    {
        $workflow = $this->mapping($parsed, 'root');
        if (array_key_exists('permissions', $workflow)) {
            throw new RuntimeException('Documentation workflow must scope permissions to each job');
        }
        // Match Python's word boundaries, whitespace and dotted/dotless I folding, not PCRE's defaults.
        $directPublication = <<<'REGEX'
            /(?<![\p{L}\p{N}_])
            (?:mkdocs[\p{Z}\x09-\x0D\x{85}]+gh-deploy|ghp-[iİı]mport|g[iİı]t[\p{Z}\x09-\x0D\x{85}]+push|gh-pages)
            (?![\p{L}\p{N}_])/iux
            REGEX;
        if (preg_match($directPublication, $source) === 1) {
            throw new RuntimeException('Documentation workflow must not publish a generated branch directly');
        }

        $this->validateEvents($workflow['on'] ?? null);
        $expectedConcurrency = [
            'group'              => "\${{ github.event_name == 'pull_request' && ".self::PR_GROUP." || 'pages' }}",
            'cancel-in-progress' => false
        ];
        if (!$this->matchesMapping($workflow['concurrency'] ?? null, $expectedConcurrency)) {
            throw new RuntimeException(
                'Workflow must use pages for deployments and pages-pr-<number> for PRs, without cancellations'
            );
        }

        $jobs = $this->mapping($workflow['jobs'] ?? null, 'jobs');
        if (count($jobs) !== 2 || !array_key_exists('build', $jobs) || !array_key_exists('deploy', $jobs)) {
            throw new RuntimeException('Documentation workflow must contain only build and deploy jobs');
        }
        $this->validateBuild($this->mapping($jobs['build'], 'build job'), $workflow);
        $this->validateDeploy($this->mapping($jobs['deploy'], 'deploy job'));
    }

    /**
     * Validates the workflow triggers
     */
    private function validateEvents(mixed $value): void
    {
        $events = $this->mapping($value, 'on contract');
        if (count($events) !== 2 || !array_key_exists('pull_request', $events) || !array_key_exists('push', $events)) {
            throw new RuntimeException('Documentation workflow must run for pull requests and pushes to main');
        }

        $push = $this->mapping($events['push'], 'push event');
        if ($push !== ['branches' => ['main']]) {
            throw new RuntimeException('Documentation workflow push event must target only main');
        }
    }

    /**
     * Validates the build steps and the upload prerequisite
     *
     * @phpstan-param array<array-key, mixed> $build
     * @phpstan-param array<array-key, mixed> $workflow
     */
    private function validateBuild(array $build, array $workflow): void
    {
        if (!$this->matchesMapping($build['permissions'] ?? null, ['contents' => 'read'])) {
            throw new RuntimeException('build job permissions must be exactly {contents: read}');
        }
        if (array_key_exists('if', $build)) {
            throw new RuntimeException(
                'build job must use the default success condition for docs validation (omit if)'
            );
        }

        $steps = $this->steps($build['steps'] ?? null, 'build');
        if (count($steps) !== 5) {
            throw new RuntimeException(
                'build job must contain only checkout, lane selection, host PHP setup, docs validation, and upload'
            );
        }
        [$checkout, $selection, $phpSetup, $validation, $upload] = $steps;
        if (
            ($checkout['uses'] ?? null) !== 'actions/checkout@v4'
            || !$this->matchesMapping($checkout['with'] ?? null, ['fetch-depth' => 0])
            || array_key_exists('if', $checkout)
            || $this->allowsFailure($checkout)
        ) {
            throw new RuntimeException('build job must check out full history before verification selection');
        }
        $expectedSelection = ['id' => 'scope', 'uses' => './.github/actions/verification-lane'];
        if (!$this->matchesMapping((object) $selection, $expectedSelection)) {
            throw new RuntimeException('build job must run the Common verification lane action without overrides');
        }
        $expectedPhpSetup = [
            'php-version' => '8.5',
            'extensions'  => 'pcntl, posix',
            'coverage'    => 'none',
            'tools'       => 'none'
        ];
        if (
            ($phpSetup['uses'] ?? null) !== 'shivammathur/setup-php@v2'
            || !$this->matchesMapping($phpSetup['with'] ?? null, $expectedPhpSetup)
            || ($phpSetup['if'] ?? null) !== self::FULL_LANE
            || $this->allowsFailure($phpSetup)
        ) {
            throw new RuntimeException(
                'build job must prepare host PHP 8.5 with pcntl and posix before docs validation'
            );
        }
        $this->validatePrerequisite($validation, $build, $workflow);
        if (($upload['uses'] ?? null) !== 'actions/upload-pages-artifact@v5') {
            throw new RuntimeException('build job must upload with actions/upload-pages-artifact@v5');
        }
        if (($upload['if'] ?? null) !== self::FULL_LANE) {
            throw new RuntimeException('artifact upload step must run only on success in the full verification lane');
        }
        if (!$this->matchesMapping($upload['with'] ?? null, ['path' => 'site'])) {
            throw new RuntimeException('upload-pages-artifact must upload exactly site/');
        }
    }

    /**
     * Requires docs validation to run and block upload on failure
     *
     * @phpstan-param array<array-key, mixed> $validation
     * @phpstan-param array<array-key, mixed> $build
     * @phpstan-param array<array-key, mixed> $workflow
     */
    private function validatePrerequisite(array $validation, array $build, array $workflow): void
    {
        $expectedCommand = "./bin/host-php --local-tooling scripts/check-tooling-php.php\n./bin/docs validate";
        if (($validation['run'] ?? null) !== $expectedCommand) {
            throw new RuntimeException('build job must check host PHP before running ./bin/docs validate');
        }
        if (($validation['if'] ?? null) !== self::FULL_LANE) {
            throw new RuntimeException('docs validation step must run only on success in the full verification lane');
        }
        if ($this->allowsFailure($validation)) {
            throw new RuntimeException(
                'docs validation step must block upload on failure (omit continue-on-error or set it to false)'
            );
        }
        if (array_key_exists('shell', $validation)) {
            throw new RuntimeException('docs validation step must use the default shell (omit shell)');
        }
        foreach (['build job' => $build, 'workflow' => $workflow] as $scope => $owner) {
            if (!array_key_exists('defaults', $owner)) {
                continue;
            }
            $description = $scope.' defaults for the docs validation step';
            $defaults = $this->mapping($owner['defaults'], $description);
            if (
                array_key_exists('run', $defaults)
                && array_key_exists('shell', $this->mapping($defaults['run'], $description.' (run)'))
            ) {
                throw new RuntimeException(
                    'docs validation step must use the default shell (omit '.$scope.' defaults.run.shell)'
                );
            }
        }
    }

    /**
     * Validates the deployment restrictions and Pages action
     *
     * @phpstan-param array<array-key, mixed> $deploy
     */
    private function validateDeploy(array $deploy): void
    {
        if (($deploy['needs'] ?? null) !== 'build') {
            throw new RuntimeException('deploy job must need the build job');
        }
        if (($deploy['if'] ?? null) !== self::DEPLOY_CONDITION) {
            throw new RuntimeException('deploy job must run only for pushes to refs/heads/main');
        }
        if (!$this->matchesMapping($deploy['permissions'] ?? null, ['pages' => 'write', 'id-token' => 'write'])) {
            throw new RuntimeException('deploy job permissions must be exactly {pages: write, id-token: write}');
        }

        $environment = $this->mapping($deploy['environment'] ?? null, 'deploy environment');
        if (($environment['name'] ?? null) !== 'github-pages') {
            throw new RuntimeException('deploy job must target the github-pages environment');
        }
        if (($environment['url'] ?? null) !== self::DEPLOY_URL) {
            throw new RuntimeException('deploy job must expose the github-pages page_url');
        }

        $steps = $this->steps($deploy['steps'] ?? null, 'deploy');
        if (count($steps) !== 1) {
            throw new RuntimeException('deploy job must contain only the Pages deployment action');
        }
        $deployment = $steps[0];
        if (
            ($deployment['id'] ?? null) !== 'deployment'
            || ($deployment['uses'] ?? null) !== 'actions/deploy-pages@v5'
        ) {
            throw new RuntimeException('deploy job must deploy with actions/deploy-pages@v5');
        }
    }

    /**
     * Checks whether a step overrides the default failure handling
     *
     * @phpstan-param array<array-key, mixed> $step
     */
    private function allowsFailure(array $step): bool
    {
        return array_key_exists('continue-on-error', $step) && $step['continue-on-error'] !== false;
    }

    /**
     * Matches an exact mapping regardless of key order without coercing values
     *
     * @phpstan-param array<string, bool|int|string> $expected
     */
    private function matchesMapping(mixed $value, array $expected): bool
    {
        if (!$value instanceof stdClass) {
            return false;
        }
        $actual = get_object_vars($value);
        ksort($actual);
        ksort($expected);

        return $actual === $expected;
    }

    /**
     * Returns a parsed workflow mapping
     *
     * @phpstan-return array<array-key, mixed>
     */
    private function mapping(mixed $value, string $description): array
    {
        if (!$value instanceof stdClass) {
            throw new RuntimeException('Documentation workflow '.$description.' must be a mapping');
        }

        return get_object_vars($value);
    }

    /**
     * Returns the ordered mappings that define job steps
     *
     * @phpstan-return list<array<array-key, mixed>>
     */
    private function steps(mixed $value, string $job): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new RuntimeException($job.' job must define workflow steps');
        }
        $steps = [];
        foreach ($value as $step) {
            if (!$step instanceof stdClass) {
                throw new RuntimeException($job.' job must define workflow steps');
            }
            $steps[] = get_object_vars($step);
        }

        return $steps;
    }
}
