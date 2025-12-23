<?php
// Instansi area: prefer instansi-specific session
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header('Location: login_instansi.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: kelola_tagihan_pajak.php');
    exit();
}

$csrf = $_POST['csrf_token'] ?? '';
if (empty($csrf) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf)) {
    die('Invalid CSRF token');
}

$id = isset($_POST['id_tagihan']) ? (int)$_POST['id_tagihan'] : 0;
if ($id <= 0) {
    header('Location: kelola_tagihan_pajak.php');
    exit();
}

// Ownership check: ensure the tagihan exists and belongs to an objek
$check = $conn->prepare("SELECT tp.id_tagihan FROM Tagihan_Pajak tp JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak WHERE tp.id_tagihan = ? LIMIT 1");
if ($check) {
    $check->bind_param('i', $id);
    $check->execute();
    $res = $check->get_result();
    if (!($res && $res->num_rows > 0)) {
        $check->close();
        header('Location: kelola_tagihan_pajak.php');
        exit();
    }
    $check->close();
}

$up = $conn->prepare("UPDATE Tagihan_Pajak SET status_pembayaran = 'Lunas' WHERE id_tagihan = ?");
if ($up) {
    $up->bind_param('i', $id);
    $up->execute();
    $up->close();
}

header('Location: kelola_tagihan_pajak.php');
exit();

