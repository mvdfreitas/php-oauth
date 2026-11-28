<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var array<string, scalar|null> $fields */
/** @var string|null $error */
/** @var \App\Core\View $view */
?>
<p class="muted">Digite o código de 6 dígitos do seu aplicativo autenticador.</p>

<?php if ($error !== null): ?>
    <p class="error"><?= escape($error) ?></p>
<?php endif; ?>

<form method="post" action="/authorize">
    <?= $view->partial('partials/hidden', ['fields' => $fields]) ?>
    <label>
        <span>Código TOTP</span>
        <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
    </label>
    <div class="actions">
        <button type="submit">Verificar</button>
    </div>
</form>
