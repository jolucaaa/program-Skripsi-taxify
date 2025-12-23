<?php
include 'includes/db_connection.php';

if (isset($_GET['id'])) {
    $id_objek_pajak = $_GET['id'];

    // Perbarui status verifikasi objek pajak
    $sql = "UPDATE Objek_Pajak SET status_verifikasi = 'Terverifikasi' WHERE id_objek_pajak = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $id_objek_pajak);

    if ($stmt->execute()) {
        // Kirimkan response sukses
        echo json_encode(['status' => 'success']);
    } else {
        // Kirimkan response error
        echo json_encode(['status' => 'error']);
    }

    $stmt->close();
}
