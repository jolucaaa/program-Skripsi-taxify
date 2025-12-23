<?php
// Instansi area: use instansi session namespace
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header('Location: login_instansi.php');
    exit();
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: kelola_tagihan_pajak.php');
    exit();
}

// POST save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (empty($csrf) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf)) {
        die('Invalid CSRF token');
    }
    $id_post = isset($_POST['id_tagihan']) ? (int)$_POST['id_tagihan'] : 0;
    $jumlah = isset($_POST['jumlah_pajak']) ? floatval(str_replace(',', '.', $_POST['jumlah_pajak'])) : 0;
    $jatuh = isset($_POST['tanggal_jatuh_tempo']) ? $_POST['tanggal_jatuh_tempo'] : null;
    if ($id_post && $jumlah > 0) {
        $up = $conn->prepare("UPDATE Tagihan_Pajak SET jumlah_pajak = ?, tanggal_jatuh_tempo = ? WHERE id_tagihan = ?");
        if ($up) {
            $up->bind_param('dsi', $jumlah, $jatuh, $id_post);
            $up->execute();
            $up->close();
        }
    }
    header('Location: kelola_tagihan_pajak.php');
    exit();
}

// Fetch current data
$stmt = $conn->prepare("SELECT id_tagihan, jumlah_pajak, tanggal_jatuh_tempo FROM Tagihan_Pajak WHERE id_tagihan = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
if (!($res && $res->num_rows > 0)) {
    $stmt->close();
    header('Location: kelola_tagihan_pajak.php');
    exit();
}
$row = $res->fetch_assoc();
$stmt->close();

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Tagihan</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style> .form-row{max-width:720px;margin:24px auto;} label{display:block;margin-bottom:8px;} input{padding:8px 10px;width:100%;border:1px solid #d1d5db;border-radius:6px;} .btn{padding:10px 14px;background:#2563eb;color:#fff;border:0;border-radius:8px;cursor:pointer;} </style>
</head>
<body>
    <div class="container" style="padding:24px;">
        <h2>Edit Tagihan #<?php echo htmlspecialchars($row['id_tagihan']); ?></h2>
        <form method="POST" action="edit_tagihan.php?id=<?php echo (int)$id; ?>">
            <input type="hidden" name="id_tagihan" value="<?php echo (int)$row['id_tagihan']; ?>">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <div class="form-row">
                <label>Jumlah Pajak</label>
                <input type="text" name="jumlah_pajak" value="<?php echo htmlspecialchars($row['jumlah_pajak']); ?>">
            </div>
            <div class="form-row">
                <label>Tanggal Jatuh Tempo</label>
                <input type="date" name="tanggal_jatuh_tempo" value="<?php echo htmlspecialchars($row['tanggal_jatuh_tempo']); ?>">
            </div>
            <div style="max-width:720px;margin:24px auto;">
                <button class="btn" type="submit">Simpan Perubahan</button>
                <a href="kelola_tagihan_pajak.php" style="margin-left:12px;">Batal</a>
            </div>
        </form>
    </div>
</body>
</html>
