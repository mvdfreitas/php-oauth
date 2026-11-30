<?php

declare(strict_types=1);

use function App\Helpers\escape;
?>
<div class="card">
    <h2>⚡ Implicit Flow (para SPAs)</h2>
    <div class="info-box">
        <strong>Como funciona:</strong> o token é retornado no fragment da URL; o JavaScript desta página o reenvia ao cliente para validar o state.
    </div>
    <form method="GET">
        <input type="hidden" name="flow" value="implicit">
        <label><input type="checkbox" name="use_nonce" value="1" checked> Usar NONCE e id_token assinado (<code>id_token token</code>)</label>
        <button type="submit" name="implicit_auth" value="1">⚡ Fazer Login com Implicit Flow</button>
    </form>
</div>
