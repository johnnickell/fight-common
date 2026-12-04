<?php

declare(strict_types=1);

namespace Fight\Test\Common\Application\FileStorage;

use Fight\Common\Adapter\FileStorage\FlysystemStorage;
use Fight\Common\Application\FileStorage\Exception\FileStorageException;
use Fight\Common\Application\FileStorage\StorageService;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class StorageServiceIntegrationTest extends TestCase
{
    #[TestWith(['copyStorageToStorage'], 'copy')]
    #[TestWith(['moveStorageToStorage'], 'move')]
    public function test_that_same_location_transfer_rejects_and_preserves_the_local_file(string $operation): void
    {
        $file = tempnam(sys_get_temp_dir(), 'fight-same-location-');
        self::assertNotFalse($file);

        try {
            $path = basename($file);
            $contents = 'nonempty file contents';
            $storage = new FlysystemStorage(new Filesystem(new LocalFilesystemAdapter(dirname($file))));
            $storage->putFile($path, $contents);
            $storageService = new StorageService();
            $storageService->addStorage('local', $storage);
            $storageService->addStorage('alias', $storage);

            $rejection = null;
            try {
                $storageService->{$operation}('local', $path, 'alias', $path);
            } catch (FileStorageException $exception) {
                $rejection = $exception;
            }

            self::assertTrue($storage->hasFile($path), 'The original file must still exist');
            self::assertSame($contents, $storage->getFileContents($path));
            self::assertInstanceOf(FileStorageException::class, $rejection);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}
