<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var array<string, scalar|null> $fields */
/** @var string $clientName */
/** @var list<string> $scopes */
/** @var \App\Core\View $view */
?>
<p><strong><?= escape($clientName) ?></strong> solicita acesso à sua conta.</p>

<?php if ($scopes !== []): ?>
    <p class="muted">Escopos solicitados:</p>
    <ul>
        <?php foreach ($scopes as $scope): ?>
            <li><code><?= escape($scope) ?></code></li>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
    <p class="muted">Nenhum escopo específico foi solicitado.</p>
<?php endif; ?>

<form method="post" action="/authorize">
    <?= $view->partial('partials/hidden', ['fields' => $fields]) ?>
    <div class="actions">
        <button type="submit" name="consent" value="1">Aprovar</button>
        <button type="submit" name="consent" value="0">Negar</button>
    </div>
</form>
