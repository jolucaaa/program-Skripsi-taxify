<?php
// Prefer existing role-specific session cookies to avoid creating a default PHPSESSID
if (session_status() === PHP_SESSION_NONE) {
    // If the instansi session cookie exists, use that session namespace
    if (!empty($_COOKIE['taxify_instansi'])) {
        session_name('taxify_instansi');
    } elseif (!empty($_COOKIE['taxify_wp'])) {
        session_name('taxify_wp');
    }
    session_start();
}
?>
<header class="navbar">
    <div class="logo">
        <a class="logo-link" href="index.php" aria-label="Taxify">
            <img class="logo-img" src="assets/images/taxify_logo.png" alt="Taxify" onerror="this.style.display='none'">
        </a>
    </div>
    <div class="nav-actions">
        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'Instansi'): ?>
            <a href="dashboard_instansi.php">Dashboard Instansi</a>
            <a href="verifikasi_akun_wp.php">Verifikasi WP</a>
            <a href="logout.php">Logout</a>
        <?php elseif (isset($_SESSION['role']) && $_SESSION['role'] === 'Wajib Pajak'): ?>
            <a href="dashboard_wajib_pajak.php">Dashboard</a>
            <a href="notifikasi_wajib_pajak.php">Notifikasi</a>
            <a href="logout.php">Logout</a>
        <?php else: ?>
            <a href="login.php">Login</a>
            <a href="register_wajib_pajak.php">Register</a>
        <?php endif; ?>
    </div>
</header>
