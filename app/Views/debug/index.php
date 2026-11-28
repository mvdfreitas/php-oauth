<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var array<string, mixed> $data */
$json = json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
<p class="muted">Estado atual do servidor OAuth2. Nenhum segredo ou token é exibido.</p>
<pre><?= escape($json) ?></pre>
