<?php

declare(strict_types=1);

use Fight\Common\Tooling\Planning\PlanningCheck;
use Fight\Tooling\VerificationSelection;

require getenv('FIGHT_PHP_TOOLING').'/bootstrap.php';
require __DIR__.'/Planning/bootstrap.php';

$arguments = array_slice($_SERVER['argv'] ?? [], 1);
if (
    count($arguments) === 2 && preg_match('/\A[0-9a-f]{40}\z/', $arguments[0]) === 1
    && preg_match('/\A[0-9a-f]{40}\z/', $arguments[1]) === 1
) {
    [$base, $head] = $arguments;
    if (VerificationSelection::commit('HEAD') !== $head) {
        fwrite(STDERR, 'Checkout does not match the requested verification subject.'.PHP_EOL);
        exit(1);
    }
} elseif ($arguments === []) {
    $base = 'refs/remotes/origin/develop';
    $head = null;
} else {
    fwrite(STDERR, 'Usage: ./bin/verification-lane [BASE_OID HEAD_OID]'.PHP_EOL);
    exit(2);
}

$planning = static fn (string $path): bool => in_array($path, ['planning/ROADMAP.md', 'planning/tasks/BOARD.md'], true)
    || preg_match('~\Aplanning/(?:epics|tickets|tasks)/(?:archive/)?README\.md\z~', $path) === 1
    || preg_match('~\Aplanning/(?:
        epics/(?:archive/)?[0-9]{5}-EPIC|tickets/(?:archive/)?[0-9]{5}-TICKET|tasks/(?:archive/)?[0-9]{5}-TASK
        )\.md\z~x', $path) === 1;
$report = VerificationSelection::report(
    $base,
    $head,
    ['planning', 'full'],
    static fn (string $path): array => [$planning($path) ? 'planning' : 'full'],
    $planning,
    $head === null ? static function (): array {
        $ignored = VerificationSelection::records(VerificationSelection::git([
            'ls-files', '-z', '--others', '--ignored', '--exclude-standard', '--', 'planning'
        ]));
        if ($ignored === null || $ignored !== []) {
            throw new RuntimeException('Cannot verify all local planning inputs; keeping the full gate.');
        }

        return [];
    } : null
);
if (!$report['planning_only'] || ($head !== null && $report['comparison_base'] !== $base)) {
    fwrite(STDERR, ($report['fallback'] ?? 'Changes are not limited to verified planning records and views.').PHP_EOL);
    echo "full\n";
    exit(0);
}

if (
    !is_string($report['comparison_base']) || !is_string($report['candidate'])
    || !VerificationSelection::whitespace($report['comparison_base'], $report['candidate'], $head === null)
) {
    fwrite(STDERR, 'Planning whitespace check failed.'.PHP_EOL);
    exit(1);
}
ob_start();
try {
    $status = new PlanningCheck(dirname(__DIR__))->run(false);
} catch (RuntimeException $error) {
    fwrite(STDERR, 'Planning check failed: '.$error->getMessage().PHP_EOL);
    $status = 1;
} finally {
    fwrite(STDERR, (string) ob_get_clean());
}
if ($status === 0) {
    echo "planning\n";
}
exit($status);
