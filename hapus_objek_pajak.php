<?php
session_start();
include 'includes/db_connection.php';

// Cek apakah pengguna sudah login dan merupakan Instansi
if (!isset($_SESSION['username']) || $_SESSION['role'] != 'Instansi') {
    header("Location: login.php");
    exit();
}

if (isset($_GET['id'])) {
    $id_objek_pajak = (int) $_GET['id'];

    if ($id_objek_pajak <= 0) {
        echo "ID objek pajak tidak valid.";
        exit();
    }

    $conn->begin_transaction();

    try {
        // Hapus seluruh tagihan yang masih terkait dengan objek ini terlebih dahulu
        $delete_tagihan_sql = "DELETE FROM tagihan_pajak WHERE id_objek_pajak = ?";
        $tagihan_stmt = $conn->prepare($delete_tagihan_sql);
        if (!$tagihan_stmt) {
            throw new Exception("Gagal mempersiapkan penghapusan tagihan: " . $conn->error);
        }
        $tagihan_stmt->bind_param('i', $id_objek_pajak);
        if (!$tagihan_stmt->execute()) {
            throw new Exception("Gagal menghapus tagihan terkait: " . $tagihan_stmt->error);
        }

        // Baru hapus data objek pajak
        $sql = "DELETE FROM Objek_Pajak WHERE id_objek_pajak = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Gagal mempersiapkan penghapusan objek: " . $conn->error);
        }
        $stmt->bind_param('i', $id_objek_pajak);
        if (!$stmt->execute()) {
            throw new Exception("Terjadi kesalahan saat menghapus objek pajak: " . $stmt->error);
        }

        $conn->commit();
        header("Location: kelola_objek_pajak.php"); // Redirect setelah berhasil
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        echo "Terjadi kesalahan: " . htmlspecialchars($e->getMessage());
    }
} else {
    echo "ID objek pajak tidak ditemukan.";
}
?>
