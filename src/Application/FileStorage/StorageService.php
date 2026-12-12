<?php

declare(strict_types=1);

namespace Fight\Common\Application\FileStorage;

use Fight\Common\Application\FileStorage\Exception\DuplicateStorageException;
use Fight\Common\Application\FileStorage\Exception\FileStorageException;
use Fight\Common\Application\FileStorage\Exception\StorageNotFoundException;
use Fight\Common\Domain\Collection\HashTable;

/**
 * Class StorageService
 */
final readonly class StorageService
{
    /**
     * @var HashTable<string, FileStorage>
     */
    private HashTable $storagesByKey;

    /**
     * Constructs StorageService
     */
    public function __construct()
    {
        $this->storagesByKey = HashTable::of('string', FileStorage::class);
    }

    /**
     * Retrieves file storage
     *
     * @throws StorageNotFoundException When the key is not found
     */
    public function getStorage(string $key): FileStorage
    {
        if (!$this->storagesByKey->has($key)) {
            throw StorageNotFoundException::fromKey($key);
        }

        return $this->storagesByKey->get($key);
    }

    /**
     * Creates a file copy at a different storage location
     *
     * @throws FileStorageException When the locations match or a storage error occurs
     */
    public function copyStorageToStorage(
        string $sourceKey,
        string $sourcePath,
        string $destinationKey,
        string $destinationPath
    ): void {
        $destinationStorage = $this->getStorage($destinationKey);
        $sourceStorage = $this->getStorage($sourceKey);

        if ($sourceStorage === $destinationStorage && $sourcePath === $destinationPath) {
            throw new FileStorageException('Source and destination must be different storage locations');
        }

        $destinationStorage->putFile($destinationPath, $sourceStorage->getFileResource($sourcePath));
    }

    /**
     * Replaces a file's storage location
     *
     * @throws FileStorageException When the locations match or a storage error occurs
     */
    public function moveStorageToStorage(
        string $sourceKey,
        string $sourcePath,
        string $destinationKey,
        string $destinationPath
    ): void {
        $this->copyStorageToStorage($sourceKey, $sourcePath, $destinationKey, $destinationPath);
        $this->getStorage($sourceKey)->removeFile($sourcePath);
    }

    /**
     * Adds file storage
     *
     * @throws DuplicateStorageException When the key is already in use
     */
    public function addStorage(string $key, FileStorage $storage): void
    {
        if ($this->storagesByKey->has($key)) {
            throw DuplicateStorageException::fromKey($key);
        }

        $this->storagesByKey->set($key, $storage);
    }
}
