<?php

declare(strict_types=1);

use App\Client\Config\ClientConfig;
use function App\Helpers\escape;

/** @var ClientConfig $config */
/** @var string $flow */
/** @var \App\Client\ValueObjects\ClientMessage|null $flash */
/** @var array<string, mixed> $tokenData */
/** @var string|null $accessToken */
/** @var string|null $flowUsed */
/** @var array<string, mixed> $userData */
/** @var array<string, mixed> $idTokenClaims */
/** @var string|null $idTokenError */
/** @var \App\Core\View $view */
?>
<div id="implicit-message" class="message"></div>

<?php if ($flash !== null): ?>
    <div class="message visible <?= escape($flash->type) ?>"><?= escape($flash->message) ?></div>
<?php endif; ?>

<?php if ($userData !== []): ?>
    <div class="user-card">
        <h2>✨ Bem-vindo, <?= escape($userData['name'] ?? $userData['sub'] ?? 'usuário') ?>!</h2>
        <div class="user-info">
            <?php foreach (['sub' => '👤 Usuário', 'email' => '📧 Email', 'phone_number' => '📱 Telefone', 'address' => '📍 Endereço'] as $key => $label): ?>
                <?php if (isset($userData[$key])): ?>
                    <div class="user-info-item"><strong><?= escape($label) ?></strong><code><?= escape($userData[$key]) ?></code></div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="grid">
        <div class="card">
            <h2>🔑 Token de Acesso</h2>
            <div class="info-box"><strong>Status:</strong> Ativo por <?= escape($tokenData['expires_in'] ?? '?') ?> segundos</div>
            <h3>Token:</h3>
            <div class="token-display"><?= escape($accessToken ?? '') ?></div>
            <h3>Detalhes:</h3>
            <div class="token-display">
                Type: <?= escape($tokenData['token_type'] ?? '') ?><br>
                Expires: <?= escape($tokenData['expires_in'] ?? '') ?>s<br>
                Scope: <?= escape($tokenData['scope'] ?? '') ?>
            </div>
            <?php if (isset($tokenData['refresh_token'])): ?>
                <h3>Refresh Token:</h3>
                <div class="token-display"><?= escape(substr((string) $tokenData['refresh_token'], 0, 32)) ?>...</div>
            <?php endif; ?>
            <h3>Flow usado:</h3>
            <div class="token-display"><?= escape($flowUsed ?? 'desconhecido') ?></div>
            <?php if ($idTokenClaims !== []): ?>
                <h3>ID Token (JWT validado ✅):</h3>
                <div class="token-display"><?= escape((string) json_encode($idTokenClaims, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></div>
            <?php elseif ($idTokenError !== null): ?>
                <h3>ID Token (inválido ❌):</h3>
                <div class="token-display"><?= escape($idTokenError) ?></div>
            <?php endif; ?>
        </div>
        <div class="card">
            <h2>⚙️ Ações</h2>
            <div class="actions">
                <?php if (isset($tokenData['refresh_token'])): ?>
                    <form method="POST"><input type="hidden" name="flow" value="<?= escape($flow) ?>">
                        <button type="submit" name="refresh_token" value="1">🔄 Renovar Token</button>
                    </form>
                    <p class="muted">Obter novo access_token usando refresh_token.</p>
                <?php endif; ?>
                <form method="POST"><input type="hidden" name="flow" value="<?= escape($flow) ?>">
                    <button type="submit" name="revoke_token" value="1" class="danger">🗑️ Revogar Token</button>
                </form>
                <p class="muted">Revoga o token no servidor (endpoint <code>revoke</code>).</p>
                <form method="GET">
                    <button type="submit" name="logout" value="1" class="danger">🚪 Fazer Logout</button>
                </form>
            </div>
        </div>
    </div>
    <div class="card">
        <h2>📊 Dados Completos (JSON)</h2>
        <div class="token-display"><?= escape((string) json_encode($userData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></div>
    </div>
<?php else: ?>
    <div class="alert alert-info"><strong>ℹ️ Escolha um método de autenticação:</strong> este cliente demonstra os principais grants OAuth2 e fluxos OIDC.</div>
    <nav class="flow-selector">
        <?php foreach ([
            'code' => '📝 Code Flow',
            'implicit' => '⚡ Implicit Flow',
            'password' => '🔐 Password Flow',
            'client' => '🔧 Client Flow',
            'device' => '📺 Device Flow',
            'jwt' => '🔑 JWT Bearer',
            'exchange' => '🔄 Token Exchange',
            'hybrid' => '🔀 Hybrid Flow',
            'saml' => '🛡️ SAML2 Bearer',
        ] as $key => $label): ?>
            <a href="?flow=<?= escape($key) ?>" class="flow-button <?= $flow === $key ? 'active' : '' ?>"><?= escape($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?= $view->partial('flows/' . $flow, ['config' => $config, 'flow' => $flow, 'hybrid' => $hybrid ?? null]) ?>

    <div class="grid">
        <div class="card">
            <h2>📋 Credenciais de Teste</h2>
            <table class="credentials">
                <tr><td><strong>Usuário 1:</strong></td><td><code>usuario1</code> / <code>senha123</code> (MFA/TOTP)</td></tr>
                <tr><td><strong>Usuário 2:</strong></td><td><code>usuario2</code> / <code>senha456</code></td></tr>
                <tr><td><strong>Client ID:</strong></td><td><code><?= escape($config->clientId) ?></code></td></tr>
            </table>
            <p class="muted">O client secret permanece apenas no servidor do cliente.</p>
        </div>
        <div class="card">
            <h2>🔗 Links Úteis</h2>
            <p><a href="<?= escape($config->endpoint('debug')) ?>" target="_blank" rel="noopener">🐛 Página de Debug do Servidor</a></p>
            <p><a href="<?= escape($config->endpoint('well-known')) ?>" target="_blank" rel="noopener">📄 OpenID Configuration</a></p>
            <p class="muted"><strong>Server:</strong> <?= escape($config->serverUrl) ?><br><strong>Client:</strong> <?= escape($config->clientUrl) ?></p>
        </div>
    </div>
<?php endif; ?>

<script>
(function () {
    var hash = window.location.hash;
    if (!hash || hash.length < 2) return;

    var params = new URLSearchParams(hash.substring(1));
    var accessToken = params.get('access_token');
    var idToken = params.get('id_token');
    if (!accessToken && !idToken) return;

    if (window.history && window.history.replaceState) {
        window.history.replaceState(null, document.title, window.location.pathname + window.location.search);
    }

    var expectedState = <?= json_encode($expectedState ?? null) ?>;
    var state = params.get('state') || '';
    var message = document.getElementById('implicit-message');

    if (!expectedState || state !== expectedState) {
        if (message) {
            message.className = 'message visible erro';
            message.textContent = 'State mismatch - possível ataque CSRF! Fluxo abortado.';
        }
        return;
    }

    var form = document.createElement('form');
    form.method = 'POST';
    form.action = window.location.pathname + window.location.search;
    form.style.display = 'none';

    function addField(name, value) {
        if (value === null || value === undefined) return;
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }

    addField('implicit_callback', '1');
    addField('access_token', accessToken);
    addField('id_token', idToken);
    addField('token_type', params.get('token_type'));
    addField('expires_in', params.get('expires_in'));
    addField('scope', params.get('scope'));
    addField('state', state);

    document.body.appendChild(form);
    form.submit();
})();
</script>
