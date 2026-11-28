<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var string $userCode */
/** @var string|null $error */
/** @var \App\Core\View $view */
?>
<p class="muted">Informe o código exibido no dispositivo e suas credenciais para autorizar o acesso.</p>

<?php if ($error !== null): ?>
    <p class="error"><?= escape($error) ?></p>
<?php endif; ?>

<form method="post" action="/device">
    <label>
        <span>Código do dispositivo</span>
        <input type="text" name="user_code" value="<?= escape($userCode) ?>" required>
    </label>
    <label>
        <span>Usuário</span>
        <input type="text" name="username" autocomplete="username" required>
    </label>
    <label>
        <span>Senha</span>
        <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <input type="hidden" name="consent" value="1">
    <div class="actions">
        <button type="submit">Autorizar dispositivo</button>
    </div>
</form>
