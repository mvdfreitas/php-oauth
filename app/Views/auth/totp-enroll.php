<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var array<string, scalar|null> $fields */
/** @var string $secret */
/** @var string $otpauthUri */
/** @var string|null $error */
/** @var \App\Core\View $view */
?>
<p class="muted">Configure o autenticador com o segredo abaixo e confirme um código gerado.</p>

<p><strong>Segredo:</strong> <code><?= escape($secret) ?></code></p>
<p class="muted">URI para aplicativos compatíveis:</p>
<p><code><?= escape($otpauthUri) ?></code></p>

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
        <button type="submit">Confirmar inscrição</button>
    </div>
</form>
