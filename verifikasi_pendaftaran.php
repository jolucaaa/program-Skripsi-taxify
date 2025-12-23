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

// Ambil data objek pajak yang belum diverifikasi
// Check if status_verifikasi column exists
$check_col = $conn->query("SHOW COLUMNS FROM Objek_Pajak LIKE 'status_verifikasi'");
$has_status_col = $check_col && $check_col->num_rows > 0;

if ($has_status_col) {
    $sql = "SELECT * FROM Objek_Pajak WHERE status_verifikasi = 'Belum Diverifikasi' OR status_verifikasi IS NULL ORDER BY id_objek_pajak DESC";
} else {
    // If column doesn't exist, show all records (fallback)
    $sql = "SELECT * FROM Objek_Pajak ORDER BY id_objek_pajak DESC";
}

$result = $conn->query($sql);
if ($result === false) {
    // Log error server-side (optional) and set to empty result to avoid warnings
    error_log('verifikasi_pendaftaran query error: ' . $conn->error);
    $result = null;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Pendaftaran Objek Pajak</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script> <!-- Library untuk pop-up -->
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="container" style="padding:24px;">
        <div class="page-header">
            <h2>Verifikasi Pendaftaran Objek Pajak</h2>
        </div>

        <div class="section-card">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Nama Objek Pajak</th>
                            <th>Alamat Objek Pajak</th>
                            <th>Status Verifikasi</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result && $result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <?php
                                    // Be defensive: some rows/tables may name the column slightly differently
                                    $nama_objek_display = $row['nama_objek'] ?? $row['nama_objek_pajak'] ?? $row['jenis_objek'] ?? '-';
                                    $alamat_display = $row['alamat_objek_pajak'] ?? $row['alamat'] ?? '-';
                                    $status_display = $row['status_verifikasi'] ?? '-';
                                    $id_objek = isset($row['id_objek_pajak']) ? (int)$row['id_objek_pajak'] : 0;
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($nama_objek_display); ?></td>
                                    <td><?php echo htmlspecialchars($alamat_display); ?></td>
                                    <td><?php echo htmlspecialchars($status_display); ?></td>
                                    <td>
                                        <button class="verifikasi-btn" data-id="<?php echo $id_objek; ?>">Verifikasi</button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align:center;color:#6b7280;">Belum ada objek pajak untuk diverifikasi</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>

    <script>
        // Event listener untuk tombol verifikasi
        document.querySelectorAll('.verifikasi-btn').forEach(button => {
            button.addEventListener('click', function() {
                const idObjekPajak = this.getAttribute('data-id');

                // Konfirmasi dengan SweetAlert
                Swal.fire({
                    title: 'Apakah Anda yakin?',
                    text: 'Anda akan memverifikasi objek pajak ini.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Verifikasi',
                    cancelButtonText: 'Batal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Kirim permintaan ke server untuk memperbarui status verifikasi
                        fetch('verifikasi_pendaftaran_process.php?id=' + idObjekPajak)
                            .then(response => response.json())
                            .then(data => {
                                if (data.status === 'success') {
                                    Swal.fire('Terverifikasi!', 'Objek pajak telah diverifikasi.', 'success')
                                        .then(() => {
                                            location.reload(); // Reload halaman untuk memperbarui tabel
                                        });
                                } else {
                                    Swal.fire('Gagal', 'Terjadi kesalahan saat memverifikasi objek pajak.', 'error');
                                }
                            });
                    }
                });
            });
        });
    </script>
</body>
</html>
