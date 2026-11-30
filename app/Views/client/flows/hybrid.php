<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var \App\Client\Config\ClientConfig $config */
/** @var array{state: string, nonce: string, verifier: string, challenge: string}|null $hybrid */
?>
<div class="card">
    <h2>🔀 Hybrid Flow (OIDC Core 1.0)</h2>
    <div class="info-box">
        <strong>Como funciona:</strong> o authorization endpoint devolve <code>code</code> na query e tokens no fragment. O code é trocado no token endpoint pelo cliente.
    </div>
    <form method="GET" action="<?= escape($config->endpoint('authorize')) ?>">
        <input type="hidden" name="action" value="authorize">
        <input type="hidden" name="client_id" value="<?= escape($config->clientId) ?>">
        <input type="hidden" name="redirect_uri" value="<?= escape($config->redirectUri()) ?>">
        <input type="hidden" name="state" value="<?= escape($hybrid['state'] ?? '') ?>">
        <input type="hidden" name="nonce" value="<?= escape($hybrid['nonce'] ?? '') ?>">
        <input type="hidden" name="code_challenge" value="<?= escape($hybrid['challenge'] ?? '') ?>">
        <input type="hidden" name="code_challenge_method" value="S256">
        <label>Response Type:
            <select name="response_type">
                <option value="code token">code token</option>
                <option value="code id_token">code id_token</option>
                <option value="code id_token token">code id_token token</option>
            </select>
        </label>
        <label>Scope: <input type="text" name="scope" value="openid profile" required></label>
        <label>Response Mode (opcional):
            <select name="response_mode">
                <option value="">Padrão (code na query + tokens no fragment)</option>
                <option value="fragment">Tudo no fragment</option>
                <option value="query">Tudo na query</option>
            </select>
        </label>
        <p class="muted">PKCE S256 habilitado: verifier mantido na sessão do cliente.</p>
        <button type="submit">🚀 Iniciar Hybrid Flow</button>
    </form>
</div>
