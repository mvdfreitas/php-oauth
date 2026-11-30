<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var string $title */
/** @var string $content */
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:image/svg+xml,%3Csvg%20xmlns='http://www.w3.org/2000/svg'%20viewBox='0%200%2032%2032'%3E%3Crect%20width='32'%20height='32'%20rx='8'%20fill='%23667eea'/%3E%3Cpath%20d='M9%2016.5l4.5%204.5L23%2011.5'%20fill='none'%20stroke='white'%20stroke-width='3.5'%20stroke-linecap='round'%20stroke-linejoin='round'/%3E%3C/svg%3E">
    <title><?= escape($title) ?></title>
    <style>
        :root { color-scheme: light dark; font-family: system-ui, sans-serif; }
        body { margin: 0; padding: 2rem 1rem; display: flex; justify-content: center; }
        main { width: min(100%, 34rem); }
        .card { background: #ffffff14; border: 1px solid #ffffff2b; border-radius: .75rem; padding: 1.5rem; }
        h1 { margin-top: 0; font-size: 1.4rem; }
        label { display: block; margin-bottom: .85rem; }
        span { display: block; margin-bottom: .3rem; font-weight: 600; }
        input { box-sizing: border-box; width: 100%; padding: .6rem; border-radius: .4rem; border: 1px solid #8888; }
        button { padding: .6rem 1rem; border: 0; border-radius: .4rem; cursor: pointer; font-weight: 600; }
        .actions { display: flex; gap: .75rem; margin-top: 1rem; }
        .error { color: #ff8080; font-weight: 600; }
        .muted { opacity: .75; font-size: .9rem; }
        code, pre { overflow-wrap: anywhere; white-space: pre-wrap; }
        ul { padding-left: 1.2rem; }
    </style>
</head>
<body>
<main class="card">
    <h1><?= escape($title) ?></h1>
    <?= $content ?>
</main>
</body>
</html>
