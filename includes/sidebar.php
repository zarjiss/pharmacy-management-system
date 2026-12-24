<?php
declare(strict_types=1);

if (basename($_SERVER['PHP_SELF']) === 'sidebar.php') {
    header('Location: ../login.php');
    exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);
$adminName   = $_SESSION['admin_username'] ?? 'Admin';
?>
<aside class="sidebar no-print" id="appSidebar">
    <div class="sidebar-brand">
        <div class="sidebar-logo" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 5v14M5 12h14"/>
            </svg>
        </div>
        <div class="sidebar-title">
            <span><?= e(PHARMACY_NAME) ?></span>
            <small>Pharmacy POS &amp; Inventory</small>
        </div>
    </div>

    <nav class="sidebar-nav" aria-label="Primary Navigation">
        <a href="dashboard.php" class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/>
            </svg>
            <span>Dashboard</span>
        </a>

        <a href="medicines.php" class="nav-link <?= $currentPage === 'medicines.php' ? 'active' : '' ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"/><path d="m8.5 8.5 7 7"/>
            </svg>
            <span>Medicines Inventory</span>
        </a>

        <a href="pos.php" class="nav-link <?= $currentPage === 'pos.php' ? 'active' : '' ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>
            </svg>
            <span>Point of Sale (POS)</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="admin-badge">
            <div class="admin-avatar"><?= e(strtoupper(substr($adminName, 0, 1))) ?></div>
            <div class="admin-meta">
                <strong><?= e($adminName) ?></strong>
                <span>Administrator</span>
            </div>
        </div>
        <a href="logout.php" class="btn-logout">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            <span>Sign Out</span>
        </a>
    </div>
</aside>

<div class="sidebar-overlay no-print" id="sidebarOverlay"></div>

<script>
(function () {
    const sidebar = document.getElementById('appSidebar');
    const overlay = document.getElementById('sidebarOverlay');

    window.toggleMobileSidebar = function () {
        if (!sidebar || !overlay) return;
        sidebar.classList.toggle('open');
        overlay.classList.toggle('open');
    };

    if (overlay) {
        overlay.addEventListener('click', window.toggleMobileSidebar);
    }
})();
</script>
