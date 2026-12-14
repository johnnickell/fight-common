<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

/**
 * Class Publication
 */
final readonly class Publication
{
    /**
     * Constructs Publication
     */
    public function __construct(private string $outcome, private string $pr)
    {
    }

    /**
     * Requires a canonical outcome path outside trees that teardown or retirement can modify
     */
    public function checkOutcomeLocation(Checkout $checkout, bool $required = false): void
    {
        clearstatcache(true);
        $outcome = realpath($this->outcome);
        Native::require(
            !$required || ($outcome !== false && is_file($outcome)),
            'Record final outcomes outside disposable trees first'
        );
        if ($outcome === false) {
            Native::require(
                $this->pathIdentity($this->outcome, allowMissing: true) === null,
                'Cannot resolve outcome path'
            );

            return;
        }
        // The resolved file may survive while a symlink used by the caller is removed.
        Native::require(
            $outcome === $this->outcome,
            'Record final outcomes outside disposable trees using a canonical absolute path'
        );
        $trees = [];
        foreach ([$checkout->path, $checkout->state(), $checkout->legacyCache()] as $tree) {
            Native::require(!Native::contains($tree, $outcome), 'Record final outcomes outside disposable trees first');
            $trees[] = $this->pathIdentity($tree, allowMissing: true);
        }
        // realpath can preserve case aliases; compare each ancestor with the actual disposable directories.
        $path = $outcome;
        while (true) {
            Native::require(
                !in_array($this->pathIdentity($path), $trees, true),
                'Record final outcomes outside disposable trees first'
            );
            $parent = dirname($path);
            if ($parent === $path) {
                break;
            }
            $path = $parent;
        }
    }

    /**
     * Verifies surviving evidence and the exact live publication for the owned ref
     */
    public function verify(Checkout $checkout, string $oid, ?string $ref): void
    {
        $this->checkOutcomeLocation($checkout, required: true);
        Native::require($ref !== null, 'Exact owned full remote ref required');
        $safe = $checkout->safe;
        $origin = Native::run(['git', 'remote', 'get-url', 'origin'], $safe, capture: true);
        Native::require(
            preg_match(
                '~\A(?:git@github\.com:|https://github\.com/)([^/\s]+/[^/\s]+?)(?:\.git)?\z~',
                $origin,
                $repository
            ) === 1,
            'Supported exact GitHub origin required for publication proof'
        );
        $ownedPr = '~\Ahttps://github\.com/'.preg_quote($repository[1], '~').'/pull/[1-9][0-9]*\z~';
        Native::require(preg_match($ownedPr, $this->pr) === 1, 'Exact origin-owned PR required');
        $fields = 'url,state,isDraft,headRefName,headRefOid,baseRefName,mergedAt,mergeCommit';
        $reply = Native::run(['gh', 'pr', 'view', $this->pr, '--json', $fields], $safe, capture: true, timeout: 15);
        $proof = Native::decode($reply);
        Native::require(
            ($proof['url'] ?? null) === $this->pr && ($proof['headRefOid'] ?? null) === $oid
            && ($proof['headRefName'] ?? null) === substr($ref, strlen('refs/heads/'))
            && ($proof['baseRefName'] ?? null) === 'develop',
            'Live PR repository/base/head identity mismatch'
        );
        if (($proof['state'] ?? null) === 'OPEN') {
            Native::require(
                ($proof['isDraft'] ?? null) === false,
                'Draft evidence publication is not delivery completion'
            );
            $remote = Native::run(
                ['git', 'ls-remote', '--exit-code', 'origin', $ref],
                $safe,
                capture: true,
                timeout: 15
            );
            Native::require($remote === $oid."\t".$ref, 'Published source unavailable or changed');

            return;
        }
        $mergedAt = $proof['mergedAt'] ?? null;
        $mergeOid = $proof['mergeCommit']['oid'] ?? null;
        Native::require(
            ($proof['state'] ?? null) === 'MERGED' && is_string($mergedAt) && $mergedAt !== ''
                && is_string($mergeOid) && Checkout::isFullOid($mergeOid),
            'PR not delivered; preserve local source'
        );
        Native::run(['git', 'merge-base', '--is-ancestor', $mergeOid, 'refs/remotes/origin/develop'], $safe);
    }

    /**
     * Returns the filesystem identity, allowing only confirmed absence when requested
     */
    private function pathIdentity(string $path, bool $allowMissing = false): ?string
    {
        $info = @stat($path);
        if (
            $info === false && $allowMissing && !posix_access($path, POSIX_F_OK)
            && posix_get_last_error() === PCNTL_ENOENT
        ) {
            return null;
        }
        Native::require($info !== false && $info['ino'] !== 0, 'Cannot verify outcome boundary identity: '.$path);

        return $info['dev'].':'.$info['ino'];
    }
}
