<?php
$setTitle('Streaming — Omephy Workspace');
?>

<section class="page-hero">
    <h1>Streaming SSR (Suspense-like)</h1>
    <p>The shell of this page arrives instantly; each deferred region is patched over SSE when its producer finishes. On a direct document load they are resolved inline before responding.</p>
</section>

<div class="grid">
    <?= $component('ui/card', ['title' => 'Fast block (~300 ms)'], function () use ($defer, $e) { ?>
        <?= $defer('stream-fast', static function () {
            usleep(300_000);

            return '<div id="stream-fast" class="server-box updated">Fast block resolved after ~300 ms.</div>';
        }, '<div id="stream-fast" class="server-box">Resolving fast block…</div>') ?>
    <?php }) ?>

    <?= $component('ui/card', ['title' => 'Slow block (~900 ms)'], function () use ($defer, $e) { ?>
        <?= $defer('stream-slow', static function () {
            usleep(900_000);

            return '<div id="stream-slow" class="server-box updated">Slow block resolved after ~900 ms.</div>';
        }, '<div id="stream-slow" class="server-box">Resolving slow block…</div>') ?>
    <?php }) ?>
</div>
