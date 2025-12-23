<?php
// Instansi session namespace
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

// Cek apakah pengguna sudah login dan merupakan Instansi
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header("Location: login_instansi.php");
    exit();
}

// Ambil data tagihan pajak dengan filter tahun dan status pembayaran
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$status_pembayaran = isset($_GET['status_pembayaran']) ? $_GET['status_pembayaran'] : '';

function table_has_column(mysqli $conn, string $table, string $column): bool {
    static $cache = [];
    $key = strtolower($table) . ':' . strtolower($column);
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $table_clean = preg_replace('/[^A-Za-z0-9_]/', '', $table);
    $column_clean = preg_replace('/[^A-Za-z0-9_]/', '', $column);
    $sql = "SHOW COLUMNS FROM `$table_clean` LIKE '$column_clean'";
    $result = $conn->query($sql);
    $exists = $result && $result->num_rows > 0;
    if ($result instanceof mysqli_result) {
        $result->free();
    }

    $cache[$key] = $exists;
    return $exists;
}

$tagihan_table = 'Tagihan_Pajak';
$objek_table = 'Objek_Pajak';

$has_tahun_pajak = table_has_column($conn, $tagihan_table, 'tahun_pajak');
$has_tanggal_jt = table_has_column($conn, $tagihan_table, 'tanggal_jatuh_tempo');
$year_select_expr = $has_tahun_pajak ? 'tp.tahun_pajak' : ($has_tanggal_jt ? 'YEAR(tp.tanggal_jatuh_tempo)' : null);

$objek_name_candidates = ['nama_objek', 'nama_objek_pajak', 'jenis_objek'];
$objek_name_expr_parts = [];
foreach ($objek_name_candidates as $col) {
    if (table_has_column($conn, $objek_table, $col)) {
        $objek_name_expr_parts[] = "op.`$col`";
    }
}
$nama_objek_expr = !empty($objek_name_expr_parts)
    ? 'COALESCE(' . implode(', ', $objek_name_expr_parts) . ", 'Objek Pajak')"
    : "'Objek Pajak'";

$alamat_candidates = ['alamat_objek_pajak', 'alamat'];
$alamat_expr_parts = [];
foreach ($alamat_candidates as $col) {
    if (table_has_column($conn, $objek_table, $col)) {
        $alamat_expr_parts[] = "op.`$col`";
    }
}
$alamat_expr = !empty($alamat_expr_parts)
    ? 'COALESCE(' . implode(', ', $alamat_expr_parts) . ", '-')"
    : "'-'";

$where_clauses = [];
$param_types = '';
$params = [];
$year_expr_base = $has_tahun_pajak ? 'tp.tahun_pajak' : ($has_tanggal_jt ? 'YEAR(tp.tanggal_jatuh_tempo)' : null);

if ($year_expr_base !== null) {
    $where_clauses[] = $year_expr_base . ' = ?';
    $param_types .= 'i';
    $params[] = $year;
}

if ($status_pembayaran !== '') {
    $where_clauses[] = 'tp.status_pembayaran = ?';
    $param_types .= 's';
    $params[] = $status_pembayaran;
}

$where_clause = !empty($where_clauses) ? 'WHERE ' . implode(' AND ', $where_clauses) : '';

// Query untuk laporan pajak
$sql = "SELECT tp.id_tagihan,
               tp.jumlah_pajak,
               tp.tanggal_jatuh_tempo,
               tp.status_pembayaran,
               $nama_objek_expr AS nama_objek,
               $alamat_expr AS alamat_objek_pajak,
               " . ($year_select_expr !== null ? $year_select_expr : 'YEAR(tp.tanggal_jatuh_tempo)') . " AS tahun_pajak
        FROM Tagihan_Pajak tp
        JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
        $where_clause";

$laporan_error = '';
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $laporan_error = $conn->error;
    error_log('laporan_pajak prepare error: ' . $laporan_error);
    $result = false;
} else {
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    if ($stmt->execute()) {
        $result = $stmt->get_result();
    } else {
        $laporan_error = $stmt->error;
        error_log('laporan_pajak execute error: ' . $laporan_error);
        $result = false;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Pajak</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="container" style="padding:24px;">
        <h2>Laporan Pajak Tahun <?php echo htmlspecialchars($year); ?></h2>
        
        <!-- Filter Laporan -->
        <form action="laporan_pajak.php" method="GET">
            <label for="year">Tahun Pajak:</label>
            <input type="number" name="year" id="year" value="<?php echo $year; ?>" required>

            <label for="status_pembayaran">Status Pembayaran:</label>
            <select name="status_pembayaran" id="status_pembayaran">
                <option value="">Semua Status</option>
                <option value="Lunas" <?php if ($status_pembayaran == 'Lunas') echo 'selected'; ?>>Lunas</option>
                <option value="Belum Lunas" <?php if ($status_pembayaran == 'Belum Lunas') echo 'selected'; ?>>Belum Lunas</option>
            </select>

            <button type="submit">Tampilkan Laporan</button>
        </form>

        <!-- Tabel Laporan Pajak -->
        <table>
            <thead>
                <tr>
                    <th>Nama Objek Pajak</th>
                    <th>Alamat Objek Pajak</th>
                    <th>Jumlah Pajak</th>
                    <th>Tanggal Jatuh Tempo</th>
                    <th>Status Pembayaran</th>
                    <th>Tahun Pajak</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['nama_objek']); ?></td>
                            <td><?php echo htmlspecialchars($row['alamat_objek_pajak']); ?></td>
                            <td><?php echo number_format($row['jumlah_pajak'], 0, ',', '.'); ?></td>
                            <td><?php echo htmlspecialchars($row['tanggal_jatuh_tempo']); ?></td>
                            <td><?php echo htmlspecialchars($row['status_pembayaran']); ?></td>
                            <td><?php echo htmlspecialchars($row['tahun_pajak']); ?></td>
                        </tr>
                    <?php } ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align:center;color:#6b7280;">
                            <?php echo $result === false ? 'Terjadi kesalahan saat memuat data laporan.' : 'Belum ada tagihan untuk filter yang dipilih.'; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Statistik Pajak -->
        <h3>Statistik Pajak Tahun <?php echo $year; ?></h3>
        <?php
        // Query untuk menghitung total pajak dan status pembayaran
        $stats_year_expr = $has_tahun_pajak ? 'tahun_pajak' : ($has_tanggal_jt ? 'YEAR(tanggal_jatuh_tempo)' : null);
        $sql_statistik = "SELECT status_pembayaran, SUM(jumlah_pajak) as total_pajak, COUNT(id_tagihan) as jumlah_tagihan
                          FROM Tagihan_Pajak";
        $stat_params = [];
        $stat_types = '';
        if ($stats_year_expr !== null) {
            $sql_statistik .= " WHERE $stats_year_expr = ?";
            $stat_params[] = $year;
            $stat_types .= 'i';
        }
        $sql_statistik .= " GROUP BY status_pembayaran";

        $stmt_statistik = $conn->prepare($sql_statistik);
        $result_statistik = false;
        $stat_error = '';
        if ($stmt_statistik) {
            if (!empty($stat_params)) {
                $stmt_statistik->bind_param($stat_types, ...$stat_params);
            }
            if ($stmt_statistik->execute()) {
                $result_statistik = $stmt_statistik->get_result();
            } else {
                $stat_error = $stmt_statistik->error;
                error_log('laporan_pajak statistik exec error: ' . $stat_error);
            }
        } else {
            $stat_error = $conn->error;
            error_log('laporan_pajak statistik prepare error: ' . $stat_error);
        }
        ?>

        <table>
            <thead>
                <tr>
                    <th>Status Pembayaran</th>
                    <th>Jumlah Tagihan</th>
                    <th>Total Pajak (Rp)</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result_statistik && $result_statistik->num_rows > 0): ?>
                    <?php while ($row = $result_statistik->fetch_assoc()) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['status_pembayaran']); ?></td>
                            <td><?php echo htmlspecialchars($row['jumlah_tagihan']); ?></td>
                            <td><?php echo number_format($row['total_pajak'], 0, ',', '.'); ?></td>
                        </tr>
                    <?php } ?>
                <?php else: ?>
                    <tr>
                        <td colspan="3" style="text-align:center;color:#6b7280;">
                            <?php
                                if ($result_statistik === false && $stat_error) {
                                    echo 'Terjadi kesalahan saat memuat statistik.';
                                } elseif ($result_statistik === false) {
                                    echo 'Statistik belum tersedia.';
                                } else {
                                    echo 'Belum ada statistik untuk tahun ini.';
                                }
                            ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
