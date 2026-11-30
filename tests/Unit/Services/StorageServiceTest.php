<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\Storage\StorageService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StorageServiceTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/oauth_storage_test_' . bin2hex(random_bytes(6)) . '.json';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testLoadReturnsEmptyArrayWhenFileDoesNotExist(): void
    {
        self::assertSame([], (new StorageService($this->path))->load());
    }

    public function testSaveAndLoadRoundTrip(): void
    {
        $storage = new StorageService($this->path);
        $data = ['access_tokens' => ['token' => ['sub' => 'usuario2']]];

        $storage->save($data);

        self::assertSame($data, $storage->load());
        self::assertSame($this->path, $storage->path());
    }

    public function testClearRemovesStorageFile(): void
    {
        $storage = new StorageService($this->path);
        $storage->save(['access_tokens' => []]);

        $storage->clear();

        self::assertFileDoesNotExist($this->path);
    }

    public function testInvalidJsonThrowsRuntimeException(): void
    {
        file_put_contents($this->path, '{invalid');

        $this->expectException(RuntimeException::class);
        (new StorageService($this->path))->load();
    }
}
