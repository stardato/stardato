<?php
$setTitle('About — Omephy SPA');
?>

<?= $component('ui/card', ['title' => 'About Omephy'], function () use ($url, $e) { ?>
    <p>Omephy is a prototype of a <strong>Hypermedia-first</strong> UI framework for building modern SPAs with:</p>
    <ul>
        <li><strong>PHP 8.3+:</strong> File-based router, persistent layouts, and components with props and slots.</li>
        <li><strong>Datastar:</strong> Reactive signals, declarative requests, and DOM morphing over SSE.</li>
        <li><strong>Native APIs:</strong> <code>History API</code> + <code>View Transitions API</code> in a minimal script.</li>
        <li><strong>Native Web Components:</strong> Isolated islands for complex interaction at 60 FPS.</li>
    </ul>
    <p><a class="btn" href="<?= $e($url('/products')) ?>">View the product catalog →</a></p>
<?php }) ?>
