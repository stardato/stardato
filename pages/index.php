<?php
$setTitle('Home — Omephy SPA');

$store = new \Omephy\Demo\TaskStore();
$counts = $store->counts();
$percent = $counts['total'] > 0 ? (int) round($counts['completed'] * 100 / $counts['total']) : 0;

$recent = $store->all();
usort($recent, static fn(array $a, array $b): int => strcmp($b['updated_at'], $a['updated_at']));
$recent = array_slice($recent, 0, 3);
?>

<section class="page-hero">
    <h1>Omephy Hypermedia SPA</h1>
    <p>Navigate between pages without reloading the document. Watch the boot time in the sidebar: <strong>the persistent layout is not destroyed</strong>.</p>
</section>

<section class="metrics" aria-label="Workspace summary">
    <div class="metric card">
        <span class="metric-value"><?= $counts['total'] ?></span>
        <span class="metric-label">Total tasks</span>
    </div>
    <div class="metric card">
        <span class="metric-value"><?= $counts['pending'] ?></span>
        <span class="metric-label">Pending</span>
    </div>
    <div class="metric card">
        <span class="metric-value"><?= $counts['completed'] ?></span>
        <span class="metric-label">Completed</span>
    </div>
    <div class="metric card">
        <span class="metric-value"><?= $percent ?>%</span>
        <span class="metric-label">Progress</span>
    </div>
</section>

<div class="grid">
    <?= $component('ui/card', ['title' => 'Recent activity'], function () use ($recent, $url, $e) { ?>
        <?php if ($recent === []): ?>
            <p>No activity yet. <a href="<?= $e($url('/tasks')) ?>">Create the first task</a>.</p>
        <?php else: ?>
            <ul class="recent-list">
                <?php foreach ($recent as $task): ?>
                    <li>
                        <a href="<?= $e($url('/tasks/' . $task['id'])) ?>"><?= $e($task['title']) ?></a>
                        <span class="badge badge-status-<?= $e($task['status']) ?>"><?= $task['status'] === 'completed' ? 'Completed' : 'Pending' ?></span>
                        <small><?= $e($task['updated_at']) ?></small>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="actions">
            <a class="btn btn-primary" href="<?= $e($url('/tasks')) ?>">Open the task board</a>
            <a class="btn" href="<?= $e($url('/settings')) ?>">Settings</a>
        </div>
    <?php }) ?>

    <?= $component('ui/card', ['title' => '1. Local reactivity + SSE (Datastar)'], function () use ($url, $e) { ?>
        <div data-signals="{ count: 0, note: 'Hello Omephy' }">
            <p>Local signal <code>$count</code>: <strong data-text="$count"></strong></p>
            <div class="actions">
                <button class="btn" data-on:click="$count++">+1 Local (no server)</button>
                <button class="btn btn-primary" data-on:click="@get('<?= $e($url('/api/server-ping')) ?>')">
                    Query the PHP server (SSE)
                </button>
            </div>
            <div id="server-output" class="server-box">
                Waiting for a PHP server response...
            </div>
        </div>
    <?php }) ?>

    <?= $component('ui/card', ['title' => '2. Isolated native Web Component'], function () use ($jsonData) { ?>
        <p>This Custom Element keeps its internal state (drawing/local notes) even when Datastar updates the server block above. Its initial state arrives via the Phase 4 JSON bridge:</p>
        <?= $jsonData('pad-home-data', ['label' => 'Local state 60 FPS', 'note' => 'Seed note from PHP (JSON)']) ?>
        <div data-signals="{padNote: ''}" data-on:pad-change="$padNote = evt.detail.note">
            <omephy-pad data-ignore-morph data-props="pad-home-data" label="Local state 60 FPS"></omephy-pad>
            <p>Note received via <code>pad-change</code>: <strong data-text="$padNote"></strong></p>
        </div>
    <?php }) ?>
</div>
