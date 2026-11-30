<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class Reporter
{
    public static int $checks = 0;

    public static function ok(bool $condition, string $message): void
    {
        self::$checks++;
        echo ($condition ? '  [OK] ' : '  [FALHA] ') . $message . PHP_EOL;

        if (!$condition) {
            throw new RuntimeException('Verificação falhou: ' . $message);
        }
    }
}
