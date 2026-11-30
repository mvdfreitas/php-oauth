<?php

declare(strict_types=1);

use App\Config\App;
use App\Services\Storage\StorageService;

require dirname(__DIR__) . '/bootstrap/autoload.php';

$target = App::storagePath();
$targetStorage = new StorageService($target);

try {
    if (is_file($target)) {
        $targetStorage->load();
        fwrite(STDOUT, 'Storage já migrado: ' . $target . PHP_EOL);
        exit(0);
    }

    $sources = [
        dirname(__DIR__) . '/session/oauth2_storage.json',
        sys_get_temp_dir() . '/oauth2_storage_' . (string) getenv('USER') . '.json',
    ];

    foreach ($sources as $source) {
        if (!is_file($source)) {
            continue;
        }

        $data = (new StorageService($source))->load();
        $targetStorage->save($data);
        fwrite(STDOUT, 'Storage migrado de ' . $source . ' para ' . $target . PHP_EOL);
        exit(0);
    }

    $targetStorage->save([]);
    fwrite(STDOUT, 'Nenhum storage legado encontrado; storage inicial criado: ' . $target . PHP_EOL);
} catch (RuntimeException $exception) {
    fwrite(STDERR, 'Falha na migração do storage: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
