<?php
// Instansi session namespace
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

// Only allow Instansi
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header("Location: login_instansi.php");
    exit();
}

// Fetch all Wajib Pajak for dropdown
$wp = $conn->query("SELECT id_wajib_pajak, nama, email FROM Wajib_Pajak ORDER BY nama");
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_wajib_pajak = isset($_POST['id_wajib_pajak']) ? (int)$_POST['id_wajib_pajak'] : 0;
    $jenis_notifikasi = isset($_POST['jenis_notifikasi']) ? trim($_POST['jenis_notifikasi']) : '';
    $isi_notifikasi = isset($_POST['isi_notifikasi']) ? trim($_POST['isi_notifikasi']) : '';
    $tanggal_notifikasi = date('Y-m-d');
    if ($id_wajib_pajak > 0 && $jenis_notifikasi && $isi_notifikasi) {
        $stmt = $conn->prepare("INSERT INTO Notifikasi (id_wajib_pajak, jenis_notifikasi, tanggal_notifikasi, isi_notifikasi) VALUES (?, ?, ?, ?)");
        $stmt->bind_param('isss', $id_wajib_pajak, $jenis_notifikasi, $tanggal_notifikasi, $isi_notifikasi);
        if ($stmt->execute()) {
            $success = 'Notifikasi berhasil dikirim!';
        } else {
            $error = 'Gagal mengirim notifikasi: ' . htmlspecialchars($stmt->error);
        }
        $stmt->close();
    } else {
        $error = 'Semua field wajib diisi.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kirim Notifikasi ke Wajib Pajak</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<div class="container" style="padding:24px;max-width:600px;">
    <div class="page-header"><h2>Kirim Notifikasi ke Wajib Pajak</h2></div>
    <?php if ($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>
    <form method="post" class="section-card">
        <label for="id_wajib_pajak">Pilih Wajib Pajak:</label>
        <select name="id_wajib_pajak" id="id_wajib_pajak" required>
            <option value="">-- Pilih --</option>
            <?php if ($wp) while ($row = $wp->fetch_assoc()): ?>
                <option value="<?php echo $row['id_wajib_pajak']; ?>"><?php echo htmlspecialchars($row['nama'] . ' (' . $row['email'] . ')'); ?></option>
            <?php endwhile; ?>
        </select>
        <label for="jenis_notifikasi">Jenis Notifikasi:</label>
        <input type="text" name="jenis_notifikasi" id="jenis_notifikasi" required>
        <label for="isi_notifikasi">Isi Notifikasi:</label>
        <textarea name="isi_notifikasi" id="isi_notifikasi" rows="4" required></textarea>
        <button type="submit" class="btn-primary" style="margin-top:12px;">Kirim Notifikasi</button>
    </form>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
