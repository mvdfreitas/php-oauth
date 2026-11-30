<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var string $authorizeUrl */
/** @var \App\Client\ValueObjects\ClientMessage|null $flash */
/** @var array<string, mixed> $tokenData */
/** @var array<string, mixed> $userData */
?>
<?php if ($flash !== null): ?>
    <div class="message visible <?= escape($flash->type) ?>"><?= escape($flash->message) ?></div>
<?php endif; ?>

<?php if ($userData !== []): ?>
    <div class="card">
        <h2>Bem-vindo! ✨</h2>
        <p><strong>Usuário:</strong> <code><?= escape($userData['sub'] ?? '') ?></code></p>
        <p><strong>Nome:</strong> <?= escape($userData['name'] ?? '') ?></p>
        <p><strong>Email:</strong> <?= escape($userData['email'] ?? '') ?></p>
        <p class="muted">Token: <?= escape((string) ($tokenData['token_type'] ?? 'Bearer')) ?> · expira em <?= escape($tokenData['expires_in'] ?? '?') ?>s</p>
        <p><a href="?logout=1" class="flow-button" style="display:inline-block;padding:.7rem 1rem">🚪 Logout</a></p>
    </div>
    <div class="card">
        <h2>Dados Completos</h2>
        <div class="token-display"><?= escape((string) json_encode($userData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></div>
    </div>
<?php else: ?>
    <div class="card">
        <h2>Cliente OAuth2 Simples</h2>
        <div class="info-box">
            <p>Este cliente demonstra o fluxo Authorization Code com validação de <code>state</code>, troca do code por token e consulta ao endpoint <code>userinfo</code>.</p>
        </div>
        <p><a href="<?= escape($authorizeUrl) ?>" class="flow-button" style="display:inline-block;padding:1rem">🔐 Login com OAuth2</a></p>
    </div>
<?php endif; ?>
