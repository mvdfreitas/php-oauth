<?php

declare(strict_types=1);

use function App\Helpers\escape;

/** @var array<string, scalar|null> $fields */
foreach ($fields as $name => $value):
    if ($value === null || $value === '') {
        continue;
    }
    ?>
    <input type="hidden" name="<?= escape($name) ?>" value="<?= escape($value) ?>">
<?php endforeach; ?>
