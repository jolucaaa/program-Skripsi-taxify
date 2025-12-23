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

// Ambil data objek pajak
$sql = "SELECT * FROM Objek_Pajak";
$result = $conn->query($sql);
if ($result === false) {
    error_log('kelola_objek_pajak query error: ' . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Objek Pajak</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="container" style="padding:24px;">
        <div class="page-header">
            <h2>Kelola Objek Pajak</h2>
            <a href="tambah_objek_pajak.php" class="btn-primary">Tambah Objek Pajak</a>
        </div>

        <div class="section-card">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Nama Objek Pajak</th>
                            <th>Alamat Objek Pajak</th>
                            <th>Jenis Objek</th>
                            <th>Nilai Objek</th>
                            <th>Tahun Pajak</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result && $result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <?php
                                    $nama_objek_display = $row['nama_objek'] ?? $row['nama_objek_pajak'] ?? $row['jenis_objek'] ?? '-';
                                    $alamat_display = $row['alamat_objek_pajak'] ?? $row['alamat'] ?? '-';
                                    $jenis_display = $row['jenis_objek'] ?? '-';
                                    $nilai_display = isset($row['nilai_objek']) ? number_format($row['nilai_objek'], 0, ',', '.') : '-';
                                    $tahun_display = $row['tahun_pajak'] ?? '-';
                                    $id_objek = isset($row['id_objek_pajak']) ? (int)$row['id_objek_pajak'] : 0;
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($nama_objek_display); ?></td>
                                    <td><?php echo htmlspecialchars($alamat_display); ?></td>
                                    <td><?php echo htmlspecialchars($jenis_display); ?></td>
                                    <td><?php echo $nilai_display; ?></td>
                                    <td><?php echo htmlspecialchars($tahun_display); ?></td>
                                    <td>
                                        <a href="edit_objek_pajak.php?id=<?php echo $id_objek; ?>" class="btn-small btn-view">Edit</a>
                                        <a href="hapus_objek_pajak.php?id=<?php echo $id_objek; ?>" class="btn-small btn-danger" onclick="return confirm('Apakah Anda yakin ingin menghapus objek pajak ini?')">Hapus</a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align:center;color:#6b7280;">Belum ada objek pajak terdaftar</td>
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
