<?php
$servername = "localhost";
$username = "root";  // Default username untuk XAMPP
$password = "";      // Default password untuk XAMPP (kosong)
$dbname = "pajak_manajemen"; // Nama database yang Anda buat di phpMyAdmin

// Membuat koneksi
$conn = new mysqli($servername, $username, $password, $dbname);

// Mengecek koneksi
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}
?>
