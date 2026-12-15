<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Class SourceProtection
 */
final readonly class SourceProtection
{
    /**
     * Constructs SourceProtection
     */
    public function __construct(private Checkout $checkout)
    {
    }

    /**
     * Verifies all Docker and host consumers, including stopped containers
     */
    public function checkConsumers(): void
    {
        $paths = array_filter(
            [$this->checkout->path, $this->checkout->state(), $this->checkout->legacyCache()],
            is_dir(...)
        );
        if ($paths === []) {
            return;
        }
        $protectedPaths = [];
        foreach ($paths as $path) {
            $protectedPaths[$path] = $this->pathIdentities($path);
        }
        foreach (new Runtime($this->checkout)->containers() as $container) {
            Native::require(is_array($container['Mounts'] ?? null), 'Incomplete container mount inventory');
            foreach ($container['Mounts'] as $mount) {
                Native::require(is_string($mount['Type'] ?? null), 'Incomplete container mount inventory');
                if ($mount['Type'] !== 'bind') {
                    continue;
                }
                Native::require(
                    is_string($mount['Source'] ?? null) && str_starts_with($mount['Source'], '/'),
                    'Incomplete container bind inventory'
                );
                [$source, $missing] = $this->resolveBind($mount['Source']);
                $bind = $this->pathIdentities($source);
                foreach ($protectedPaths as $path => $protected) {
                    Native::require(
                        !Native::contains($path, $source) && !in_array($protected[0], $bind, true),
                        'Checkout or runtime bind dependency remains: '.$path
                    );
                    $exactParent = Native::contains($source, $path);
                    $depth = array_search($bind[0], $protected, true);
                    if ($exactParent || $depth !== false) {
                        // Case or filesystem aliases need not have the same relative path in the guest.
                        $relative = substr($path, strlen(rtrim($source, '/')) + 1);
                        Native::require(
                            $exactParent && $depth === substr_count($relative, '/') + 1,
                            'Cannot project aliased or changed parent bind onto checkout or runtime: '.$path
                        );
                        if (!$missing) {
                            $this->checkParentMount($container, $mount, $relative, $path);
                        }
                    }
                }
            }
        }
        foreach ($paths as $path) {
            $this->checkHostConsumers($path);
        }
    }

    /**
     * Verifies the consumers and filesystem protections before native removal
     */
    public function check(): void
    {
        $this->checkConsumers();
        $this->checkTree($this->checkout->path);
    }

    /**
     * Verifies filesystem protections on one exact owned tree
     */
    public function checkTree(string $path): void
    {
        $parent = @stat(dirname($path));
        Native::require($parent !== false, 'Source filesystem visibility unavailable');
        if (PHP_OS_FAMILY === 'Linux') {
            $this->checkMounts($path);
        } else {
            Native::require(PHP_OS_FAMILY === 'Darwin', 'Source filesystem protections unavailable on this host');
        }
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        $batch = [];
        $this->checkEntry($path, $parent['dev'], $batch);
        foreach ($entries as $entry) {
            $this->checkEntry($entry->getPathname(), $parent['dev'], $batch);
        }
        if ($batch !== []) {
            $this->checkMacProtections($batch);
        }
    }

    /**
     * Returns the bind source or its nearest existing ancestor after proving absence
     *
     * @phpstan-return array{string, bool}
     */
    private function resolveBind(string $path): array
    {
        clearstatcache(true);
        $resolved = @realpath($path);
        if ($resolved !== false) {
            return [$resolved, false];
        }
        $hold = 'Container bind held; cannot prove an absent path component: '.$path;
        Native::require(preg_match('~(?:/\.{1,2}(?:/|$)|//|/$)~', $path) === 0, $hold);
        do {
            $name = basename($path);
            // ENOENT alone also describes a dangling link or a failed lookup above the leaf.
            Native::require(
                @lstat($path) === false && !posix_access($path, POSIX_F_OK)
                && posix_get_last_error() === PCNTL_ENOENT,
                $hold
            );
            $path = dirname($path);
            $resolved = @realpath($path);
        } while ($resolved === false);
        $entries = @scandir($resolved, SCANDIR_SORT_NONE);
        $missing = rtrim($resolved, '/').'/'.$name;
        clearstatcache(true);
        Native::require(
            $entries !== false && !in_array($name, $entries, true) && @lstat($missing) === false
            && !posix_access($missing, POSIX_F_OK) && posix_get_last_error() === PCNTL_ENOENT
            && @realpath($path) === $resolved,
            $hold
        );

        return [$resolved, true];
    }

    /**
     * Returns device and inode identities from the path to the filesystem root
     *
     * @phpstan-return non-empty-list<string>
     */
    private function pathIdentities(string $path): array
    {
        $identities = [];
        do {
            clearstatcache(true, $path);
            $info = @stat($path);
            Native::require(
                $info !== false && $info['ino'] !== 0,
                'Filesystem identity unavailable for bind overlap check'
            );
            $identities[] = $info['dev'].':'.$info['ino'];
            $parent = dirname($path);
            if ($parent === $path) {
                return $identities;
            }
            $path = $parent;
        } while (true);
    }

    /**
     * Verifies host consumers of one exact tree
     */
    private function checkHostConsumers(string $path): void
    {
        [$status, $output, $errors] = Native::observe(
            ['lsof', '-nP', '-F0puaftn', '+D', $path],
            $this->checkout->safe,
            60
        );
        Native::require(
            in_array($status, [0, 1], true) && trim($errors) === '' && ($status !== 0 || trim($output) !== ''),
            'Source consumer visibility unavailable: '.$path
        );
        if (trim($output) !== '') {
            $this->checkDockerReaders($output);
        }
    }

    /**
     * Checks a parent bind without shutting down a shared container
     *
     * @phpstan-param array<mixed> $container
     * @phpstan-param array<mixed> $mount
     */
    private function checkParentMount(array $container, array $mount, string $relative, string $path): void
    {
        Native::require(
            ($container['State']['Running'] ?? null) === true,
            'Parent source mount requires live consumer qualification'
        );
        Native::require(
            is_array($container['Config'] ?? null) && is_string($container['Id'] ?? null)
                && preg_match('/^[a-f0-9]{64}$/D', $container['Id']) === 1
                && is_string($mount['Destination'] ?? null) && str_starts_with($mount['Destination'], '/'),
            'Incomplete parent source mount inventory'
        );
        $target = rtrim($mount['Destination'], '/').'/'.$relative;
        $config = $container['Config'];
        $configured = Native::encode([$config['WorkingDir'] ?? null, $config['Entrypoint'] ?? null,
            $config['Cmd'] ?? null]);
        Native::require(
            !str_contains($configured, substr(Native::encode($target), 1, -1)),
            'Container configuration consumes candidate checkout or runtime: '.$path
        );
        // Keep the configured identity: root without ptrace can see less of /proc.
        // Return only status, never private process arguments or descriptors.
        $script = <<<'SH'
target=$1
[ -d "$target" ] && [ "$target" -ef "$target" ] && [ -r "/proc/$$/maps" ] || exit 2
for process in /proc/[0-9]*; do
    [ "$process" = "/proc/$$" ] && continue
    [ -d "$process" ] || continue
    [ -r "$process/cmdline" ] && [ -r "$process/maps" ] && [ -L "$process/cwd" ] || exit 2
    [ -r "$process/fd" ] && [ -x "$process/fd" ] || exit 2
    grep -F -q -- "$target" "$process/cmdline" "$process/maps"
    status=$?
    [ "$status" -eq 0 ] && exit 3
    [ "$status" -eq 1 ] || exit 2
    for descriptor in "$process/cwd" "$process/exe" "$process"/fd/*; do
        [ -L "$descriptor" ] || continue
        value=$(readlink -n "$descriptor" && printf '.') || exit 2
        value=${value%.}
        case "$value" in
            "$target"|"$target"/*) exit 3 ;;
            pipe:\[*\]|socket:\[*\]|anon_inode:*) continue ;;
            /*) ;;
            *) exit 2 ;;
        esac
        # A bind can keep alternate spellings in /proc. Resolve them in the guest, not by folding case.
        [ "$descriptor" -ef "$value" ] || exit 2
        while :; do
            [ "$value" -ef "$target" ] && exit 3
            [ "$value" = / ] && break
            value=${value%/*}
            value=${value:-/}
            [ -d "$value" ] || exit 2
        done
    done
done
SH;
        [$status] = Native::observe([
            'docker', 'exec', $container['Id'], 'sh', '-c', $script, 'source-consumer-check', $target
        ], $this->checkout->safe, 60);
        $id = substr($container['Id'], 0, 12);
        Native::require(
            $status !== 3,
            'Parent-mounted container consumes candidate checkout or runtime: '.$path.' ('.$id.')'
        );
        Native::require(
            $status === 0,
            'Parent-mounted container process visibility unavailable with configured identity: '.$id
        );
    }

    /**
     * Verifies that read handles belong to macOS Docker file sharing
     */
    private function checkDockerReaders(string $output): void
    {
        $process = [];
        $records = [];
        $index = null;
        foreach (explode("\0", $output) as $field) {
            $field = ltrim($field, "\n");
            $value = substr($field, 1);
            switch ($field[0] ?? '') {
                case 'p':
                    $process = ['pid' => $value];
                    $index = null;
                    break;
                case 'u':
                    $process['uid'] = $value;
                    break;
                case 'f':
                    $records[] = [...$process, 'fd' => $value];
                    $index = array_key_last($records);
                    break;
                case 'a':
                case 't':
                    if ($index !== null) {
                        $records[$index][$field[0]] = $value;
                    }
                    break;
            }
        }
        Native::require($records !== [], 'Source consumer visibility unavailable');
        $safe = $this->checkout->safe;
        $qualified = [];
        foreach ($records as $record) {
            Native::require(
                PHP_OS_FAMILY === 'Darwin' && ($record['a'] ?? null) === 'r'
                    && in_array($record['t'] ?? null, ['REG', 'DIR'], true)
                    && preg_match('/^\*?[0-9]+$/D', $record['fd']) === 1
                    && ($record['uid'] ?? null) === (string) posix_getuid()
                    && preg_match('/^[1-9][0-9]*$/D', $record['pid'] ?? '') === 1,
                'Source has active/unknown cwd, writer or reader; retain source'
            );
            $pid = $record['pid'];
            if (isset($qualified[$pid])) {
                continue;
            }
            $executable = trim(Native::run(['ps', '-p', $pid, '-o', 'comm='], $safe, capture: true));
            $framework = '/System/Library/Frameworks/Virtualization.framework/Versions/A/XPCServices/';
            $vm = 'com.apple.Virtualization.VirtualMachine';
            Native::require(
                $executable === $framework.$vm.'.xpc/Contents/MacOS/'.$vm,
                'Source reader is not qualified Docker file sharing'
            );
            $handles = Native::run(['lsof', '-nP', '-p', $pid, '-Fn0'], $safe, capture: true, timeout: 60);
            $home = getenv('HOME') ?: (posix_getpwuid(posix_getuid())['dir'] ?? '');
            $disk = $home.'/Library/Containers/com.docker.docker/Data/vms/0/data/Docker.raw';
            Native::require(
                $home !== '' && is_file($disk)
                && in_array('n'.$disk, explode("\0", $handles), true),
                'Virtualization reader lacks actual Docker runtime backing evidence'
            );
            $qualified[$pid] = true;
        }
    }

    /**
     * Rejects nested mounts, including same-device Linux bind mounts
     */
    private function checkMounts(string $path): void
    {
        $mounts = trim(Native::read('/proc/self/mountinfo'));
        foreach (explode("\n", $mounts) as $line) {
            $encoded = explode(' ', $line)[4] ?? '';
            Native::require(str_starts_with($encoded, '/'), 'Source mount visibility unavailable');
            $mount = preg_replace_callback('/\\\\([0-7]{3})/', static fn (array $match): string =>
                chr(octdec($match[1])), $encoded);
            Native::require(
                $mount !== null && !Native::contains($path, $mount),
                'Nested mount retained'
            );
        }
    }

    /**
     * Checks one source entry without following symlink targets
     *
     * @phpstan-param list<string> $batch
     */
    private function checkEntry(string $path, int $device, array &$batch): void
    {
        clearstatcache(true, $path);
        $info = @lstat($path);
        Native::require($info !== false && $info['dev'] === $device, 'Nested filesystem retained or unavailable');
        Native::require($info['uid'] === posix_getuid(), 'Source filesystem protection/foreign owner');
        $type = $info['mode'] & 0170000;
        Native::require($type !== 0140000, 'Source socket remains');
        if ($type === 0040000 && $path !== $this->checkout->path) {
            Native::require(!file_exists($path.'/.git') && !is_link($path.'/.git'), 'Nested Git checkout retained');
        }
        if (PHP_OS_FAMILY === 'Darwin') {
            $batch[] = $path;
            if (count($batch) === 64) {
                $this->checkMacProtections($batch);
                $batch = [];
            }
        }
    }

    /**
     * Rejects macOS ACLs and BSD flags through the native non-following listings
     *
     * @phpstan-param non-empty-list<string> $paths
     */
    private function checkMacProtections(array $paths): void
    {
        $safe = $this->checkout->safe;
        [$status, $output, $errors] = Native::observe(['/bin/ls', '-ldne', ...$paths], $safe, 60);
        Native::require($status === 0 && $errors === '', 'Source ACL visibility unavailable');
        $lines = explode("\n", rtrim($output, "\n"));
        $hold = 'Source ACL protection or ambiguous listing; no automatic stripping';
        Native::require(count($lines) === count($paths), $hold);
        foreach ($lines as $line) {
            Native::require(preg_match('/^.[rwxstST-]{9}@?\s/', $line) === 1, $hold);
        }
        [$status, $flags, $errors] = Native::observe(['/usr/bin/stat', '-f', '%f', ...$paths], $safe, 60);
        Native::require($status === 0 && $errors === '', 'Source file flags unavailable');
        Native::require($flags === str_repeat("0\n", count($paths)), 'Source filesystem protection/foreign owner');
    }
}
