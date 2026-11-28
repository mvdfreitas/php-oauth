<?php

declare(strict_types=1);

namespace App\Services\Storage;

use App\Contracts\StorageInterface;
use JsonException;
use RuntimeException;

final readonly class StorageService implements StorageInterface
{
    public function __construct(private string $path)
    {
    }

    public function load(): array
    {
        if (!is_file($this->path)) {
            return [];
        }

        $contents = file_get_contents($this->path);

        if ($contents === false) {
            throw new RuntimeException(sprintf('Não foi possível ler o storage em %s.', $this->path));
        }

        if (trim($contents) === '') {
            return [];
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Storage corrompido: JSON inválido.', 0, $exception);
        }

        if (!is_array($data)) {
            throw new RuntimeException('Storage inválido: esperado um objeto JSON.');
        }

        return $data;
    }

    public function save(array $data): void
    {
        $directory = dirname($this->path);

        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Não foi possível criar o diretório do storage: %s', $directory));
        }

        try {
            $json = json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException('Não foi possível serializar o storage.', 0, $exception);
        }

        $temporary = $this->path . '.' . bin2hex(random_bytes(6)) . '.tmp';

        try {
            if (file_put_contents($temporary, $json, LOCK_EX) === false) {
                throw new RuntimeException('Não foi possível gravar o storage temporário.');
            }

            if (!rename($temporary, $this->path)) {
                throw new RuntimeException('Não foi possível substituir o storage.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function clear(): void
    {
        if (!is_file($this->path)) {
            return;
        }

        if (!unlink($this->path)) {
            throw new RuntimeException('Não foi possível remover o storage.');
        }
    }

    public function path(): string
    {
        return $this->path;
    }
}
