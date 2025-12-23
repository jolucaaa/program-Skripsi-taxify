<?php
// Use instansi-specific session name to isolate sessions from Wajib Pajak
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

// Cek apakah pengguna sudah login dan merupakan Instansi
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header("Location: login.php");
    exit();
}

// CSRF token for actions
if (empty($_SESSION['csrf_token'])) {
    try {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } catch (Exception $e) {
        $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
    }
}

// Ambil data tagihan pajak
// Batasi data ke instansi jika tabel `objek_pajak` memiliki kolom `id_instansi` dan session menyimpan `instansi_id`
$instansi_id = isset($_SESSION['instansi_id']) ? (int)$_SESSION['instansi_id'] : null;
$result = false;

// Pagination params
$per_page = 20;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $per_page;

// Periksa apakah kolom id_instansi ada pada tabel objek_pajak
$checkCol = $conn->query("SHOW COLUMNS FROM Objek_Pajak LIKE 'id_instansi'");
if ($checkCol && $checkCol->num_rows > 0 && $instansi_id) {
    // get total count for pagination
    $countStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM Tagihan_Pajak tp JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak WHERE op.id_instansi = ?");
    if ($countStmt) {
        $countStmt->bind_param('i', $instansi_id);
        $countStmt->execute();
        $cres = $countStmt->get_result();
        $total_rows = ($cres && $cres->num_rows) ? (int)$cres->fetch_assoc()['cnt'] : 0;
        $countStmt->close();
    } else {
        $total_rows = 0;
    }

    $stmt = $conn->prepare("SELECT tp.id_tagihan, tp.jumlah_pajak, tp.tanggal_jatuh_tempo, tp.status_pembayaran, op.jenis_objek AS nama_objek, op.alamat_objek_pajak
        FROM Tagihan_Pajak tp
        JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
        WHERE op.id_instansi = ?
        ORDER BY tp.tanggal_jatuh_tempo ASC
        LIMIT ? OFFSET ?");
    if ($stmt) {
        $stmt->bind_param('iii', $instansi_id, $per_page, $offset);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
    } else {
        error_log('prepare failed kelola_tagihan_pajak: ' . $conn->error);
    }
} else {
    // fallback: show all
    $resCount = $conn->query("SELECT COUNT(*) as cnt FROM Tagihan_Pajak");
    $total_rows = ($resCount && $resCount->num_rows) ? (int)$resCount->fetch_assoc()['cnt'] : 0;

    $sql = "SELECT tp.id_tagihan, tp.jumlah_pajak, tp.tanggal_jatuh_tempo, tp.status_pembayaran, op.jenis_objek AS nama_objek, op.alamat_objek_pajak
        FROM Tagihan_Pajak tp
        JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
        ORDER BY tp.tanggal_jatuh_tempo ASC
        LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;
    $result = $conn->query($sql);
}

if ($result === false) {
    echo "<div style='color:red;'>Gagal mengambil data tagihan pajak: ".htmlspecialchars($conn->error)."</div>";
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Tagihan Pajak</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        /* Page-specific styles to enhance kelola_tagihan_pajak.php */
        .kp-container{max-width:1100px;margin:28px auto;padding:18px}
        .kp-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px}
        .kp-title{font-size:1.25rem;font-weight:700;color:#0f172a}
        .kp-actions{display:flex;gap:8px;align-items:center}
        .btn{background:#2563eb;color:#fff;border:0;padding:8px 12px;border-radius:8px;cursor:pointer;font-weight:700}
        .btn.ghost{background:transparent;color:#2563eb;border:1px solid #dbeafe}
        .btn.small{padding:6px 10px;font-size:0.9rem}
        .table-card{background:#fff;border-radius:12px;padding:12px;box-shadow:0 6px 18px rgba(15,23,42,0.06)}
        table.kp-table{width:100%;border-collapse:collapse}
        table.kp-table thead th{background:#f8fafc;padding:12px 10px;text-align:left;color:#0f172a;border-bottom:1px solid #eef2f7}
        table.kp-table td{padding:12px 10px;border-bottom:1px solid #f1f5f9;color:#0f172a}
        .badge{display:inline-block;padding:6px 10px;border-radius:999px;font-weight:700;font-size:0.82rem}
        .badge.lunas{background:#ecfdf5;color:#047857}
        .badge.pending{background:#fff7ed;color:#b45309}
        .actions-cell .action-link{margin-right:8px;color:#2563eb;font-weight:700;text-decoration:none}
        .pagination{display:flex;gap:6px;align-items:center}
        .small-meta{color:#6b7280;font-size:0.9rem}
        @media (max-width:900px){.kp-header{flex-direction:column;align-items:stretch}.kp-actions{justify-content:space-between}}
    </style>
</head>
<body>
    <div class="kp-container">
        <div class="kp-header">
            <div>
                <div class="kp-title">Kelola Tagihan Pajak</div>
                <div class="small-meta">Kelola tagihan yang dibuat untuk objek pajak</div>
            </div>

            <div class="kp-actions">
                <form method="GET" action="export_tagihan.php" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <button type="submit" class="btn small">Export CSV</button>
                </form>
                <a href="buat_tagihan_pajak.php" class="btn small">Buat Tagihan</a>
            </div>
        </div>

        <div class="table-card">
        <!-- Tabel Tagihan Pajak -->
        <table class="kp-table">
            <thead>
                <tr>
                    <th>Nama Objek Pajak</th>
                    <th>Alamat Objek Pajak</th>
                    <th>Jumlah Pajak</th>
                    <th>Tanggal Jatuh Tempo</th>
                    <th>Status Pembayaran</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result) {
                    while ($row = $result->fetch_assoc()) {
                        $id_tagihan = (int)($row['id_tagihan'] ?? 0);
                        $nama_objek = htmlspecialchars($row['nama_objek'] ?? '-');
                        $alamat_objek = htmlspecialchars($row['alamat_objek_pajak'] ?? '-');
                        $jumlah = isset($row['jumlah_pajak']) ? number_format((float)$row['jumlah_pajak'], 0, ',', '.') : '-';
                        $jatuh_tempo = htmlspecialchars($row['tanggal_jatuh_tempo'] ?? '-');
                        $status = htmlspecialchars($row['status_pembayaran'] ?? '-');
                ?>
                    <tr>
                        <td><?php echo $nama_objek; ?></td>
                        <td><?php echo $alamat_objek; ?></td>
                        <td>Rp <?php echo $jumlah; ?></td>
                        <td><?php echo $jatuh_tempo; ?></td>
                        <td>
                            <?php if (strtolower($row['status_pembayaran'] ?? '') === 'lunas'): ?>
                                <span class="badge lunas">Lunas</span>
                            <?php else: ?>
                                <span class="badge pending">Belum Lunas</span>
                            <?php endif; ?>
                        </td>
                        <td class="actions-cell">
                            <a class="action-link" href="edit_tagihan.php?id=<?php echo $id_tagihan; ?>">Edit</a>
                            <?php if (strtolower($row['status_pembayaran'] ?? '') !== 'lunas'): ?>
                                <form method="POST" action="mark_lunas.php" style="display:inline-block; margin:0;" onsubmit="return confirm('Tandai tagihan ini sebagai Lunas?');">
                                    <input type="hidden" name="id_tagihan" value="<?php echo $id_tagihan; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                    <button type="submit" class="btn ghost small">Mark as Lunas</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php }
                } ?>
            </tbody>
        </table>
        </div>

        <!-- Pagination + Meta -->
        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px">
            <div>
                <?php if (isset($total_rows)): ?>
                    <small class="small-meta">Menampilkan <?php echo ($total_rows > 0) ? htmlspecialchars(($offset+1)) . ' - ' . htmlspecialchars(min($offset + $per_page, $total_rows)) . ' dari ' . htmlspecialchars($total_rows) : 'Tidak ada data'; ?></small>
                <?php endif; ?>
            </div>
            <div class="pagination">
                <?php
                $total_pages = isset($total_rows) && $total_rows > 0 ? (int)ceil($total_rows / $per_page) : 1;
                for ($p = 1; $p <= $total_pages; $p++):
                    if ($p == $page) {
                        echo "<strong style='margin:0 6px;'>$p</strong>";
                    } else {
                        echo "<a href='?page=$p' style='margin:0 6px;color:#2563eb;'>$p</a>";
                    }
                endfor;
                ?>
            </div>
        </div>
    </div>
    <script>
        // Small enhancement: confirm on mark-as-lunas handled inline in form onsubmit
    </script>
</body>
</html>
