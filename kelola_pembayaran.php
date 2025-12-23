<?php
// Instansi session namespace
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'Instansi') {
    header("Location: login_instansi.php");
    exit();
}

function esc($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $id_tagihan = isset($_POST['id_tagihan']) ? (int)$_POST['id_tagihan'] : 0;
    $status_pembayaran = isset($_POST['status_pembayaran']) ? $_POST['status_pembayaran'] : '';

    if ($id_tagihan > 0 && in_array($status_pembayaran, ['Lunas', 'Belum Lunas'], true)) {
        $update_sql = "UPDATE Tagihan_Pajak SET status_pembayaran = ? WHERE id_tagihan = ?";
        $ustmt = $conn->prepare($update_sql);

        if ($ustmt && $ustmt->bind_param('si', $status_pembayaran, $id_tagihan) && $ustmt->execute()) {
            $success_message = "Status tagihan #$id_tagihan berhasil diperbarui.";
        } else {
            $error_message = "Gagal memperbarui status tagihan.";
        }
    } else {
        $error_message = "Data pembaruan status tidak valid.";
    }
}

$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$highlight_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$filters = [];
$types = '';
$params = [];

if ($status_filter !== '' && in_array($status_filter, ['Lunas', 'Belum Lunas'], true)) {
    $filters[] = "tp.status_pembayaran = ?";
    $types .= 's';
    $params[] = $status_filter;
}
if ($date_from !== '') {
    $filters[] = "pp.tanggal_bayar >= ?";
    $types .= 's';
    $params[] = $date_from;
}
if ($date_to !== '') {
    $filters[] = "pp.tanggal_bayar <= ?";
    $types .= 's';
    $params[] = $date_to;
}

$where_clause = !empty($filters) ? 'WHERE ' . implode(' AND ', $filters) : '';

$sql_pembayaran = "SELECT pp.id_pembayaran,
                          pp.jumlah_bayar,
                          pp.tanggal_bayar,
                          pp.metode_pembayaran,
                          tp.id_tagihan,
                          tp.status_pembayaran,
                          op.jenis_objek,
                          op.alamat_objek_pajak,
                          wp.nama AS nama_wajib_pajak
                   FROM Pembayaran_Pajak pp
                   LEFT JOIN Tagihan_Pajak tp ON pp.id_tagihan = tp.id_tagihan
                   LEFT JOIN Wajib_Pajak wp ON tp.id_wajib_pajak = wp.id_wajib_pajak
                   LEFT JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
                   $where_clause
                   ORDER BY pp.tanggal_bayar DESC, pp.id_pembayaran DESC";

$stmt = $conn->prepare($sql_pembayaran);
$result_pembayaran = false;
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    if ($stmt->execute()) {
        $result_pembayaran = $stmt->get_result();
    }
} else {
    error_log('kelola_pembayaran prepare error: ' . $conn->error);
}

$stats_sql = "SELECT
                COUNT(pp.id_pembayaran) AS total_transaksi,
                COALESCE(SUM(pp.jumlah_bayar), 0) AS total_nominal,
                SUM(CASE WHEN tp.status_pembayaran = 'Lunas' THEN 1 ELSE 0 END) AS total_lunas,
                SUM(CASE WHEN tp.status_pembayaran = 'Belum Lunas' THEN 1 ELSE 0 END) AS total_belum_lunas
              FROM Pembayaran_Pajak pp
              LEFT JOIN Tagihan_Pajak tp ON pp.id_tagihan = tp.id_tagihan";
$stats = $conn->query($stats_sql);
$stats_row = $stats ? $stats->fetch_assoc() : ['total_transaksi' => 0, 'total_nominal' => 0, 'total_lunas' => 0, 'total_belum_lunas' => 0];

$recent_tagihan_sql = "SELECT tp.id_tagihan, tp.jumlah_pajak, tp.tanggal_jatuh_tempo, tp.status_pembayaran,
                              wp.nama AS nama_wajib_pajak
                       FROM Tagihan_Pajak tp
                       LEFT JOIN Wajib_Pajak wp ON tp.id_wajib_pajak = wp.id_wajib_pajak
                       ORDER BY tp.tanggal_jatuh_tempo DESC, tp.id_tagihan DESC
                       LIMIT 5";
$recent_tagihan = $conn->query($recent_tagihan_sql);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pembayaran - Taxify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body {
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f7fb;
            color: #0f172a;
        }
        .page {
            max-width: 1200px;
            margin: 40px auto 80px;
            padding: 0 20px;
        }
        .page-header {
            margin-bottom: 24px;
        }
        .page-header h1 {
            margin: 0;
            font-size: 28px;
            color: #0f172a;
        }
        .alert {
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .alert-success {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #047857;
        }
        .alert-error {
            background: #fee2e2;
            border: 1px solid #fecaca;
            color: #b91c1c;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 10px 20px rgba(15, 23, 42, 0.06);
        }
        .stat-label {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 6px;
        }
        .stat-value {
            font-size: 24px;
            font-weight: 700;
        }
        .filters {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 24px;
            box-shadow: 0 10px 20px rgba(15, 23, 42, 0.06);
        }
        .filters form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            align-items: end;
        }
        .filters label {
            display: block;
            font-size: 14px;
            margin-bottom: 6px;
            color: #4b5563;
        }
        .filters select,
        .filters input {
            width: 100%;
            padding: 10px 12px;
            border-radius: 8px;
            border: 1px solid #d1d5db;
            box-sizing: border-box;
        }
        .filters button {
            padding: 11px 16px;
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
        }
        .card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 10px 20px rgba(15, 23, 42, 0.08);
            margin-bottom: 24px;
            overflow: hidden;
        }
        .card-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .card-header h2 {
            margin: 0;
            font-size: 20px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid #f1f5f9;
            font-size: 14px;
        }
        thead {
            background: #f8fafc;
        }
        tbody tr.highlight {
            background: #eff6ff;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-success {
            background: #dcfce7;
            color: #166534;
        }
        .badge-warning {
            background: #fef3c7;
            color: #92400e;
        }
        .status-form {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .status-form select {
            padding: 6px 8px;
            border-radius: 6px;
            border: 1px solid #d1d5db;
        }
        .status-form button {
            padding: 6px 12px;
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }
        .table-empty {
            text-align: center;
            padding: 40px 20px;
            color: #6b7280;
        }
        .flex-between {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .note {
            font-size: 12px;
            color: #6b7280;
        }
        @media (max-width: 768px) {
            .status-form {
                flex-direction: column;
                align-items: stretch;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="page">
        <div class="page-header">
            <h1>Kelola Pembayaran</h1>
            <p class="note">Pantau seluruh pembayaran pajak dan perbarui status tagihan secara real-time.</p>
        </div>

        <?php if ($success_message): ?>
            <div class="alert alert-success"><?php echo esc($success_message); ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="alert alert-error"><?php echo esc($error_message); ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Total Transaksi</div>
                <div class="stat-value"><?php echo number_format((int)$stats_row['total_transaksi'], 0, ',', '.'); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total Nominal Pembayaran</div>
                <div class="stat-value">Rp <?php echo number_format((float)$stats_row['total_nominal'], 0, ',', '.'); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Tagihan Lunas</div>
                <div class="stat-value"><?php echo number_format((int)$stats_row['total_lunas'], 0, ',', '.'); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Tagihan Belum Lunas</div>
                <div class="stat-value"><?php echo number_format((int)$stats_row['total_belum_lunas'], 0, ',', '.'); ?></div>
            </div>
        </div>

        <div class="filters">
            <form method="GET" action="kelola_pembayaran.php">
                <div>
                    <label for="status">Status Pembayaran</label>
                    <select id="status" name="status">
                        <option value="">Semua Status</option>
                        <option value="Lunas" <?php echo $status_filter === 'Lunas' ? 'selected' : ''; ?>>Lunas</option>
                        <option value="Belum Lunas" <?php echo $status_filter === 'Belum Lunas' ? 'selected' : ''; ?>>Belum Lunas</option>
                    </select>
                </div>
                <div>
                    <label for="date_from">Tanggal Bayar (dari)</label>
                    <input type="date" id="date_from" name="date_from" value="<?php echo esc($date_from); ?>">
                </div>
                <div>
                    <label for="date_to">Tanggal Bayar (hingga)</label>
                    <input type="date" id="date_to" name="date_to" value="<?php echo esc($date_to); ?>">
                </div>
                <div>
                    <button type="submit">Terapkan Filter</button>
                </div>
            </form>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Riwayat Pembayaran</h2>
                <small class="note">Klik aksi untuk memperbarui status tagihan</small>
            </div>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID Pembayaran</th>
                            <th>Tagihan</th>
                            <th>Wajib Pajak</th>
                            <th>Objek Pajak</th>
                            <th>Jumlah Bayar</th>
                            <th>Tanggal Bayar</th>
                            <th>Metode</th>
                            <th>Status Tagihan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result_pembayaran && $result_pembayaran->num_rows > 0): ?>
                            <?php while ($row = $result_pembayaran->fetch_assoc()): ?>
                                <?php $is_highlight = $highlight_id && $highlight_id == (int)$row['id_tagihan']; ?>
                                <tr class="<?php echo $is_highlight ? 'highlight' : ''; ?>">
                                    <td>#<?php echo esc($row['id_pembayaran']); ?></td>
                                    <td>
                                        <div><strong>#<?php echo esc($row['id_tagihan']); ?></strong></div>
                                        <div class="note"><?php echo esc($row['status_pembayaran']); ?></div>
                                    </td>
                                    <td><?php echo esc($row['nama_wajib_pajak'] ?? 'Tidak diketahui'); ?></td>
                                    <td>
                                        <div><?php echo esc($row['jenis_objek'] ?? '-'); ?></div>
                                        <div class="note"><?php echo esc($row['alamat_objek_pajak'] ?? '-'); ?></div>
                                    </td>
                                    <td>Rp <?php echo number_format((float)$row['jumlah_bayar'], 0, ',', '.'); ?></td>
                                    <td><?php echo esc($row['tanggal_bayar']); ?></td>
                                    <td><?php echo esc($row['metode_pembayaran']); ?></td>
                                    <td>
                                        <?php if ($row['status_pembayaran'] === 'Lunas'): ?>
                                            <span class="badge badge-success">Lunas</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">Belum Lunas</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['id_tagihan'])): ?>
                                            <form method="POST" class="status-form">
                                                <input type="hidden" name="id_tagihan" value="<?php echo esc($row['id_tagihan']); ?>">
                                                <select name="status_pembayaran">
                                                    <option value="Belum Lunas" <?php echo $row['status_pembayaran'] === 'Belum Lunas' ? 'selected' : ''; ?>>Belum Lunas</option>
                                                    <option value="Lunas" <?php echo $row['status_pembayaran'] === 'Lunas' ? 'selected' : ''; ?>>Lunas</option>
                                                </select>
                                                <button type="submit" name="update_status">Update</button>
                                            </form>
                                        <?php else: ?>
                                            <em class="note">Tagihan tidak ditemukan</em>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" class="table-empty">
                                    <?php echo $result_pembayaran === false ? 'Terjadi kesalahan memuat data pembayaran.' : 'Belum ada pembayaran dengan filter ini.'; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header flex-between">
                <h2>Tagihan Mendekati Jatuh Tempo</h2>
                <a href="kelola_tagihan_pajak.php" class="btn btn-primary" style="padding:8px 16px;background:#2563eb;color:#fff;border-radius:8px;text-decoration:none;">Kelola Tagihan</a>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>ID Tagihan</th>
                        <th>Wajib Pajak</th>
                        <th>Jumlah Pajak</th>
                        <th>Jatuh Tempo</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recent_tagihan && $recent_tagihan->num_rows > 0): ?>
                        <?php while ($row = $recent_tagihan->fetch_assoc()): ?>
                            <tr>
                                <td>#<?php echo esc($row['id_tagihan']); ?></td>
                                <td><?php echo esc($row['nama_wajib_pajak'] ?? '-'); ?></td>
                                <td>Rp <?php echo number_format((float)$row['jumlah_pajak'], 0, ',', '.'); ?></td>
                                <td><?php echo esc($row['tanggal_jatuh_tempo']); ?></td>
                                <td>
                                    <?php if ($row['status_pembayaran'] === 'Lunas'): ?>
                                        <span class="badge badge-success">Lunas</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Belum Lunas</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="table-empty">Belum ada data tagihan.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>


