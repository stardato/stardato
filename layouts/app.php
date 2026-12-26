<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="omephy-base" content="<?= $e($basePath) ?>">
    <title><?= $e($title ?? 'Omephy App') ?></title>
    <link rel="stylesheet" href="<?= $e($url('/assets/app.css')) ?>">
    <script type="module" src="https://cdn.jsdelivr.net/gh/starfederation/datastar@v1.0.5/bundles/datastar.js"></script>
    <script type="module" src="<?= $e($url('/assets/omephy-props.js')) ?>"></script>
    <script type="module" src="<?= $e($url('/assets/omephy-pad.js')) ?>"></script>
    <script type="module" src="<?= $e($url('/assets/omephy-priority-slider.js')) ?>"></script>
    <script type="module" src="<?= $e($url('/assets/navigation.js')) ?>"></script>
</head>
<body>
    <div id="omephy-app">
        <aside class="site-sidebar">
            <?= $component('navigation/navbar') ?>
        </aside>

        <div class="app-main">
            <main id="omephy-page">
                <?= $slot ?>
            </main>

            <footer class="site-footer">
                <p>Omephy Hypermedia SPA Prototype · PHP + Datastar + Native Web Components</p>
            </footer>
        </div>
    </div>
</body>
</html>
