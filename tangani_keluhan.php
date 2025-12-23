<?php
// Instansi session namespace
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

// Cek apakah pengguna sudah login dan merupakan Instansi
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header("Location: login.php");
    exit();
}

// Ambil data keluhan yang belum selesai.
// Gunakan LEFT JOIN ke Wajib_Pajak dan Users sebagai fallback karena keluhan mungkin disimpan
// dengan id_wajib_pajak yang merujuk ke Users.id_user atau ke Wajib_Pajak.id_wajib_pajak.
$sql = "SELECT k.id_keluhan, k.keluhan, k.tanggal_keluhan, k.status_keluhan, k.deskripsi_keluhan,
           COALESCE(wp.nama, u.username, 'Pengguna') as nama_wajib_pajak,
           COALESCE(o.jenis_objek, o.alamat_objek_pajak, 'Objek Pajak') AS nama_objek_pajak
    FROM Keluhan k
    LEFT JOIN Wajib_Pajak wp ON k.id_wajib_pajak = wp.id_wajib_pajak
    LEFT JOIN Users u ON k.id_wajib_pajak = u.id_user
    LEFT JOIN Objek_Pajak o ON k.id_objek_pajak = o.id_objek_pajak
    WHERE k.status_keluhan != 'Selesai'";
$result = $conn->query($sql);
if ($result === false) {
    error_log('tangani_keluhan query error: ' . $conn->error);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id_keluhan = $_POST['id_keluhan'];
    $deskripsi_keluhan = $_POST['deskripsi_keluhan'];
    
    // Perbarui status keluhan menjadi 'Selesai' dan tambahkan deskripsi
    $update_sql = "UPDATE Keluhan SET status_keluhan = 'Selesai', deskripsi_keluhan = ? WHERE id_keluhan = ?";
    $stmt = $conn->prepare($update_sql);
    $stmt->bind_param('si', $deskripsi_keluhan, $id_keluhan);

    if ($stmt->execute()) {
        echo "<script>alert('Keluhan telah diselesaikan!'); window.location.href = 'tangani_keluhan.php';</script>";
    } else {
        echo "Terjadi kesalahan: " . $stmt->error;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tangani Keluhan</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="container" style="padding:24px;">
        <div class="page-header">
            <h2>Tangani Keluhan</h2>
        </div>

        <div class="section-card">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Nama Pengirim</th>
                            <th>Keluhan</th>
                            <th>Tanggal Keluhan</th>
                            <th>Status Keluhan</th>
                            <th>Deskripsi Keluhan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result && $result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <tr>
                                <td>
                                    <div style="font-weight:600;"><?php echo htmlspecialchars($row['nama_wajib_pajak'] ?? '-'); ?></div>
                                    <div style="font-size:12px;color:#6b7280;"><?php echo htmlspecialchars($row['nama_objek_pajak'] ?? '-'); ?></div>
                                </td>
                                    <td><?php echo htmlspecialchars($row['keluhan'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row['tanggal_keluhan'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row['status_keluhan'] ?? '-'); ?></td>
                                    <td><?php echo !empty($row['deskripsi_keluhan']) ? htmlspecialchars($row['deskripsi_keluhan']) : 'Belum ada deskripsi'; ?></td>
                                    <td>
                                        <?php if (($row['status_keluhan'] ?? '') !== 'Selesai'): ?>
                                            <form action="tangani_keluhan.php" method="POST">
                                                <input type="hidden" name="id_keluhan" value="<?php echo isset($row['id_keluhan']) ? (int)$row['id_keluhan'] : 0; ?>">
                                                <textarea name="deskripsi_keluhan" placeholder="Deskripsi penyelesaian keluhan" required></textarea><br>
                                                <button type="submit" class="btn">Selesaikan Keluhan</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align:center;color:#6b7280;">
                                    <?php echo $result === false ? 'Terjadi kesalahan saat memuat data keluhan.' : 'Belum ada keluhan yang perlu ditangani.'; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
