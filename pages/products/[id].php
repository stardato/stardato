<?php
$id = $params['id'] ?? '0';
$setTitle("Product #$id — Omephy SPA");
?>

<?= $component('ui/card', ['title' => "Product Details #$id"], function () use ($id, $url, $e) { ?>
    <p>Dynamic parameter resolved from <code>pages/products/[id].php</code>: <strong>id = <?= $e($id) ?></strong></p>
    <p>Try the browser's <strong>Back / Forward</strong> buttons to check <code>popstate</code>.</p>
    <a class="btn" href="<?= $e($url('/products')) ?>">← Back to products</a>
<?php }) ?>
