<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

final readonly class View
{
    public function __construct(private string $basePath)
    {
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = $this->renderTemplate($template, $data);

        if ($layout === null) {
            return $content;
        }

        return $this->renderTemplate($layout, [...$data, 'content' => $content]);
    }

    /** @param array<string, mixed> $data */
    public function partial(string $template, array $data = []): string
    {
        return $this->renderTemplate($template, $data);
    }

    /** @param array<string, mixed> $data */
    private function renderTemplate(string $template, array $data): string
    {
        $path = $this->resolvePath($template);
        $variables = [...$data, 'view' => $this];

        extract($variables, EXTR_SKIP);
        ob_start();

        try {
            require $path;

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }
    }

    private function resolvePath(string $template): string
    {
        $base = realpath($this->basePath);
        $normalized = str_replace('\\', '/', $template);
        $path = realpath($this->basePath . '/' . ltrim($normalized, '/') . '.php');

        if (
            preg_match('#(^|/)\.\.(/|$)#', $normalized) === 1
            || $base === false
            || $path === false
            || !str_starts_with($path, $base . DIRECTORY_SEPARATOR)
        ) {
            throw new RuntimeException(sprintf('View não encontrada: %s', $template));
        }

        return $path;
    }
}
