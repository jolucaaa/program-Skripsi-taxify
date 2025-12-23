<?php
// Instansi session namespace
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    http_response_code(403);
    echo 'Forbidden';
    exit();
}

// Respect instansi scope if available
$instansi_id = isset($_SESSION['instansi_id']) ? (int)$_SESSION['instansi_id'] : null;
$checkCol = $conn->query("SHOW COLUMNS FROM Objek_Pajak LIKE 'id_instansi'");

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=tagihan_export_' . date('Ymd_His') . '.csv');

$out = fopen('php://output', 'w');
fputcsv($out, ['ID Tagihan','Nama Objek','Alamat Objek','Jumlah Pajak','Tanggal Jatuh Tempo','Status']);

if ($checkCol && $checkCol->num_rows > 0 && $instansi_id) {
    $stmt = $conn->prepare("SELECT tp.id_tagihan, op.jenis_objek AS nama_objek, op.alamat_objek_pajak, tp.jumlah_pajak, tp.tanggal_jatuh_tempo, tp.status_pembayaran
        FROM Tagihan_Pajak tp JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak WHERE op.id_instansi = ? ORDER BY tp.tanggal_jatuh_tempo ASC");
    $stmt->bind_param('i', $instansi_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [ $r['id_tagihan'], $r['nama_objek'], $r['alamat_objek_pajak'], $r['jumlah_pajak'], $r['tanggal_jatuh_tempo'], $r['status_pembayaran'] ]);
    }
    $stmt->close();
} else {
    $sql = "SELECT tp.id_tagihan, op.jenis_objek AS nama_objek, op.alamat_objek_pajak, tp.jumlah_pajak, tp.tanggal_jatuh_tempo, tp.status_pembayaran FROM Tagihan_Pajak tp JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak ORDER BY tp.tanggal_jatuh_tempo ASC";
    $res = $conn->query($sql);
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [ $r['id_tagihan'], $r['nama_objek'], $r['alamat_objek_pajak'], $r['jumlah_pajak'], $r['tanggal_jatuh_tempo'], $r['status_pembayaran'] ]);
    }
}

fclose($out);
exit();

?>
