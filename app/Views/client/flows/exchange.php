<?php

declare(strict_types=1);

use function App\Helpers\escape;
?>
<div class="card">
    <h2>🔄 Token Exchange (RFC 8693)</h2>
    <div class="info-box">
        <strong>Como funciona:</strong> apresente um access_token ou refresh_token como <code>subject_token</code> e receba um novo token, possivelmente com escopo menor.
    </div>
    <form id="exchange-form">
        <label>Subject Token: <textarea name="subject_token" rows="2" placeholder="Cole aqui o token obtido em outro fluxo" required></textarea></label>
        <label>Subject Token Type:
            <select name="subject_token_type">
                <option value="urn:ietf:params:oauth:token-type:access_token">access_token</option>
                <option value="urn:ietf:params:oauth:token-type:refresh_token">refresh_token</option>
            </select>
        </label>
        <label>Scope (opcional): <input type="text" name="scope" placeholder="openid"></label>
        <label>Audience (opcional): <input type="text" name="audience" placeholder="<?= escape($config->serverUrl) ?>/api"></label>
        <label>Actor Token (opcional): <textarea name="actor_token" rows="2"></textarea></label>
        <button type="submit">🔄 Solicitar Token Exchange</button>
    </form>
    <div id="exchange-result"></div>
</div>
<script>
document.getElementById('exchange-form').addEventListener('submit', function (event) {
    event.preventDefault();
    var result = document.getElementById('exchange-result');
    result.textContent = 'Consultando...';
    var data = new URLSearchParams(new FormData(event.target));
    data.append('exchange_grant', '1');
    fetch(window.location.pathname, { method: 'POST', body: data })
        .then(function (response) { return response.json(); })
        .then(function (json) {
            result.innerHTML = json.error
                ? '<div class="message visible erro">✗ ' + escapeHtml(json.error_description || json.error) + '</div>'
                : '<pre>' + escapeHtml(JSON.stringify(json, null, 2)) + '</pre>';
        })
        .catch(function (error) { result.textContent = 'Erro na requisição: ' + error.message; });
});

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function (character) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character];
    });
}
</script>
