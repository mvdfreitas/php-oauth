<?php

declare(strict_types=1);

use function App\Helpers\escape;
?>
<div class="card">
    <h2>🔧 Client Credentials Flow (Backend)</h2>
    <div class="info-box"><strong>Como funciona:</strong> autenticação direta entre aplicações, sem usuário final.</div>
    <form method="POST">
        <input type="hidden" name="client_flow" value="1">
        <button type="submit">🔧 Autenticar como Cliente</button>
    </form>
</div>
