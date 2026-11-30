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
        * { box-sizing: border-box; }
        body { margin: 0; padding: 1.5rem; background: #f5f5f5; color: #222; font-family: system-ui, -apple-system, sans-serif; }
        .container { max-width: 1200px; margin: 0 auto; }
        header { background: linear-gradient(135deg, #667eea, #764ba2); color: #fff; padding: 2rem; border-radius: .5rem; margin-bottom: 1.5rem; }
        header h1 { margin: 0 0 .35rem; font-size: 1.8rem; }
        header p { margin: 0; opacity: .9; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem; }
        .card { background: #fff; border-radius: .5rem; padding: 1.5rem; box-shadow: 0 2px 8px #0001; margin-bottom: 1.5rem; }
        .card h2 { margin: 0 0 1rem; font-size: 1.2rem; border-bottom: 2px solid #667eea; padding-bottom: .5rem; }
        .card h3 { margin: 1rem 0 .5rem; font-size: 1rem; color: #667eea; }
        label { display: block; margin-bottom: .5rem; font-weight: 500; }
        input, select, textarea { width: 100%; padding: .65rem; border: 1px solid #ddd; border-radius: .3rem; font: inherit; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px #667eea1a; }
        button { padding: .7rem 1.2rem; border: 0; border-radius: .3rem; background: #667eea; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { background: #5568d3; }
        button.danger { background: #dc3545; }
        button.secondary { background: #6c757d; }
        button.small { padding: .5rem .9rem; font-size: .9rem; }
        .flow-selector { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .flow-button { display: block; padding: 1rem; border: 2px solid #ddd; border-radius: .4rem; background: #fff; color: #222; text-align: center; text-decoration: none; font-weight: 600; }
        .flow-button:hover { border-color: #667eea; background: #f0f4ff; }
        .flow-button.active { border-color: #667eea; background: #667eea; color: #fff; }
        .flow-button small { display: block; margin-top: .35rem; font-weight: 400; opacity: .75; }
        .message, .alert { padding: 1rem; border-radius: .3rem; border-left: 4px solid; margin-bottom: 1rem; }
        .message { display: none; }
        .message.visible { display: block; }
        .sucesso { background: #d4edda; color: #155724; border-color: #28a745; }
        .erro { background: #f8d7da; color: #721c24; border-color: #f5c6cb; }
        .alert-info { background: #e3f2fd; color: #1565c0; border-color: #2196f3; }
        .info-box { background: #e3f2fd; color: #1565c0; border-left: 4px solid #2196f3; padding: 1rem; border-radius: .3rem; margin-bottom: 1rem; }
        .info-box ol { margin: .5rem 0 0 1.5rem; }
        .token-display { background: #f5f5f5; padding: 1rem; border-radius: .3rem; font-family: monospace; font-size: .85rem; overflow-wrap: anywhere; max-height: 160px; overflow: auto; }
        .user-card { background: linear-gradient(135deg, #667eea, #764ba2); color: #fff; padding: 1.5rem; border-radius: .5rem; margin-bottom: 1.5rem; }
        .user-card h2 { color: #fff; border-color: #ffffff55; }
        .user-info { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; }
        .user-info-item { background: #ffffff1f; padding: 1rem; border-radius: .3rem; }
        .user-info-item code { display: block; margin-top: .35rem; overflow-wrap: anywhere; }
        .credentials { width: 100%; border-collapse: collapse; font-size: .9rem; }
        .credentials td { padding: .5rem; border-bottom: 1px solid #eee; }
        .credentials code { background: #f5f5f5; padding: .2rem .4rem; border-radius: .2rem; }
        .actions { display: flex; flex-direction: column; gap: 1rem; }
        .muted { color: #666; font-size: .85rem; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; }
        @media (max-width: 640px) { body { padding: .75rem; } .flow-selector { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="container">
    <header>
        <h1>🔐 <?= escape($title) ?></h1>
        <p>Teste dos fluxos OAuth2 / OpenID Connect com o servidor local</p>
    </header>
    <?= $content ?>
</div>
</body>
</html>
