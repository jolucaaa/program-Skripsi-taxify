<?php
session_start();
include 'includes/db_connection.php';

// Cek apakah pengguna sudah login dan merupakan Wajib Pajak
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Wajib Pajak') {
    header("Location: login.php");
    exit();
}

$id_wajib_pajak = $_SESSION['id_wajib_pajak'];

// Ambil data notifikasi untuk wajib pajak
$sql = "SELECT * FROM Notifikasi WHERE id_wajib_pajak = ? ORDER BY tanggal_notifikasi DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $id_wajib_pajak);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifikasi Wajib Pajak</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="container" style="padding:24px;">
        <div class="page-header">
            <h2>Notifikasi Anda</h2>
        </div>

        <!-- Tabel Notifikasi -->
        <div class="section-card">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Jenis Notifikasi</th>
                            <th>Tanggal Notifikasi</th>
                            <th>Isi Notifikasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $result->fetch_assoc()) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['jenis_notifikasi']); ?></td>
                                <td><?php echo htmlspecialchars($row['tanggal_notifikasi']); ?></td>
                                <td><?php echo htmlspecialchars($row['isi_notifikasi']); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
