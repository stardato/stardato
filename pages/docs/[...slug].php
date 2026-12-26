<?php
$slug = (string) ($params['slug'] ?? '');
$setTitle('Docs: ' . $slug . ' — Omephy Workspace');
?>

<article class="card">
    <h1>Documentation: <?= $e($slug) ?></h1>
    <p>
        Catch-all route <code>pages/docs/[...slug].php</code>: the <code>slug</code>
        parameter receives <strong><?= $e($slug) ?></strong> (it supports deep paths). This view is wrapped
        by the nested layout <code>pages/docs/_layout.php</code>, which persists while navigating between
        documents as long as the <code>#omephy-app</code> shell is not reset.
    </p>
</article>
