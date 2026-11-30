<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var \App\Client\Config\ClientConfig $config */
?>
<div class="card">
    <h2>📝 Authorization Code Flow (Recomendado)</h2>
    <div class="info-box">
        <strong>Como funciona:</strong>
        <ol>
            <li>Você clica em "Login"</li>
            <li>É redirecionado para o servidor OAuth2 e faz login</li>
            <li>Concede permissões (consentimento)</li>
            <li>O backend troca o code por access_token usando PKCE</li>
        </ol>
    </div>
    <form method="GET">
        <input type="hidden" name="flow" value="code">
        <label><input type="checkbox" name="use_nonce" value="1" checked> Usar NONCE (OpenID Connect)</label>
        <label><input type="checkbox" name="use_state" value="1" checked> Usar STATE (proteção CSRF)</label>
        <label><input type="checkbox" name="ask_consent" value="1" checked> Pedir consentimento</label>
        <label><input type="checkbox" name="prompt_none" value="1"> prompt=none (exige consentimento prévio)</label>
        <button type="submit" name="auth_code" value="1">🔐 Fazer Login com Authorization Code</button>
    </form>
</div>
