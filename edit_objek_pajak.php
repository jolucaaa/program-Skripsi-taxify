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

// Ambil ID dari query string dan pastikan integer
$id_objek_pajak = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id_objek_pajak <= 0) {
    echo "ID objek pajak tidak valid.";
    exit();
}

// Ambil data objek pajak berdasarkan ID
$sql = "SELECT * FROM Objek_Pajak WHERE id_objek_pajak = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log('prepare failed: ' . $conn->error);
    echo "Terjadi kesalahan server.";
    exit();
}
$stmt->bind_param('i', $id_objek_pajak);
$stmt->execute();
$result = $stmt->get_result();
$objek_pajak = $result ? $result->fetch_assoc() : null;
if (!$objek_pajak) {
    echo "Objek pajak tidak ditemukan.";
    exit();
}

$feedback = '';

$field_meta = [
    'nama_objek' => ['aliases' => ['nama_objek', 'nama_objek_pajak'], 'type' => 's'],
    'jenis_objek' => ['aliases' => ['jenis_objek'], 'type' => 's'],
    'lokasi' => ['aliases' => ['lokasi', 'lokasi_objek'], 'type' => 's'],
    'luas' => ['aliases' => ['luas'], 'type' => 'd'],
    'nilai_objek' => ['aliases' => ['nilai_objek'], 'type' => 'd'],
    'npwpd' => ['aliases' => ['npwpd'], 'type' => 's'],
    'nopd' => ['aliases' => ['nopd'], 'type' => 's'],
    'tahun_pajak' => ['aliases' => ['tahun_pajak'], 'type' => 's'],
    'alamat_objek_pajak' => ['aliases' => ['alamat_objek_pajak', 'alamat'], 'type' => 's'],
    'rt_objek' => ['aliases' => ['rt_objek'], 'type' => 's'],
    'rw_objek' => ['aliases' => ['rw_objek'], 'type' => 's'],
    'provinsi_objek' => ['aliases' => ['provinsi_objek'], 'type' => 's'],
    'kota_objek' => ['aliases' => ['kota_objek', 'kabupaten_objek'], 'type' => 's'],
    'kecamatan_objek' => ['aliases' => ['kecamatan_objek'], 'type' => 's'],
    'kelurahan_objek' => ['aliases' => ['kelurahan_objek'], 'type' => 's'],
];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Ambil input dengan sanitasi dasar
    $form_values = [
        'nama_objek' => isset($_POST['nama_objek']) ? trim($_POST['nama_objek']) : '',
        'jenis_objek' => isset($_POST['jenis_objek']) ? trim($_POST['jenis_objek']) : '',
        'lokasi' => isset($_POST['lokasi']) ? trim($_POST['lokasi']) : '',
        'luas' => isset($_POST['luas']) ? (float)str_replace(',', '.', $_POST['luas']) : 0,
        'nilai_objek' => isset($_POST['nilai_objek']) ? (float)str_replace(',', '.', $_POST['nilai_objek']) : 0,
        'npwpd' => isset($_POST['npwpd']) ? trim($_POST['npwpd']) : '',
        'nopd' => isset($_POST['nopd']) ? trim($_POST['nopd']) : '',
        'tahun_pajak' => isset($_POST['tahun_pajak']) ? trim($_POST['tahun_pajak']) : '',
        'alamat_objek_pajak' => isset($_POST['alamat_objek_pajak']) ? trim($_POST['alamat_objek_pajak']) : '',
        'rt_objek' => isset($_POST['rt_objek']) ? trim($_POST['rt_objek']) : '',
        'rw_objek' => isset($_POST['rw_objek']) ? trim($_POST['rw_objek']) : '',
        'provinsi_objek' => isset($_POST['provinsi_objek']) ? trim($_POST['provinsi_objek']) : '',
        'kota_objek' => isset($_POST['kota_objek']) ? trim($_POST['kota_objek']) : '',
        'kecamatan_objek' => isset($_POST['kecamatan_objek']) ? trim($_POST['kecamatan_objek']) : '',
        'kelurahan_objek' => isset($_POST['kelurahan_objek']) ? trim($_POST['kelurahan_objek']) : '',
    ];

    $update_fields = [];
    $types = '';
    $params = [];

    foreach ($field_meta as $field_key => $meta) {
        $column = resolve_column($objek_pajak, $meta['aliases']);
        if (!$column) {
            continue;
        }

        $update_fields[] = "`{$column}` = ?";
        $types .= $meta['type'];
        $params[] = $form_values[$field_key];
    }

    if (empty($update_fields)) {
        echo "Terjadi kesalahan server: Tidak ada kolom yang dapat diperbarui.";
        exit();
    }

    $update_sql = "UPDATE Objek_Pajak SET " . implode(', ', $update_fields) . " WHERE id_objek_pajak = ?";
    $types .= 'i';
    $params[] = $id_objek_pajak;

    $ustmt = $conn->prepare($update_sql);
    if (!$ustmt) {
        echo "Terjadi kesalahan server: " . htmlspecialchars($conn->error);
        exit();
    }

    bind_dynamic_params($ustmt, $types, $params);

    if ($ustmt->execute()) {
        header("Location: kelola_objek_pajak.php"); // Redirect setelah berhasil
        exit();
    } else {
        $feedback = "Terjadi kesalahan: " . htmlspecialchars($ustmt->error);
    }
}

function esc($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function field_value(string $key, array $objek_pajak, array $aliases = [], string $default = ''): string {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST[$key])) {
            return esc($_POST[$key]);
        }
        return esc($default);
    }

    $search_keys = !empty($aliases) ? $aliases : [$key];
    foreach ($search_keys as $search_key) {
        if (isset($objek_pajak[$search_key])) {
            return esc($objek_pajak[$search_key]);
        }
    }

    return esc($default);
}

function resolve_column(array $row, array $aliases): ?string {
    foreach ($aliases as $alias) {
        if (array_key_exists($alias, $row)) {
            return $alias;
        }
    }
    return null;
}

function bind_dynamic_params(mysqli_stmt $stmt, string $types, array $params): void {
    $bind_params = [];
    $bind_params[] = &$types;
    foreach ($params as $idx => $value) {
        $bind_params[] = &$params[$idx];
    }

    call_user_func_array([$stmt, 'bind_param'], $bind_params);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Objek Pajak</title>
    <link rel="stylesheet" href="style.css">
</head>
<style>
    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        margin: 0;
        padding: 0;
        background: #f5f7fb;
    }
    .container {
        max-width: 900px;
        margin: 40px auto;
        background: #fff;
        padding: 30px;
        border-radius: 12px;
        box-shadow: 0 15px 35px rgba(0, 0, 0, 0.08);
    }
    h2 {
        margin-top: 0;
        text-align: center;
        color: #10316b;
    }
    form {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 20px;
    }
    label {
        font-weight: 600;
        margin-bottom: 6px;
        color: #555;
        display: block;
    }
    input,
    textarea,
    select {
        width: 100%;
        padding: 10px 12px;
        border-radius: 8px;
        border: 1px solid #dcdcdc;
        font-size: 14px;
        transition: border-color 0.2s ease;
        box-sizing: border-box;
    }
    input:focus,
    textarea:focus,
    select:focus {
        outline: none;
        border-color: #246bfd;
        box-shadow: 0 0 0 2px rgba(36, 107, 253, 0.15);
    }
    textarea {
        resize: vertical;
        min-height: 80px;
    }
    .full-width {
        grid-column: 1 / -1;
    }
    .actions {
        grid-column: 1 / -1;
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        margin-top: 10px;
    }
    button,
    a.button-link {
        padding: 12px 24px;
        border: none;
        border-radius: 8px;
        font-size: 14px;
        cursor: pointer;
        font-weight: 600;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
        text-decoration: none;
        text-align: center;
    }
    button {
        background: #246bfd;
        color: #fff;
    }
    button:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 18px rgba(36, 107, 253, 0.25);
    }
    a.button-link {
        background: #e5e9f2;
        color: #10316b;
    }
    .feedback {
        grid-column: 1 / -1;
        padding: 12px 16px;
        border-radius: 8px;
        background: #ffe5e5;
        color: #a80000;
        border: 1px solid #ffb5b5;
    }
</style>
<body>
    <div class="container">
        <h2>Edit Objek Pajak</h2>
        <?php if (!empty($feedback)): ?>
            <div class="feedback"><?php echo $feedback; ?></div>
        <?php endif; ?>
        <form action="edit_objek_pajak.php?id=<?php echo esc($objek_pajak['id_objek_pajak']); ?>" method="POST">
            <div>
                <label for="nama_objek">Nama Objek Pajak</label>
                <input type="text" id="nama_objek" name="nama_objek" value="<?php echo field_value('nama_objek', $objek_pajak, ['nama_objek', 'nama_objek_pajak']); ?>" required>
            </div>

            <div>
                <label for="jenis_objek">Jenis Objek</label>
                <input type="text" id="jenis_objek" name="jenis_objek" value="<?php echo field_value('jenis_objek', $objek_pajak, ['jenis_objek']); ?>" required>
            </div>

            <div>
                <label for="lokasi">Lokasi</label>
                <input type="text" id="lokasi" name="lokasi" value="<?php echo field_value('lokasi', $objek_pajak, ['lokasi', 'lokasi_objek']); ?>" required>
            </div>

            <div>
                <label for="luas">Luas (m²)</label>
                <input type="number" step="0.01" id="luas" name="luas" value="<?php echo field_value('luas', $objek_pajak, ['luas']); ?>" required>
            </div>

            <div>
                <label for="nilai_objek">Nilai Objek (Rp)</label>
                <input type="number" step="0.01" id="nilai_objek" name="nilai_objek" value="<?php echo field_value('nilai_objek', $objek_pajak, ['nilai_objek']); ?>" required>
            </div>

            <div>
                <label for="npwpd">NPWPD</label>
                <input type="text" id="npwpd" name="npwpd" value="<?php echo field_value('npwpd', $objek_pajak, ['npwpd']); ?>" required>
            </div>

            <div>
                <label for="nopd">NOPD</label>
                <input type="text" id="nopd" name="nopd" value="<?php echo field_value('nopd', $objek_pajak, ['nopd']); ?>" required>
            </div>

            <div>
                <label for="tahun_pajak">Tahun Pajak</label>
                <input type="number" id="tahun_pajak" name="tahun_pajak" value="<?php echo field_value('tahun_pajak', $objek_pajak, ['tahun_pajak']); ?>" required>
            </div>

            <div class="full-width">
                <label for="alamat_objek_pajak">Alamat Objek Pajak</label>
                <textarea id="alamat_objek_pajak" name="alamat_objek_pajak" required><?php echo field_value('alamat_objek_pajak', $objek_pajak, ['alamat_objek_pajak', 'alamat']); ?></textarea>
            </div>

            <div>
                <label for="rt_objek">RT</label>
                <input type="text" id="rt_objek" name="rt_objek" value="<?php echo field_value('rt_objek', $objek_pajak, ['rt_objek']); ?>" required>
            </div>

            <div>
                <label for="rw_objek">RW</label>
                <input type="text" id="rw_objek" name="rw_objek" value="<?php echo field_value('rw_objek', $objek_pajak, ['rw_objek']); ?>" required>
            </div>

            <div>
                <label for="provinsi_objek">Provinsi</label>
                <input type="text" id="provinsi_objek" name="provinsi_objek" value="<?php echo field_value('provinsi_objek', $objek_pajak, ['provinsi_objek']); ?>" required>
            </div>

            <div>
                <label for="kota_objek">Kota/Kabupaten</label>
                <input type="text" id="kota_objek" name="kota_objek" value="<?php echo field_value('kota_objek', $objek_pajak, ['kota_objek', 'kabupaten_objek']); ?>" required>
            </div>

            <div>
                <label for="kecamatan_objek">Kecamatan</label>
                <input type="text" id="kecamatan_objek" name="kecamatan_objek" value="<?php echo field_value('kecamatan_objek', $objek_pajak, ['kecamatan_objek']); ?>" required>
            </div>

            <div>
                <label for="kelurahan_objek">Kelurahan</label>
                <input type="text" id="kelurahan_objek" name="kelurahan_objek" value="<?php echo field_value('kelurahan_objek', $objek_pajak, ['kelurahan_objek']); ?>" required>
            </div>

            <div class="actions">
                <a href="kelola_objek_pajak.php" class="button-link">Batal</a>
                <button type="submit">Update</button>
            </div>
        </form>
    </div>
</body>
</html>
