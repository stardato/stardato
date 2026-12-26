<?php
$setTitle('Settings — Omephy Workspace');
?>

<section class="page-hero">
    <h1>Settings & preferences</h1>
    <p>This view demonstrates the persistence of the <code>#omephy-app</code> shell: navigate away and back with Back/Forward; the sidebar and its boot time are not reset.</p>
</section>

<div class="grid">
    <?= $component('ui/card', ['title' => 'Interface theme (local signal)'], function () use ($url, $e) { ?>
        <div data-signals="{theme: 'light'}">
            <p>Current theme: <strong data-text="$theme"></strong></p>
            <div class="actions">
                <button class="btn" type="button" data-on:click="$theme = 'light'; document.documentElement.dataset.theme = 'light'">Light theme</button>
                <button class="btn" type="button" data-on:click="$theme = 'dark'; document.documentElement.dataset.theme = 'dark'">Dark theme</button>
            </div>
            <p class="task-meta">The change is applied to the persistent document without reloading the page or losing navigation state.</p>
        </div>
    <?php }) ?>

    <?= $component('ui/card', ['title' => 'About this demo'], function () use ($url, $e) { ?>
        <p>Reference workspace built only with PHP, Datastar, native browser APIs, and Web Components. No Node.js in production and no database in the core.</p>
        <div class="actions">
            <a class="btn btn-primary" href="<?= $e($url('/tasks')) ?>">Open the task board</a>
            <a class="btn" href="<?= $e($url('/')) ?>">Back to overview</a>
        </div>
    <?php }) ?>
</div>
