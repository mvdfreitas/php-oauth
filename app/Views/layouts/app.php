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
