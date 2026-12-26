<?php
$value = max(1, min(5, (int) ($props['value'] ?? 3)));
$name = (string) ($props['name'] ?? 'priority');
$label = (string) ($props['label'] ?? 'Priority');
$bind = (string) ($props['bind'] ?? '');
$labelText = \Omephy\Demo\TaskStore::priorityLabel($value);
?>

<omephy-priority-slider data-ignore-morph label="<?= $e($label) ?>" value="<?= $value ?>"<?php if ($bind !== ''): ?> data-attr:value="<?= $e('$' . $bind) ?>"<?php endif; ?>>
    <label class="slider-label">
        <?= $e($label) ?>:
        <output><?= $e($labelText) ?> (<?= $value ?>)</output>
    </label>
    <input
        type="range"
        min="1"
        max="5"
        step="1"
        value="<?= $value ?>"
        name="<?= $e($name) ?>"
        aria-label="<?= $e($label) ?>"
        <?php if ($bind !== ''): ?>data-bind="<?= $e($bind) ?>"<?php endif; ?>
    >
</omephy-priority-slider>
