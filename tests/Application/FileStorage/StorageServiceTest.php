<?php

declare(strict_types=1);

namespace Fight\Test\Common\Application\FileStorage;

use Override;
use Fight\Common\Application\FileStorage\Exception\DuplicateStorageException;
use Fight\Common\Application\FileStorage\Exception\FileStorageException;
use Fight\Common\Application\FileStorage\Exception\StorageNotFoundException;
use Fight\Common\Application\FileStorage\FileStorage;
use Fight\Common\Application\FileStorage\StorageService;
use Fight\Test\Common\TestCase\UnitTestCase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(StorageService::class)]
class StorageServiceTest extends UnitTestCase
{
    private StorageService $storageService;

    #[Override]
    protected function setUp(): void
    {
        $this->storageService = new StorageService();
    }

    public function test_that_add_storage_registers_file_storage_under_given_name(): void
    {
        /** @var MockInterface|FileStorage $storage */
        $storage = $this->mock(FileStorage::class);

        $this->storageService->addStorage('s3', $storage);

        self::assertSame($storage, $this->storageService->getStorage('s3'));
    }

    public function test_that_add_storage_throws_duplicate_storage_exception_for_duplicate_name(): void
    {
        /** @var MockInterface|FileStorage $storage */
        $storage = $this->mock(FileStorage::class);
        $this->storageService->addStorage('s3', $storage);

        self::expectException(DuplicateStorageException::class);

        $this->storageService->addStorage('s3', $storage);
    }

    public function test_that_get_storage_returns_correct_file_storage_instance(): void
    {
        /** @var MockInterface|FileStorage $s3 */
        $s3 = $this->mock(FileStorage::class);
        /** @var MockInterface|FileStorage $local */
        $local = $this->mock(FileStorage::class);

        $this->storageService->addStorage('s3', $s3);
        $this->storageService->addStorage('local', $local);

        self::assertSame($local, $this->storageService->getStorage('local'));
        self::assertSame($s3, $this->storageService->getStorage('s3'));
    }

    public function test_that_get_storage_throws_storage_not_found_exception_for_unregistered_name(): void
    {
        self::expectException(StorageNotFoundException::class);

        $this->storageService->getStorage('unknown');
    }

    #[TestWith([false, 'images/photo.jpg'], 'same path in different storages')]
    #[TestWith([true, 'uploads/photo.jpg'], 'different paths in one storage')]
    public function test_that_copy_storage_to_storage_delegates_to_source_and_destination(
        bool $sameStorage,
        string $destinationPath
    ): void {
        $resource = 'file-resource-handle';
        /** @var MockInterface|FileStorage $source */
        $source = $this->mock(FileStorage::class);
        /** @var MockInterface|FileStorage $destination */
        $destination = $sameStorage ? $source : $this->mock(FileStorage::class);

        $source->shouldReceive('getFileResource')
            ->once()
            ->with('images/photo.jpg')
            ->andReturn($resource);

        $destination->shouldReceive('putFile')
            ->once()
            ->with($destinationPath, $resource);

        $this->storageService->addStorage('source', $source);
        $this->storageService->addStorage('destination', $destination);

        $this->storageService->copyStorageToStorage('source', 'images/photo.jpg', 'destination', $destinationPath);
    }

    #[TestWith([false, 'images/photo.jpg'], 'same path in different storages')]
    #[TestWith([true, 'uploads/photo.jpg'], 'different paths in one storage')]
    public function test_that_move_storage_to_storage_delegates_to_source_and_destination_and_removes_source(
        bool $sameStorage,
        string $destinationPath
    ): void {
        $resource = 'file-resource-handle';
        /** @var MockInterface|FileStorage $source */
        $source = $this->mock(FileStorage::class);
        /** @var MockInterface|FileStorage $destination */
        $destination = $sameStorage ? $source : $this->mock(FileStorage::class);

        $source->shouldReceive('getFileResource')
            ->once()
            ->with('images/photo.jpg')
            ->andReturn($resource);

        $destination->shouldReceive('putFile')
            ->once()
            ->with($destinationPath, $resource)
            ->globally()
            ->ordered();

        $source->shouldReceive('removeFile')
            ->once()
            ->with('images/photo.jpg')
            ->globally()
            ->ordered();

        $this->storageService->addStorage('source', $source);
        $this->storageService->addStorage('destination', $destination);

        $this->storageService->moveStorageToStorage('source', 'images/photo.jpg', 'destination', $destinationPath);
    }

    #[TestWith(['copyStorageToStorage', 'local'], 'copy with same key')]
    #[TestWith(['copyStorageToStorage', 'alias'], 'copy with alias key')]
    #[TestWith(['moveStorageToStorage', 'local'], 'move with same key')]
    #[TestWith(['moveStorageToStorage', 'alias'], 'move with alias key')]
    public function test_that_same_location_transfer_does_not_access_storage(
        string $operation,
        string $destinationKey
    ): void {
        /** @var MockInterface|FileStorage $storage */
        $storage = $this->mock(FileStorage::class);
        $storage->shouldNotReceive('getFileResource');
        $storage->shouldNotReceive('putFile');
        $storage->shouldNotReceive('removeFile');
        $this->storageService->addStorage('local', $storage);
        $this->storageService->addStorage('alias', $storage);

        self::expectException(FileStorageException::class);

        $this->storageService->{$operation}('local', 'file.txt', $destinationKey, 'file.txt');
    }

    #[TestWith(['copyStorageToStorage', 'unknown', 'local'], 'copy with unknown source')]
    #[TestWith(['copyStorageToStorage', 'local', 'unknown'], 'copy with unknown destination')]
    #[TestWith(['moveStorageToStorage', 'unknown', 'unknown'], 'move with same unknown key')]
    #[TestWith(['moveStorageToStorage', 'missing-source', 'unknown'], 'move with two unknown keys')]
    public function test_that_transfer_preserves_unknown_storage_handling(
        string $operation,
        string $sourceKey,
        string $destinationKey
    ): void {
        /** @var MockInterface|FileStorage $storage */
        $storage = $this->mock(FileStorage::class);
        $this->storageService->addStorage('local', $storage);

        self::expectException(StorageNotFoundException::class);
        self::expectExceptionMessage('Storage not found: unknown');

        $this->storageService->{$operation}($sourceKey, 'file.txt', $destinationKey, 'file.txt');
    }
}
