<?php

declare(strict_types=1);

use function App\Helpers\escape;
?>
<div class="card">
    <h2>🛡️ SAML 2.0 Bearer Assertion (RFC 7522)</h2>
    <div class="info-box">
        <strong>Como funciona:</strong> uma assertion SAML assinada pelo IdP é usada como grant ou como autenticação do cliente. O servidor valida assinatura, emissor, audiência e janela de validade.
    </div>
    <form id="saml-form">
        <label>Modo de Uso:
            <select name="saml_mode">
                <option value="grant">Grant Type (assertion como credencial do usuário)</option>
                <option value="client_auth">Client Authentication (client_assertion)</option>
            </select>
        </label>
        <label>Client ID: <input type="text" name="client_id" value="cliente_saml"></label>
        <label>Scope: <input type="text" name="scope" value="openid profile"></label>
        <label>Grant Type (quando client_auth):
            <select name="grant_type">
                <option value="client_credentials">client_credentials</option>
                <option value="authorization_code">authorization_code</option>
            </select>
        </label>
        <label>SAML 2.0 Assertion (XML, Base64 ou Base64URL):
            <textarea name="assertion" rows="10" placeholder="Cole aqui uma assertion assinada..." required></textarea>
        </label>
        <button type="submit">🚀 Solicitar Token com SAML Assertion</button>
    </form>
    <div id="saml-result"></div>
</div>
<script>
document.getElementById('saml-form').addEventListener('submit', function (event) {
    event.preventDefault();
    var result = document.getElementById('saml-result');
    result.textContent = 'Consultando...';
    var data = new URLSearchParams(new FormData(event.target));
    data.append('saml_grant', '1');
    fetch(window.location.pathname, { method: 'POST', body: data })
        .then(function (response) { return response.json(); })
        .then(function (json) {
            result.innerHTML = json.error
                ? '<div class="message visible erro">✗ ' + escapeHtml(json.error_description || json.error) + '</div>'
                : '<div class="message visible sucesso">✓ Token obtido!</div><pre>' + escapeHtml(JSON.stringify(json, null, 2)) + '</pre>';
        })
        .catch(function (error) { result.textContent = 'Erro na requisição: ' + error.message; });
});

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function (character) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character];
    });
}
</script>
