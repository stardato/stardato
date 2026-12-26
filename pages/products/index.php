<?php
$setTitle('Products — Omephy SPA');

$products = [
    ['id' => 1, 'name' => 'Hypermedia Core Engine', 'price' => '$0 (MIT)'],
    ['id' => 2, 'name' => 'Datastar SSE Adapter', 'price' => '$0 (MIT)'],
    ['id' => 3, 'name' => 'Web Component Island', 'price' => '$0 (MIT)'],
];
?>

<h1>Products (File-Based Routing)</h1>
<p>Example of a static route <code>pages/products/index.php</code> linking to dynamic routes <code>pages/products/[id].php</code>.</p>

<div class="grid">
    <?php foreach ($products as $p): ?>
        <?= $component('ui/card', ['title' => $p['name']], function () use ($p, $url, $e) { ?>
            <p>License / Cost: <strong><?= $e($p['price']) ?></strong></p>
            <a class="btn btn-primary" href="<?= $e($url('/products/' . $p['id'])) ?>">
                View details #<?= $e($p['id']) ?>
            </a>
        <?php }) ?>
    <?php endforeach; ?>
</div>
