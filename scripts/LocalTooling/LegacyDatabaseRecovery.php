<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use Closure;
use JsonException;
use RuntimeException;
use stdClass;
use TypeError;
use ValueError;

/**
 * Class LegacyDatabaseRecovery
 */
final readonly class LegacyDatabaseRecovery
{
    /**
     * Constructs LegacyDatabaseRecovery
     */
    public function __construct(
        private LegacyDatabaseReceipt $receipt,
        private stdClass $state,
        private string $directory,
        private string $docker
    ) {
    }

    /**
     * Handles guarded cleanup without replaying any creation
     */
    public function cleanup(): void
    {
        Native::require(
            ($this->state->version ?? null) === 1,
            'Creation receipt unavailable; retain unknown resources'
        );
        $attempts = self::objects($this->state->attempts ?? null);
        self::objects($this->state->commands ?? []);
        $attempt = (object) ['time' => microtime(true), 'results' => [], 'complete' => false];
        $this->state->attempts = [...$attempts, $attempt];
        $this->save();
        Native::require(
            is_string($this->state->authority ?? null) && $this->state->authority !== ''
                && ($this->state->data ?? null) === 'disposable',
            'Missing original discard authority/data classification'
        );
        $creators = self::objects($this->state->containers ?? null);
        $intents = self::object($this->state->creation_intent ?? new stdClass());
        Native::require(property_exists($this->state, 'network'), 'Missing original network evidence');
        $network = $this->state->network === null ? null : self::object($this->state->network);
        if ($network !== null) {
            self::fullId($network->id ?? null);
            self::token($network->name ?? null);
            Native::require(
                is_string($network->created ?? null) && $network->created !== '',
                'Missing network creation evidence'
            );
        }
        $owned = [];
        $names = [];
        foreach ($creators as $entry) {
            $id = self::fullId($entry->id ?? null);
            $name = $entry->name ?? null;
            Native::require(is_string($name) && str_starts_with($name, '/'), 'Missing creator name');
            Native::require(!isset($owned[$id]) && !isset($names[$name]), 'Ambiguous original creators');
            $owned[$id] = true;
            $names[$name] = true;
            $this->effect($attempt, 'capture', $id, fn (): string => $this->captureMounts($entry, $intents, $id));
        }
        $uncertain = $this->uncertain($intents, $owned, $network);
        $attempt->creation_uncertain = $uncertain;
        $this->save();
        Native::require(
            !$uncertain && $this->qualified($attempt, ['qualified']),
            'Allocation/mount capture incomplete; retain creators and receipt; recover only corroborated mounts'
        );
        $volumes = self::objects($this->state->volumes ?? null);
        foreach ($volumes as $volume) {
            Native::require(isset($owned[self::fullId($volume->creator ?? null)]), 'Volume has no original creator');
        }
        foreach ($creators as $entry) {
            Native::require($network !== null, 'Missing original network evidence');
            $id = self::fullId($entry->id ?? null);
            $this->effect(
                $attempt,
                'container',
                $id,
                fn (): string => $this->removeContainer($entry, $network, $owned, $id)
            );
        }
        foreach ($volumes as $entry) {
            $name = self::token($entry->name ?? null);
            $this->effect($attempt, 'volume', $name, fn (): string => $this->removeVolume($entry, $name));
        }
        if ($network !== null) {
            $id = self::fullId($network->id ?? null);
            $this->effect($attempt, 'network', $id, fn (): string => $this->removeNetwork($network, $id));
        }
        $attempt->complete = $this->qualified($attempt, ['qualified', 'removed', 'absent']);
        $this->save();
        Native::require(
            $attempt->complete,
            'Cleanup incomplete; resolve exact receipt holds, then rerun cleanup with the same receipt'
        );
    }

    /**
     * Requires an exact full Docker container or network ID
     */
    private static function fullId(mixed $value): string
    {
        Native::require(is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1, 'Missing exact Docker ID');

        return $value;
    }

    /**
     * Requires a Docker name or image ID that cannot be parsed as an option
     */
    private static function token(mixed $value): string
    {
        Native::require(
            is_string($value) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]*$/D', $value) === 1,
            'Missing exact Docker name or image ID'
        );

        return $value;
    }

    /**
     * Requires a structured observation
     */
    private static function object(mixed $value): stdClass
    {
        Native::require($value instanceof stdClass, 'Incomplete historical or native evidence');

        return $value;
    }

    /**
     * Requires an ordered list of structured observations
     *
     * @return list<stdClass>
     */
    private static function objects(mixed $value): array
    {
        Native::require(is_array($value) && array_is_list($value), 'Incomplete historical or native inventory');
        $objects = [];
        foreach ($value as $object) {
            $objects[] = self::object($object);
        }

        return $objects;
    }

    /**
     * Rejects uncertain allocations before any removal
     *
     * @phpstan-param array<string, true> $owned
     */
    private function uncertain(stdClass $intents, array $owned, ?stdClass $network): bool
    {
        $expected = (int) property_exists($intents, 'mysql') + (int) property_exists($intents, 'postgresql');
        if ($expected !== count($owned) || (get_object_vars($intents) !== [] && $network === null)) {
            return true;
        }
        foreach (self::objects($this->state->allocations ?? []) as $entry) {
            $id = $entry->id ?? null;
            $known = is_string($id) && match ($entry->kind ?? null) {
                'container' => isset($owned[$id]),
                'network'   => $network !== null && $network->id === $id,
                default     => false
            };
            if (!$known) {
                return true;
            }
        }

        return false;
    }

    /**
     * Qualifies every original mount or completes capture while its exact creator still exists
     */
    private function captureMounts(stdClass $entry, stdClass $intents, string $id): string
    {
        $original = self::object($entry->created_observation ?? null);
        $mounts = self::objects($entry->mounts ?? null);
        Native::require(
            ($entry->identity ?? null) === LegacyDatabaseIdentity::container($original)
                && ($original->Id ?? null) === $id && ($original->Name ?? null) === $entry->name
                && LegacyDatabaseIdentity::digest($original->Mounts) === LegacyDatabaseIdentity::digest($mounts),
            'Missing/contradictory original creator identity and mounts'
        );
        $configuration = self::object($original->Config ?? null);
        $image = self::token($original->Image ?? null);
        Native::require(
            $this->matchesIntent($intents, $entry, $configuration),
            'Creator does not match original allocation intent'
        );
        $expected = [];
        $destinations = [];
        foreach ($mounts as $mount) {
            Native::require(($mount->Type ?? null) === 'volume', 'Unexpected/unknown database mount');
            $name = self::token($mount->Name ?? null);
            $destination = $mount->Destination ?? null;
            Native::require(is_string($destination) && $destination !== '', 'Missing mount destination');
            $key = LegacyDatabaseIdentity::digest([$name, $destination]);
            Native::require(!isset($expected[$key]), 'Ambiguous original mounts');
            $expected[$key] = [$name, $destination];
            $destinations[$destination] = true;
        }
        $this->requireDeclarations($configuration, $destinations, 'Mounts differ from original declarations');
        $volumes = $this->recordedVolumes($id, $expected);
        $missing = array_diff_key($expected, $volumes);
        $images = self::objects($this->state->images ?? null);
        $imageRecorded = array_any($images, static fn (stdClass $record): bool => ($record->id ?? null) === $image);
        $identitiesCaptured = array_all($volumes, static fn (stdClass $volume): bool => !empty($volume->identity));
        // Early v1 receipts may not have a capture flag; complete evidence still qualifies.
        if (
            $missing !== [] || !$identitiesCaptured || ($entry->capture_complete ?? null) === false || !$imageRecorded
        ) {
            $this->resumeCapture($entry, $id, $image, $destinations, $missing, $imageRecorded);
        }
        $recorded = $this->recordedVolumes($id, $expected);
        Native::require(count($recorded) === count($expected), 'Original mount coverage incomplete');
        foreach ($recorded as $volume) {
            Native::require(
                is_string($volume->identity ?? null) && preg_match('/^[a-f0-9]{64}$/D', $volume->identity) === 1
                    && ($volume->data ?? null) === 'disposable',
                'Original mount coverage incomplete'
            );
        }

        return 'qualified';
    }

    /**
     * Checks the recorded creator with the original allocation intent
     */
    private function matchesIntent(stdClass $intents, stdClass $entry, stdClass $configuration): bool
    {
        $matches = 0;
        foreach (['mysql', 'postgresql'] as $engine) {
            $intent = $intents->{$engine} ?? null;
            if (
                $intent instanceof stdClass && is_string($intent->name ?? null) && '/'.$intent->name === $entry->name
                && is_string($intent->image ?? null) && $intent->image === ($configuration->Image ?? null)
            ) {
                $matches++;
            }
        }

        return $matches === 1;
    }

    /**
     * Requires the observed and declared destinations to agree
     *
     * @phpstan-param array<string, true> $destinations
     */
    private function requireDeclarations(stdClass $configuration, array $destinations, string $message): void
    {
        $declared = get_object_vars(self::object($configuration->Volumes ?? new stdClass()));
        Native::require(
            count($declared) === count($destinations) && array_diff_key($declared, $destinations) === [],
            $message
        );
    }

    /**
     * Returns the unique recorded mounts of the creator
     *
     * @phpstan-param array<string, array{string, string}> $expected
     *
     * @return array<string, stdClass>
     */
    private function recordedVolumes(string $id, array $expected): array
    {
        $recorded = [];
        foreach (self::objects($this->state->volumes ?? null) as $volume) {
            if (($volume->creator ?? null) !== $id) {
                continue;
            }
            $key = LegacyDatabaseIdentity::digest([$volume->name ?? null, $volume->destination ?? null]);
            Native::require(isset($expected[$key]) && !isset($recorded[$key]), 'Contradictory volume inventory');
            $recorded[$key] = $volume;
        }

        return $recorded;
    }

    /**
     * Records missing original evidence without inferring a replacement after creator loss
     *
     * @phpstan-param array<string, true> $destinations
     * @phpstan-param array<string, array{string, string}> $missing
     */
    private function resumeCapture(
        stdClass $entry,
        string $id,
        string $image,
        array $destinations,
        array $missing,
        bool $imageRecorded
    ): void {
        $this->requireCreator($entry, $id, 'Original creator changed; capture remains incomplete');
        $entry->capture_complete = false;
        sort($missing);
        foreach ($missing as [$name, $destination]) {
            $this->state->volumes[] = (object) [
                'name'        => $name,
                'creator'     => $id,
                'destination' => $destination,
                'identity'    => null,
                'data'        => 'disposable'
            ];
        }
        $this->save();
        $observedImage = $this->inspect('image', $image);
        Native::require(($observedImage->Id ?? null) === $image, 'Original image identity changed');
        $this->requireDeclarations(
            self::object($observedImage->Config ?? null),
            $destinations,
            'Mounts differ from original image declarations'
        );
        if (!$imageRecorded) {
            Native::require(is_int($observedImage->Size ?? null), 'Missing original image size');
            $this->state->images[] = (object) [
                'id'          => $image,
                'size_bytes'  => $observedImage->Size,
                'use'         => $entry->image_use ?? 'unknown',
                'disposition' => 'retain',
                'reason'      => 'base image and shared layers are not disposable by workload association'
            ];
            $this->save();
        }
        foreach (self::objects($this->state->volumes) as $volume) {
            if (($volume->creator ?? null) !== $id) {
                continue;
            }
            $name = self::token($volume->name ?? null);
            $observed = $this->volumeIdentity($name);
            Native::require(
                empty($volume->identity) || $observed === $volume->identity,
                'Original volume identity changed during capture'
            );
            if (empty($volume->identity)) {
                $volume->identity = $observed;
                $this->save();
            }
        }
        $this->requireCreator($entry, $id, 'Creator changed during capture');
        $entry->capture_complete = true;
        $this->save();
    }

    /**
     * Removes only the original stopped creator after rechecking identity and consumers
     *
     * @phpstan-param array<string, true> $owned
     */
    private function removeContainer(stdClass $entry, stdClass $network, array $owned, string $id): string
    {
        $inventory = $this->containers();
        $current = $inventory[$id] ?? null;
        if ($current === null) {
            $this->requireContainerAbsent($inventory, $entry, $id, 'Container recreated under recorded name');

            return 'absent';
        }
        Native::require(
            LegacyDatabaseIdentity::container($current) === $entry->identity,
            'Container configuration/mounts changed'
        );
        $this->requireNoNetworkConsumers(
            array_diff_key($inventory, $owned),
            $network,
            'Shared/stopped network consumer'
        );
        if ($this->running($current)) {
            $this->run('container', 'stop', '--time', '10', $id);
        }
        $current = $this->requireCreator($entry, $id, 'Container changed/restarted before removal');
        Native::require(!$this->running($current), 'Container changed/restarted before removal');
        $this->requireNoNetworkConsumers(
            array_diff_key($this->containers(), $owned),
            $network,
            'New/stopped shared consumer before removal'
        );
        $current = $this->requireCreator($entry, $id, 'Container changed immediately before removal');
        Native::require(!$this->running($current), 'Container changed/restarted before removal');
        $this->run('container', 'rm', $id);
        $this->requireContainerAbsent($this->containers(), $entry, $id, 'Container removal unverified');

        return 'removed';
    }

    /**
     * Requires the original creator is still present and unchanged
     */
    private function requireCreator(stdClass $entry, string $id, string $message): stdClass
    {
        $current = $this->inspect('container', $id);
        Native::require(
            ($current->Id ?? null) === $id && LegacyDatabaseIdentity::container($current) === $entry->identity,
            $message
        );

        return $current;
    }

    /**
     * Rejects reused container names or a remaining exact ID
     *
     * @phpstan-param array<string, stdClass> $inventory
     */
    private function requireContainerAbsent(array $inventory, stdClass $entry, string $id, string $message): void
    {
        Native::require(!isset($inventory[$id]), $message);
        foreach ($inventory as $current) {
            Native::require(is_string($current->Name ?? null) && $current->Name !== $entry->name, $message);
        }
    }

    /**
     * Returns the observed running state without treating missing evidence as stopped
     */
    private function running(stdClass $container): bool
    {
        $running = self::object($container->State ?? null)->Running ?? null;
        Native::require(is_bool($running), 'Missing container running state');

        return $running;
    }

    /**
     * Rejects current and stopped network consumers by ID or name
     *
     * @phpstan-param array<string, stdClass> $inventory
     */
    private function requireNoNetworkConsumers(array $inventory, stdClass $network, string $message): void
    {
        foreach ($inventory as $container) {
            $settings = self::object($container->NetworkSettings ?? null);
            foreach (get_object_vars(self::object($settings->Networks ?? null)) as $name => $endpoint) {
                $attachment = self::object($endpoint);
                Native::require(is_string($attachment->NetworkID ?? null), 'Missing container network identity');
                Native::require($name !== $network->name && $attachment->NetworkID !== $network->id, $message);
            }
        }
    }

    /**
     * Removes only the exact volume with no running or stopped consumer
     */
    private function removeVolume(stdClass $entry, string $name): string
    {
        if (!in_array($name, $this->lines('volume', 'ls', '--format', '{{.Name}}'), true)) {
            return 'absent';
        }
        Native::require($this->volumeIdentity($name) === $entry->identity, 'Volume recreated/identity changed');
        foreach ($this->containers() as $container) {
            foreach (self::objects($container->Mounts ?? null) as $mount) {
                Native::require(is_string($mount->Type ?? null), 'Missing observed mount type');
                if ($mount->Type === 'volume') {
                    $consumerVolume = self::token($mount->Name ?? null);
                    Native::require($consumerVolume !== $name, 'Volume has current/stopped consumer');
                }
            }
        }
        Native::require($this->volumeIdentity($name) === $entry->identity, 'Volume changed before removal');
        $this->run('volume', 'rm', $name);
        Native::require(
            !in_array($name, $this->lines('volume', 'ls', '--format', '{{.Name}}'), true),
            'Volume removal unverified'
        );

        return 'removed';
    }

    /**
     * Reads the fingerprint of the exact volume returned by Docker
     */
    private function volumeIdentity(string $name): string
    {
        $observed = $this->inspect('volume', $name);
        Native::require(($observed->Name ?? null) === $name, 'Volume identity changed');

        return LegacyDatabaseIdentity::volume($observed);
    }

    /**
     * Removes only the original network after endpoint and stopped-consumer checks
     */
    private function removeNetwork(stdClass $entry, string $id): string
    {
        if (!in_array($id, $this->lines('network', 'ls', '--no-trunc', '--quiet'), true)) {
            Native::require(
                !in_array($entry->name, $this->lines('network', 'ls', '--format', '{{.Name}}'), true),
                'Network recreated'
            );

            return 'absent';
        }
        $current = $this->inspect('network', $id);
        Native::require(
            ($current->Id ?? null) === $id && ($current->Name ?? null) === $entry->name
                && ($current->Created ?? null) === $entry->created,
            'Network identity changed'
        );
        Native::require(property_exists($current, 'Containers'), 'Missing network endpoint evidence');
        $endpoints = $current->Containers;
        Native::require(
            $endpoints === null || ($endpoints instanceof stdClass && get_object_vars($endpoints) === []),
            'Network endpoints remain'
        );
        $this->requireNoNetworkConsumers($this->containers(), $entry, 'Stopped/shared network consumer');
        $this->run('network', 'rm', $id);
        Native::require(
            !in_array($id, $this->lines('network', 'ls', '--no-trunc', '--quiet'), true),
            'Network removal unverified'
        );

        return 'removed';
    }

    /**
     * Records pending and completed effects without discarding prior attempts
     *
     * @phpstan-param Closure(): string $operation
     */
    private function effect(stdClass $attempt, string $kind, string $identity, Closure $operation): void
    {
        $result = (object) ['kind' => $kind, 'identity' => $identity, 'status' => 'pending'];
        $attempt->results[] = $result;
        $this->save();
        try {
            $result->status = $operation();
        } catch (RuntimeException | JsonException | TypeError | ValueError $exception) {
            if ($exception instanceof LegacyDatabaseWriteFailure) {
                throw $exception;
            }
            $result->status = 'held';
            $result->reason = $exception instanceof RuntimeException ? $exception->getMessage() : 'Inspection failed';
        }
        $this->save();
    }

    /**
     * Checks that every effect reached an allowed status
     *
     * @phpstan-param list<string> $allowed
     */
    private function qualified(stdClass $attempt, array $allowed): bool
    {
        return array_all(
            self::objects($attempt->results),
            static fn (stdClass $result): bool => in_array($result->status, $allowed, true)
        );
    }

    /**
     * Records the outcome of each bounded native Docker call
     */
    private function run(string $kind, string $operation, string ...$arguments): string
    {
        $argv = [$kind, $operation, ...$arguments];
        [$status, $stdout, $stderr] = Native::observe([$this->docker, ...$argv], $this->directory, 120);
        $this->state->commands[] = (object) [
            'operation'     => [$kind, $operation],
            'argv_sha256'   => LegacyDatabaseIdentity::digest($argv),
            'exit'          => $status,
            'stdout_sha256' => hash('sha256', $stdout),
            'stderr_sha256' => hash('sha256', $stderr)
        ];
        $this->save();
        Native::require($status === 0, 'Docker command failed; retain exact resources and inspect receipt');

        return trim($stdout);
    }

    /**
     * Lists native identifiers without treating failed queries as absence
     *
     * @return list<string>
     */
    private function lines(string $kind, string $operation, string ...$arguments): array
    {
        $output = $this->run($kind, $operation, ...$arguments);

        if ($output === '') {
            return [];
        }
        $validate = in_array('--no-trunc', $arguments, true) ? self::fullId(...) : self::token(...);

        return array_map($validate, explode("\n", $output));
    }

    /**
     * Returns observations of all Docker containers, including stopped consumers
     *
     * @return array<string, stdClass>
     */
    private function containers(): array
    {
        $containers = [];
        foreach ($this->lines('container', 'ls', '--all', '--no-trunc', '--quiet') as $id) {
            $current = $this->inspect('container', self::fullId($id));
            Native::require(
                ($current->Id ?? null) === $id && !isset($containers[$id]),
                'Incomplete container inventory'
            );
            $containers[$id] = $current;
        }

        return $containers;
    }

    /**
     * Requires exactly one native observation
     */
    private function inspect(string $kind, string $identity): stdClass
    {
        $observations = self::objects(LegacyDatabaseReceipt::decode($this->run($kind, 'inspect', $identity)));
        Native::require(count($observations) === 1, 'Incomplete native inspection');

        return $observations[0];
    }

    /**
     * Persists the journal and stops all effects if persistence fails
     */
    private function save(): void
    {
        try {
            $this->receipt->save($this->state);
        } catch (RuntimeException | JsonException | TypeError | ValueError $exception) {
            throw new LegacyDatabaseWriteFailure('Cannot persist historical receipt progress', previous: $exception);
        }
    }
}
