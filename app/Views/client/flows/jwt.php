<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var \App\Client\Config\ClientConfig $config */
?>
<div class="card">
    <h2>🔑 JWT Bearer Assertion (RFC 7523)</h2>
    <div class="info-box">
        <strong>Como funciona:</strong> o cliente assina um JWT com HS256 no servidor e o envia como <code>assertion</code>. O segredo nunca é exposto ao navegador.
    </div>
    <form id="jwt-form">
        <label>Issuer (iss): <input type="text" name="jwt_iss" value="<?= escape($config->clientId) ?>"></label>
        <label>Subject (sub): <input type="text" name="jwt_sub" value="usuario1"></label>
        <label>Audience (aud): <input type="text" name="jwt_aud" value="<?= escape($config->endpoint('token')) ?>"></label>
        <label>Scope: <input type="text" name="jwt_scope" value="openid profile email"></label>
        <label>Expiração (segundos): <input type="number" name="jwt_exp_seconds" value="300" min="60" max="3600"></label>
        <button type="submit">Gerar JWT e Solicitar Token</button>
    </form>
    <div id="jwt-result"></div>
</div>
<script>
document.getElementById('jwt-form').addEventListener('submit', function (event) {
    event.preventDefault();
    var result = document.getElementById('jwt-result');
    result.textContent = 'Consultando...';
    var data = new URLSearchParams(new FormData(event.target));
    data.append('jwt_grant', '1');
    fetch(window.location.pathname, { method: 'POST', body: data })
        .then(function (response) { return response.json(); })
        .then(function (json) {
            result.innerHTML = json.access_token
                ? '<div class="message visible sucesso">✓ Token obtido com sucesso!</div><pre>' + escapeHtml(JSON.stringify(json, null, 2)) + '</pre>'
                : '<div class="message visible erro">✗ ' + escapeHtml(json.error_description || json.error || 'erro') + '</div>';
        })
        .catch(function (error) { result.textContent = 'Erro na requisição: ' + error.message; });
});

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function (character) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character];
    });
}
</script>
