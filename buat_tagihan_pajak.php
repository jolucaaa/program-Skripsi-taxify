<?php
// Instansi pages: use instansi-specific session namespace
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

// Cek apakah pengguna sudah login dan merupakan Instansi
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header("Location: login.php");
    exit();
}

// Ambil data objek pajak yang belum memiliki tagihan
// Gunakan LEFT JOIN untuk menghindari masalah dengan NULL values
$sql = "SELECT op.* 
        FROM Objek_Pajak op
        LEFT JOIN Tagihan_Pajak tp ON op.id_objek_pajak = tp.id_objek_pajak
        WHERE tp.id_tagihan IS NULL
        ORDER BY op.id_objek_pajak DESC";
$result = $conn->query($sql);
$available_objek = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $available_objek[] = $row;
    }
} else {
    error_log('buat_tagihan_pajak query error: ' . $conn->error);
    // Fallback: ambil semua objek pajak jika query gagal
    $sql_fallback = "SELECT * FROM Objek_Pajak ORDER BY id_objek_pajak DESC";
    $result_fallback = $conn->query($sql_fallback);
    if ($result_fallback) {
        while ($row = $result_fallback->fetch_assoc()) {
            $available_objek[] = $row;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Ambil data dari form
    $id_objek_pajak = isset($_POST['id_objek_pajak']) ? (int)$_POST['id_objek_pajak'] : 0;
    $jumlah_pajak = isset($_POST['jumlah_pajak']) ? (float)$_POST['jumlah_pajak'] : 0;
    $tanggal_jatuh_tempo = isset($_POST['tanggal_jatuh_tempo']) ? trim($_POST['tanggal_jatuh_tempo']) : '';

    if ($id_objek_pajak <= 0 || $jumlah_pajak <= 0 || empty($tanggal_jatuh_tempo)) {
        echo "<script>alert('Data tidak valid!'); window.location.href = 'buat_tagihan_pajak.php';</script>";
        exit();
    }

    // Ambil id_wajib_pajak dari Objek_Pajak
    // PENTING: Tagihan_Pajak.id_wajib_pajak harus merujuk ke Wajib_Pajak.id_wajib_pajak, bukan Users.id_user
    $sql_objek = "SELECT op.id_wajib_pajak, wp.id_wajib_pajak as wp_id, wp.email, wp.nama 
                  FROM Objek_Pajak op 
                  LEFT JOIN Wajib_Pajak wp ON op.id_wajib_pajak = wp.id_wajib_pajak 
                  WHERE op.id_objek_pajak = ?";
    $stmt = $conn->prepare($sql_objek);
    $stmt->bind_param('i', $id_objek_pajak);
    $stmt->execute();
    $result_objek = $stmt->get_result();
    
    if (!$result_objek || $result_objek->num_rows == 0) {
        echo "<script>alert('Objek pajak tidak ditemukan!'); window.location.href = 'buat_tagihan_pajak.php';</script>";
        exit();
    }
    
    $row_objek = $result_objek->fetch_assoc();
    $id_wajib_pajak_from_objek = $row_objek['id_wajib_pajak'];
    $wp_id_from_join = $row_objek['wp_id'] ?? null;
    $email_wajib_pajak = $row_objek['email'] ?? null;
    
    // Validasi: Pastikan id_wajib_pajak ada di tabel Wajib_Pajak
    $id_wajib_pajak_for_tagihan = null;
    
    // Jika wp_id dari JOIN ada, berarti id_wajib_pajak valid di Wajib_Pajak
    if ($wp_id_from_join !== null) {
        $id_wajib_pajak_for_tagihan = (int)$wp_id_from_join;
    } else {
        // Jika tidak ada di Wajib_Pajak, cek apakah id_wajib_pajak dari objek valid
        $check_wp = $conn->prepare("SELECT id_wajib_pajak FROM Wajib_Pajak WHERE id_wajib_pajak = ? LIMIT 1");
        if ($check_wp && $id_wajib_pajak_from_objek) {
            $check_wp->bind_param('i', $id_wajib_pajak_from_objek);
            $check_wp->execute();
            $check_result = $check_wp->get_result();
            if ($check_result && $check_result->num_rows > 0) {
                $id_wajib_pajak_for_tagihan = (int)$id_wajib_pajak_from_objek;
            }
            $check_wp->close();
        }
    }
    
    // Jika masih tidak ditemukan, coba buat Wajib_Pajak baru berdasarkan email (jika ada)
    if ($id_wajib_pajak_for_tagihan === null && !empty($email_wajib_pajak)) {
        // Cek apakah sudah ada Wajib_Pajak dengan email tersebut
        $check_email = $conn->prepare("SELECT id_wajib_pajak FROM Wajib_Pajak WHERE email = ? LIMIT 1");
        if ($check_email) {
            $check_email->bind_param('s', $email_wajib_pajak);
            $check_email->execute();
            $check_email_result = $check_email->get_result();
            if ($check_email_result && $check_email_result->num_rows > 0) {
                $wp_row = $check_email_result->fetch_assoc();
                $id_wajib_pajak_for_tagihan = (int)$wp_row['id_wajib_pajak'];
            }
            $check_email->close();
        }
    }
    
    // Jika masih tidak ditemukan, gunakan id_wajib_pajak dari objek (asumsi sudah valid)
    if ($id_wajib_pajak_for_tagihan === null && $id_wajib_pajak_from_objek) {
        $id_wajib_pajak_for_tagihan = (int)$id_wajib_pajak_from_objek;
    }
    
    // Validasi akhir: Pastikan id_wajib_pajak_for_tagihan tidak NULL dan valid di Wajib_Pajak
    if ($id_wajib_pajak_for_tagihan === null || $id_wajib_pajak_for_tagihan <= 0) {
        echo "<script>alert('Gagal: Objek pajak tidak memiliki data Wajib Pajak yang valid. Pastikan objek pajak sudah terhubung dengan data Wajib Pajak.'); window.location.href = 'buat_tagihan_pajak.php';</script>";
        exit();
    }
    
    // Final validation: Pastikan id_wajib_pajak benar-benar ada di tabel Wajib_Pajak
    $final_check = $conn->prepare("SELECT id_wajib_pajak FROM Wajib_Pajak WHERE id_wajib_pajak = ? LIMIT 1");
    if ($final_check) {
        $final_check->bind_param('i', $id_wajib_pajak_for_tagihan);
        $final_check->execute();
        $final_check_result = $final_check->get_result();
        if (!$final_check_result || $final_check_result->num_rows == 0) {
            $final_check->close();
            echo "<script>alert('Gagal: ID Wajib Pajak tidak ditemukan di database. Pastikan objek pajak sudah terhubung dengan data Wajib Pajak yang valid.'); window.location.href = 'buat_tagihan_pajak.php';</script>";
            exit();
        }
        $final_check->close();
    }
    
    $stmt->close();

    // Masukkan tagihan pajak ke tabel Tagihan_Pajak
    // PENTING: id_wajib_pajak harus merujuk ke Wajib_Pajak.id_wajib_pajak yang valid
    $sql_tagihan = "INSERT INTO Tagihan_Pajak (id_wajib_pajak, id_objek_pajak, jumlah_pajak, tanggal_jatuh_tempo, status_pembayaran)
                    VALUES (?, ?, ?, ?, 'Belum Lunas')";
    $stmt_tagihan = $conn->prepare($sql_tagihan);
    
    if (!$stmt_tagihan) {
        echo "<script>alert('Gagal menyiapkan query: " . htmlspecialchars($conn->error) . "'); window.location.href = 'buat_tagihan_pajak.php';</script>";
        exit();
    }
    
    $stmt_tagihan->bind_param('iids', $id_wajib_pajak_for_tagihan, $id_objek_pajak, $jumlah_pajak, $tanggal_jatuh_tempo);

    if ($stmt_tagihan->execute()) {
        echo "<script>alert('Tagihan Pajak Berhasil Dibuat!'); window.location.href = 'kelola_objek_pajak.php';</script>";
    } else {
        echo "<script>alert('Gagal membuat tagihan: " . htmlspecialchars($stmt_tagihan->error) . "'); window.location.href = 'buat_tagihan_pajak.php';</script>";
    }
    
    $stmt_tagihan->close();
}

function esc($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Tagihan Pajak</title>
    <link rel="stylesheet" href="style.css">
</head>
<style>
    body {
        margin: 0;
        padding: 0;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background: #f4f6fb;
        color: #1f2937;
    }
    .page {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 24px;
        box-sizing: border-box;
    }
    .card {
        background: #fff;
        width: 100%;
        max-width: 720px;
        padding: 32px;
        border-radius: 16px;
        box-shadow: 0 20px 40px rgba(15, 23, 42, 0.08);
    }
    .card-header {
        text-align: center;
        margin-bottom: 30px;
    }
    .card-header h2 {
        margin: 0;
        font-size: 26px;
        color: #0f172a;
    }
    .card-header p {
        margin: 8px 0 0;
        color: #6b7280;
    }
    form {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 20px;
    }
    .full-width {
        grid-column: 1 / -1;
    }
    label {
        display: block;
        font-weight: 600;
        margin-bottom: 6px;
        color: #4b5563;
    }
    select,
    input[type="number"],
    input[type="date"] {
        width: 100%;
        padding: 11px 14px;
        border-radius: 10px;
        border: 1px solid #d1d5db;
        font-size: 14px;
        background: #fff;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
        box-sizing: border-box;
    }
    select:focus,
    input[type="number"]:focus,
    input[type="date"]:focus {
        outline: none;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
    }
    .note {
        grid-column: 1 / -1;
        padding: 12px 16px;
        border-radius: 10px;
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
        font-size: 14px;
    }
    .actions {
        grid-column: 1 / -1;
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        margin-top: 10px;
    }
    .btn {
        padding: 12px 26px;
        border-radius: 10px;
        border: none;
        cursor: pointer;
        font-size: 15px;
        font-weight: 600;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .btn-primary {
        background: linear-gradient(135deg, #2563eb, #1d4ed8);
        color: #fff;
    }
    .btn-primary:disabled {
        opacity: 0.5;
        cursor: not-allowed;
        box-shadow: none;
        transform: none;
    }
    .btn-primary:not(:disabled):hover {
        transform: translateY(-1px);
        box-shadow: 0 12px 25px rgba(37, 99, 235, 0.35);
    }
    .btn-link {
        background: #e5e7eb;
        color: #1f2937;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
</style>
<body>
    <div class="page">
        <div class="card">
            <div class="card-header">
                <h2>Buat Tagihan Pajak</h2>
                <p>Terbitkan tagihan baru untuk objek pajak yang belum memiliki tagihan aktif.</p>
            </div>

            <?php if (empty($available_objek)): ?>
                <div class="note">
                    Semua objek pajak sudah memiliki tagihan. Tambahkan objek baru atau hapus tagihan lama untuk melanjutkan.
                </div>
            <?php endif; ?>

            <form action="buat_tagihan_pajak.php" method="POST">
                <div class="full-width">
                    <label for="id_objek_pajak">Pilih Objek Pajak</label>
                    <select name="id_objek_pajak" id="id_objek_pajak" <?php echo empty($available_objek) ? 'disabled' : 'required'; ?>>
                        <option value="">-- Pilih Objek Pajak --</option>
                        <?php foreach ($available_objek as $row): ?>
                            <?php
                                // Gunakan jenis_objek sebagai nama (sesuai schema database)
                                $nama = $row['jenis_objek'] ?? $row['nama_objek'] ?? $row['nama_objek_pajak'] ?? 'Objek Pajak';
                                $alamat = $row['alamat_objek_pajak'] ?? $row['lokasi'] ?? $row['alamat'] ?? 'Alamat belum tersedia';
                                // Potong alamat jika terlalu panjang
                                if (strlen($alamat) > 50) {
                                    $alamat = substr($alamat, 0, 47) . '...';
                                }
                            ?>
                            <option value="<?php echo esc($row['id_objek_pajak']); ?>">
                                <?php echo esc($nama); ?> (<?php echo esc($alamat); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="jumlah_pajak">Jumlah Pajak (Rp)</label>
                    <input type="number" min="0" step="1000" name="jumlah_pajak" id="jumlah_pajak" placeholder="cth. 1500000" required <?php echo empty($available_objek) ? 'disabled' : ''; ?>>
                </div>

                <div>
                    <label for="tanggal_jatuh_tempo">Tanggal Jatuh Tempo</label>
                    <input type="date" name="tanggal_jatuh_tempo" id="tanggal_jatuh_tempo" required <?php echo empty($available_objek) ? 'disabled' : ''; ?>>
                </div>

                <div class="actions">
                    <a href="kelola_objek_pajak.php" class="btn btn-link">Kembali</a>
                    <button type="submit" class="btn btn-primary" <?php echo empty($available_objek) ? 'disabled' : ''; ?>>Buat Tagihan</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>

