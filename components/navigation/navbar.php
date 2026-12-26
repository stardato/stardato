<nav class="navbar">
    <a class="brand" href="<?= $e($url('/')) ?>">⚡ Omephy</a>
    <div class="nav-links">
        <a href="<?= $e($url('/')) ?>">Home</a>
        <a href="<?= $e($url('/tasks')) ?>">Tasks</a>
        <a href="<?= $e($url('/products')) ?>">Products</a>
        <a href="<?= $e($url('/about')) ?>">About</a>
        <a href="<?= $e($url('/settings')) ?>">Settings</a>
        <a href="<?= $e($url('/docs/getting-started')) ?>">Docs</a>
        <a href="<?= $e($url('/streaming')) ?>">Streaming</a>
    </div>
    <div class="nav-badge" title="This element lives in the persistent layout and is not destroyed when navigating">
        Persistent layout · loaded <span id="layout-boot-time"></span>
    </div>
</nav>
<script>
    (() => {
        const el = document.getElementById('layout-boot-time');
        if (el && !el.textContent) {
            el.textContent = new Date().toLocaleTimeString();
        }
    })();
</script>
