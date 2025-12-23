<?php
// Instansi pages use a dedicated session name to avoid clashing with Wajib Pajak sessions
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

// Cek apakah pengguna sudah login dan memiliki peran 'Instansi'
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header("Location: login_instansi.php");
    exit();
}

$username = $_SESSION['username'];

// Ambil data wajib pajak
$sql_wajib_pajak = "SELECT * FROM Wajib_Pajak";
$result_wajib_pajak = $conn->query($sql_wajib_pajak);

// Hitung total wajib pajak
$total_wajib_pajak = 0;
if ($result_wajib_pajak) {
    $total_wajib_pajak = $result_wajib_pajak->num_rows;
}

// Hitung total objek pajak
$sql_objek_pajak = "SELECT COUNT(*) as total FROM Objek_Pajak";
$result_objek_count = $conn->query($sql_objek_pajak);
$total_objek_pajak = 0;
if ($result_objek_count && $result_objek_count->num_rows > 0) {
    $row_objek = $result_objek_count->fetch_assoc();
    $total_objek_pajak = (int)$row_objek['total'];
}

// Hitung total tagihan nominal
$sql_tagihan_sum = "SELECT SUM(jumlah_pajak) as total FROM Tagihan_Pajak";
$result_tagihan_sum = $conn->query($sql_tagihan_sum);
$total_tagihan_nominal = 0;
if ($result_tagihan_sum && $result_tagihan_sum->num_rows > 0) {
    $row_tagihan = $result_tagihan_sum->fetch_assoc();
    $total_tagihan_nominal = (float)($row_tagihan['total'] ?? 0);
}

// Hitung tagihan belum lunas
$sql_belum_lunas = "SELECT COUNT(*) as total FROM Tagihan_Pajak WHERE status_pembayaran != 'Lunas' OR status_pembayaran IS NULL";
$result_belum_lunas = $conn->query($sql_belum_lunas);
$belum_lunas_count = 0;
if ($result_belum_lunas && $result_belum_lunas->num_rows > 0) {
    $row_belum = $result_belum_lunas->fetch_assoc();
    $belum_lunas_count = (int)$row_belum['total'];
}

// Hitung total pembayaran nominal
$sql_pembayaran_sum = "SELECT SUM(jumlah_bayar) as total FROM pembayaran_pajak";
$result_pembayaran_sum = $conn->query($sql_pembayaran_sum);
$total_pembayaran_nominal = 0;
if ($result_pembayaran_sum && $result_pembayaran_sum->num_rows > 0) {
    $row_pembayaran = $result_pembayaran_sum->fetch_assoc();
    $total_pembayaran_nominal = (float)($row_pembayaran['total'] ?? 0);
}

// Hitung keluhan pending
$sql_keluhan = "SELECT COUNT(*) as total FROM Keluhan WHERE status_keluhan != 'Selesai' OR status_keluhan IS NULL";
$result_keluhan_count = $conn->query($sql_keluhan);
$keluhan_pending = 0;
if ($result_keluhan_count && $result_keluhan_count->num_rows > 0) {
    $row_keluhan = $result_keluhan_count->fetch_assoc();
    $keluhan_pending = (int)$row_keluhan['total'];
}

// Ambil tagihan terbaru (5 terakhir)
$sql_tagihan_terbaru = "SELECT tp.id_tagihan, tp.jumlah_pajak, tp.tanggal_jatuh_tempo, tp.status_pembayaran,
                        COALESCE(wp.nama, u.username, 'Wajib Pajak') as nama_wajib_pajak
                        FROM Tagihan_Pajak tp
                        LEFT JOIN Wajib_Pajak wp ON tp.id_wajib_pajak = wp.id_wajib_pajak
                        LEFT JOIN Users u ON tp.id_wajib_pajak = u.id_user
                        ORDER BY tp.tanggal_jatuh_tempo DESC, tp.id_tagihan DESC LIMIT 5";
$result_tagihan_terbaru = $conn->query($sql_tagihan_terbaru);
if ($result_tagihan_terbaru === false) {
    $result_tagihan_terbaru = null;
    error_log('dashboard_instansi tagihan query error: ' . $conn->error);
} elseif (!$result_tagihan_terbaru) {
    $result_tagihan_terbaru = null;
}

// Ambil keluhan terbaru (5 terakhir)
$sql_keluhan_terbaru = "SELECT k.id_keluhan, k.keluhan, k.tanggal_keluhan, k.status_keluhan,
                        COALESCE(wp.nama, u.username, 'Pengguna') as nama_wajib_pajak
                        FROM Keluhan k
                        LEFT JOIN Wajib_Pajak wp ON k.id_wajib_pajak = wp.id_wajib_pajak
                        LEFT JOIN Users u ON k.id_wajib_pajak = u.id_user
                        ORDER BY k.tanggal_keluhan DESC, k.id_keluhan DESC LIMIT 5";
$result_keluhan_terbaru = $conn->query($sql_keluhan_terbaru);
if ($result_keluhan_terbaru === false) {
    $result_keluhan_terbaru = null;
    error_log('dashboard_instansi keluhan query error: ' . $conn->error);
} elseif (!$result_keluhan_terbaru) {
    $result_keluhan_terbaru = null;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Instansi - Taxify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        :root{
            --sidebar-bg: #1e3a8a;
            --accent: #2563eb;
            --muted: #6b7280;
            --card-bg: #ffffff;
            --radius: 12px;
            --shadow-sm: 0 4px 14px rgba(16,24,40,0.06);
        }
        body{font-family: Inter, Poppins, system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial; margin:0; background:#f8fafc; color:#0f172a}
        /* Layout */
        .app {display:flex; min-height:100vh;}
        .sidebar {width:260px; background:var(--sidebar-bg); color:#fff; padding:20px 14px; box-shadow: 2px 0 8px rgba(14,30,60,0.06); position:fixed; top:0; left:0; bottom:0; overflow:auto;}
        .sidebar .brand {display:flex; align-items:center; gap:10px; margin-bottom:18px}
        .brand .logo {width:36px;height:36px;border-radius:8px;background:#fff;display:flex;align-items:center;justify-content:center;color:var(--sidebar-bg);font-weight:700}
        .brand h1{font-size:1.05rem;margin:0;font-weight:700;color:#fff}
        .nav {margin-top:8px}
        .nav a{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:8px;color:rgba(255,255,255,0.95);text-decoration:none;font-weight:600;margin-bottom:6px}
        .nav a:hover, .nav a.active{background:rgba(255,255,255,0.06)}
        .nav a svg{opacity:0.95}
        .sidebar .footer-note{font-size:0.85rem;color:rgba(255,255,255,0.8);margin-top:18px}

        /* Main area */
        .main {flex:1;margin-left:260px;padding:28px}
        .topbar {display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:20px}
        .page-title{font-size:1.4rem;font-weight:700}
        .profile {display:flex;align-items:center;gap:12px;position:relative}
        .profile .avatar{width:40px;height:40px;border-radius:10px;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700}
        .profile .name{font-weight:600}
        .profile .dropdown{position:absolute;right:0;top:56px;background:#fff;border:1px solid #e6edf8;border-radius:10px;box-shadow:var(--shadow-sm);display:none;min-width:180px}
        .profile .dropdown a{display:block;padding:10px 12px;color:#0f172a;text-decoration:none;border-bottom:1px solid #f1f5f9}
        .profile .dropdown a:last-child{border-bottom:0}

        /* Stats grid */
        .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:18px;margin-bottom:22px}
        .card{background:var(--card-bg);padding:18px;border-radius:var(--radius);box-shadow:var(--shadow-sm);display:flex;align-items:center;gap:14px}
        .card .icon{width:52px;height:52px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:#eff6ff;color:var(--accent);font-size:22px}
        .card .meta{flex:1}
        .card .meta .label{font-size:0.85rem;color:var(--muted)}
        .card .meta .value{font-weight:800;font-size:1.25rem}

        /* Sections */
        .section{background:var(--card-bg);border-radius:var(--radius);padding:18px;box-shadow:var(--shadow-sm);margin-bottom:18px}
        .section h3{margin:0 0 12px 0;font-size:1rem}
        .table {width:100%;border-collapse:collapse}
        .table th, .table td{padding:12px 10px;text-align:left;border-bottom:1px solid #eef2f7}
        .table thead th{background:#fbfdff}
        .pill{display:inline-block;padding:6px 10px;border-radius:999px;font-weight:700;font-size:0.8rem}
        .pill.success{background:#ecfdf5;color:#047857}
        .pill.warn{background:#fff7ed;color:#b45309}
        .pill.info{background:#dbeafe;color:#1e40af}
        .pill.danger{background:#fee2e2;color:#991b1b}

        /* Responsive */
        .sidebar-toggle{display:none}
        @media (max-width:900px){
            .sidebar{position:fixed;left:-320px;transition:left .22s ease}
            .sidebar.open{left:0}
            .main{margin-left:0}
            .sidebar-toggle{display:inline-block;background:var(--accent);color:#fff;padding:8px 10px;border-radius:8px;border:0}
            .profile .dropdown{right:10px}
        }
    </style>
</head>
<body>

<div class="app">
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <div class="logo">T</div>
            <div>
                <h1>Taxify</h1>
                <div style="font-size:0.82rem;opacity:0.9">Panel Instansi</div>
            </div>
        </div>

        <nav class="nav" aria-label="Main navigation">
            <a href="dashboard_instansi.php" class="active"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M3 13h8V3H3v10zM13 21h8V11h-8v10zM3 21h8v-6H3v6zM13 3v6h8V3h-8z" fill="currentColor"/></svg> Dashboard</a>
            <a href="verifikasi_pendaftaran.php"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19l12-12L19.59 5 9 16.17z" fill="currentColor"/></svg> Verifikasi</a>
            <a href="kelola_objek_pajak.php"><svg width="18" height="18" viewBox="0 0 24 24"><path d="M3 10.5L12 3l9 7.5V20H3V10.5z" fill="currentColor"/></svg> Kelola Objek</a>
            <a href="buat_tagihan_pajak.php"><svg width="18" height="18" viewBox="0 0 24 24"><path d="M6 2h7l5 5v15H6z" fill="currentColor"/></svg> Buat Tagihan</a>
            <a href="kelola_pembayaran.php"><svg width="18" height="18" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2z" fill="currentColor"/></svg> Kelola Pembayaran</a>
            <a href="tangani_keluhan.php"><svg width="18" height="18" viewBox="0 0 24 24"><path d="M12 22a2 2 0 0 0 2-2H10a2 2 0 0 0 2 2z" fill="currentColor"/></svg> Tangani Keluhan</a>
            <a href="laporan_pajak.php"><svg width="18" height="18" viewBox="0 0 24 24"><path d="M19 3H5v18h14V3z" fill="currentColor"/></svg> Laporan</a>
            <a href="kirim_notifikasi_instansi.php"><svg width="18" height="18" viewBox="0 0 24 24"><path d="M20 4H4v16h16V4z" fill="currentColor"/></svg> Notifikasi</a>
        </nav>

        <div class="footer-note">© <?php echo date('Y'); ?> Taxify</div>
    </aside>

    <main class="main">
        <div class="topbar">
            <div style="display:flex;align-items:center;gap:12px">
                <button class="sidebar-toggle" id="sidebarToggle">☰</button>
                <div class="page-title">Dashboard Instansi</div>
            </div>

            <div class="profile" id="profileMenu">
                <div style="text-align:right">
                    <div class="name"><?php echo htmlspecialchars($username); ?></div>
                    <div style="font-size:0.8rem;color:var(--muted)">Petugas Instansi</div>
                </div>
                <div class="avatar"><?php echo strtoupper(substr((string)$username,0,1)); ?></div>
                <div class="dropdown" id="profileDropdown">
                    <a href="profile.php">Profil Saya</a>
                    <a href="logout.php">Keluar</a>
                </div>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="card">
                <div class="icon">👥</div>
                <div class="meta">
                    <div class="label">Total Wajib Pajak</div>
                    <div class="value"><?php echo number_format($total_wajib_pajak, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="card">
                <div class="icon">🏠</div>
                <div class="meta">
                    <div class="label">Total Objek Pajak</div>
                    <div class="value"><?php echo number_format($total_objek_pajak, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="card">
                <div class="icon">🧾</div>
                <div class="meta">
                    <div class="label">Total Tagihan</div>
                    <div class="value">Rp <?php echo number_format($total_tagihan_nominal, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="card">
                <div class="icon">⏳</div>
                <div class="meta">
                    <div class="label">Belum Lunas</div>
                    <div class="value"><?php echo number_format($belum_lunas_count, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="card">
                <div class="icon">💰</div>
                <div class="meta">
                    <div class="label">Total Pembayaran</div>
                    <div class="value">Rp <?php echo number_format($total_pembayaran_nominal, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="card">
                <div class="icon">📣</div>
                <div class="meta">
                    <div class="label">Keluhan Pending</div>
                    <div class="value"><?php echo number_format($keluhan_pending, 0, ',', '.'); ?></div>
                </div>
            </div>
        </div>

        <div class="section">
            <h3>Tagihan Terbaru <a href="kelola_pembayaran.php" style="float:right;font-size:0.9rem;color:var(--accent);text-decoration:none">Lihat Semua →</a></h3>
            <div style="overflow:auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID Tagihan</th>
                            <th>Wajib Pajak</th>
                            <th>Jumlah</th>
                            <th>Jatuh Tempo</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result_tagihan_terbaru && $result_tagihan_terbaru->num_rows > 0): ?>
                            <?php while ($row = $result_tagihan_terbaru->fetch_assoc()): ?>
                                <tr>
                                    <td>#<?php echo htmlspecialchars($row['id_tagihan']); ?></td>
                                    <td><?php echo htmlspecialchars($row['nama_wajib_pajak'] ?? '-'); ?></td>
                                    <td>Rp <?php echo number_format($row['jumlah_pajak'], 0, ',', '.'); ?></td>
                                    <td><?php echo htmlspecialchars($row['tanggal_jatuh_tempo']); ?></td>
                                    <td>
                                        <?php if ($row['status_pembayaran'] == 'Lunas'): ?>
                                            <span class="pill success">Lunas</span>
                                        <?php else: ?>
                                            <span class="pill warn">Belum Lunas</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><a href="kelola_pembayaran.php?id=<?php echo $row['id_tagihan']; ?>" style="color:var(--accent);font-weight:700;text-decoration:none">Lihat</a></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="6" style="text-align:center;color:var(--muted)">Belum ada tagihan</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="section">
            <h3>Keluhan Terbaru <a href="tangani_keluhan.php" style="float:right;font-size:0.9rem;color:var(--accent);text-decoration:none">Lihat Semua →</a></h3>
            <div style="overflow:auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID Keluhan</th>
                            <th>Wajib Pajak</th>
                            <th>Judul</th>
                            <th>Tanggal</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result_keluhan_terbaru && $result_keluhan_terbaru->num_rows > 0): ?>
                            <?php while ($row = $result_keluhan_terbaru->fetch_assoc()): ?>
                                <tr>
                                    <td>#<?php echo htmlspecialchars($row['id_keluhan']); ?></td>
                                    <td><?php echo htmlspecialchars($row['nama_wajib_pajak'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row['keluhan'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row['tanggal_keluhan']); ?></td>
                                    <td>
                                        <?php $status = $row['status_keluhan'];
                                            if ($status == 'Selesai') echo '<span class="pill success">Selesai</span>';
                                            elseif ($status == 'Proses') echo '<span class="pill info">Proses</span>';
                                            else echo '<span class="pill warn">Diterima</span>';
                                        ?>
                                    </td>
                                    <td><a href="tangani_keluhan.php?id=<?php echo $row['id_keluhan']; ?>" style="color:var(--accent);font-weight:700;text-decoration:none">Tangani</a></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="6" style="text-align:center;color:var(--muted)">Belum ada keluhan</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>
</div>

<script>
    // Sidebar toggle for mobile
    const sidebar = document.getElementById('sidebar');
    const toggle = document.getElementById('sidebarToggle');
    if (toggle){
        toggle.addEventListener('click', ()=>{ sidebar.classList.toggle('open'); });
    }

    // Profile dropdown
    const profile = document.getElementById('profileMenu');
    const dropdown = document.getElementById('profileDropdown');
    profile.addEventListener('click', (e)=>{ e.stopPropagation(); dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block'; });
    document.addEventListener('click', ()=>{ if (dropdown) dropdown.style.display = 'none'; });
</script>

</body>
</html>
