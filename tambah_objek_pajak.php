<?php
// Instansi pages should use a dedicated session name
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

// Cek apakah pengguna sudah login dan merupakan Instansi
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama_objek = $_POST['nama_objek'];
    $jenis_objek = $_POST['jenis_objek'];
    $lokasi = $_POST['lokasi'];
    $luas = $_POST['luas'];
    $nilai_objek = $_POST['nilai_objek'];
    $npwpd = $_POST['npwpd'];
    $nopd = $_POST['nopd'];
    $tahun_pajak = $_POST['tahun_pajak'];
    $alamat_objek_pajak = $_POST['alamat_objek_pajak'];
    $rt_objek = $_POST['rt_objek'];
    $rw_objek = $_POST['rw_objek'];
    $provinsi_objek = $_POST['provinsi_objek'];
    $kota_objek = $_POST['kota_objek'];
    $kecamatan_objek = $_POST['kecamatan_objek'];
    $kelurahan_objek = $_POST['kelurahan_objek'];

        // Note: the database schema for `Objek_Pajak` does not include a `nama_objek` column
        // Store the provided object name into the existing `jenis_objek` (or use the
        // form's `jenis_objek` if it's intended to represent the type). We'll insert
        // into the existing columns only to avoid "Unknown column 'nama_objek'" errors.
        $sql = "INSERT INTO Objek_Pajak (jenis_objek, lokasi, luas, nilai_objek, npwpd, nopd, tahun_pajak, alamat_objek_pajak, rt_objek, rw_objek, provinsi_objek, kota_objek, kecamatan_objek, kelurahan_objek)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);
        // Bind parameters for the 14 columns above.
        // Types: jenis_objek(s), lokasi(s), luas(d), nilai_objek(d), npwpd(s), nopd(s),
        // tahun_pajak(i), alamat_objek_pajak(s), rt_objek(s), rw_objek(s), provinsi_objek(s), kota_objek(s), kecamatan_objek(s), kelurahan_objek(s)
        $types = 'ssddssisssssss';
        $stmt->bind_param($types, $jenis_objek, $lokasi, $luas, $nilai_objek, $npwpd, $nopd, $tahun_pajak, $alamat_objek_pajak, $rt_objek, $rw_objek, $provinsi_objek, $kota_objek, $kecamatan_objek, $kelurahan_objek);
    
    if ($stmt->execute()) {
        header("Location: kelola_objek_pajak.php"); // Redirect setelah berhasil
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
    <title>Tambah Objek Pajak</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <h2>Tambah Objek Pajak</h2>
        
        <form action="tambah_objek_pajak.php" method="POST">
            <label for="nama_objek">Nama Objek Pajak:</label>
            <input type="text" id="nama_objek" name="nama_objek" required><br>

            <label for="jenis_objek">Jenis Objek:</label>
            <input type="text" id="jenis_objek" name="jenis_objek" required><br>

            <label for="lokasi">Lokasi:</label>
            <input type="text" id="lokasi" name="lokasi" required><br>

            <label for="luas">Luas (m2):</label>
            <input type="number" id="luas" name="luas" required><br>

            <label for="nilai_objek">Nilai Objek (Rp):</label>
            <input type="number" id="nilai_objek" name="nilai_objek" required><br>

            <label for="npwpd">NPWPD:</label>
            <input type="text" id="npwpd" name="npwpd" required><br>

            <label for="nopd">NOPD:</label>
            <input type="text" id="nopd" name="nopd" required><br>

            <label for="tahun_pajak">Tahun Pajak:</label>
            <input type="number" id="tahun_pajak" name="tahun_pajak" required><br>

            <label for="alamat_objek_pajak">Alamat Objek Pajak:</label>
            <input type="text" id="alamat_objek_pajak" name="alamat_objek_pajak" required><br>

            <label for="rt_objek">RT Objek:</label>
            <input type="text" id="rt_objek" name="rt_objek" required><br>

            <label for="rw_objek">RW Objek:</label>
            <input type="text" id="rw_objek" name="rw_objek" required><br>

            <label for="provinsi_objek">Provinsi Objek:</label>
            <input type="text" id="provinsi_objek" name="provinsi_objek" required><br>

            <label for="kota_objek">Kota Objek:</label>
            <input type="text" id="kota_objek" name="kota_objek" required><br>

            <label for="kecamatan_objek">Kecamatan Objek:</label>
            <input type="text" id="kecamatan_objek" name="kecamatan_objek" required><br>

            <label for="kelurahan_objek">Kelurahan Objek:</label>
            <input type="text" id="kelurahan_objek" name="kelurahan_objek" required><br>

            <button type="submit">Simpan</button>
        </form>
    </div>
</body>
</html>

