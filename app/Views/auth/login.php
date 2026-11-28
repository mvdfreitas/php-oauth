<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var array<string, scalar|null> $fields */
/** @var string|null $error */
/** @var \App\Core\View $view */
?>
<p class="muted">Entre com suas credenciais para continuar a autorização.</p>

<?php if ($error !== null): ?>
    <p class="error"><?= escape($error) ?></p>
<?php endif; ?>

<form method="post" action="/authorize">
    <?= $view->partial('partials/hidden', ['fields' => $fields]) ?>
    <label>
        <span>Usuário</span>
        <input type="text" name="username" autocomplete="username" required>
    </label>
    <label>
        <span>Senha</span>
        <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <div class="actions">
        <button type="submit">Entrar</button>
    </div>
</form>
