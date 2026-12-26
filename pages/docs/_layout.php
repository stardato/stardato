<div class="docs-layout" data-docs-layout>
    <nav class="docs-nav" aria-label="Documentation">
        <a href="<?= $e($url('/docs/getting-started')) ?>">Getting started</a>
        <a href="<?= $e($url('/docs/api-reference')) ?>">API reference</a>
    </nav>
    <div class="docs-body">
        <?= $slot ?>
    </div>
</div>
