-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 20 Nov 2025 pada 05.25
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `pajak_manajemen`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `dokumen`
--

CREATE TABLE `dokumen` (
  `id_dokumen` int(11) NOT NULL,
  `id_wajib_pajak` int(11) DEFAULT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` text NOT NULL,
  `metode_penyampaian` enum('web_bapenda','email') NOT NULL,
  `tanggal_upload` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `keluhan`
--

CREATE TABLE `keluhan` (
  `id_keluhan` int(11) NOT NULL,
  `id_wajib_pajak` int(11) DEFAULT NULL,
  `keluhan` text DEFAULT NULL,
  `tanggal_keluhan` date DEFAULT NULL,
  `status_keluhan` enum('Diterima','Proses','Selesai') DEFAULT NULL,
  `id_objek_pajak` int(11) DEFAULT NULL,
  `deskripsi_keluhan` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `notifikasi`
--

CREATE TABLE `notifikasi` (
  `id_notifikasi` int(11) NOT NULL,
  `id_wajib_pajak` int(11) DEFAULT NULL,
  `jenis_notifikasi` varchar(100) DEFAULT NULL,
  `tanggal_notifikasi` date DEFAULT NULL,
  `isi_notifikasi` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `objek_pajak`
--

CREATE TABLE `objek_pajak` (
  `id_objek_pajak` int(11) NOT NULL,
  `id_wajib_pajak` int(11) DEFAULT NULL,
  `jenis_objek` varchar(100) DEFAULT NULL,
  `lokasi` text DEFAULT NULL,
  `luas` decimal(10,2) DEFAULT NULL,
  `nilai_objek` decimal(10,2) DEFAULT NULL,
  `npwpd` varchar(20) NOT NULL,
  `nopd` varchar(20) NOT NULL,
  `tahun_pajak` int(11) NOT NULL,
  `alamat_objek_pajak` text NOT NULL,
  `rt_objek` varchar(10) NOT NULL,
  `rw_objek` varchar(10) NOT NULL,
  `provinsi_objek` varchar(100) NOT NULL,
  `kota_objek` varchar(100) NOT NULL,
  `kecamatan_objek` varchar(100) NOT NULL,
  `kelurahan_objek` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `objek_pajak`
--

INSERT INTO `objek_pajak` (`id_objek_pajak`, `id_wajib_pajak`, `jenis_objek`, `lokasi`, `luas`, `nilai_objek`, `npwpd`, `nopd`, `tahun_pajak`, `alamat_objek_pajak`, `rt_objek`, `rw_objek`, `provinsi_objek`, `kota_objek`, `kecamatan_objek`, `kelurahan_objek`) VALUES
(1, 6, 'Tanah dan Bangunan Perkantoran', NULL, NULL, NULL, '317501230100', '3175012301', 2022, 'Samudra Oxford II No 62, RT.1/RW.6,', '02', '03', 'DKI Jakarta', 'Jakarta utara', 'Gambir', 'Kemayoran');

-- --------------------------------------------------------

--
-- Struktur dari tabel `pembayaran_pajak`
--

CREATE TABLE `pembayaran_pajak` (
  `id_pembayaran` int(11) NOT NULL,
  `id_tagihan` int(11) DEFAULT NULL,
  `jumlah_bayar` decimal(10,2) DEFAULT NULL,
  `tanggal_bayar` date DEFAULT NULL,
  `metode_pembayaran` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `tagihan_pajak`
--

CREATE TABLE `tagihan_pajak` (
  `id_tagihan` int(11) NOT NULL,
  `id_wajib_pajak` int(11) DEFAULT NULL,
  `id_objek_pajak` int(11) DEFAULT NULL,
  `jumlah_pajak` decimal(10,2) DEFAULT NULL,
  `tanggal_jatuh_tempo` date DEFAULT NULL,
  `status_pembayaran` enum('Lunas','Belum Lunas') DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id_user` int(11) NOT NULL,
  `username` varchar(100) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `role` enum('Instansi','Wajib Pajak') NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `nomor_telepon` varchar(20) DEFAULT NULL,
  `nik` varchar(20) NOT NULL,
  `alamat_wajib_pajak` text NOT NULL,
  `provinsi_wajib_pajak` varchar(100) NOT NULL,
  `kota_wajib_pajak` varchar(100) NOT NULL,
  `kecamatan_wajib_pajak` varchar(100) NOT NULL,
  `kelurahan_wajib_pajak` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id_user`, `username`, `password`, `role`, `email`, `nomor_telepon`, `nik`, `alamat_wajib_pajak`, `provinsi_wajib_pajak`, `kota_wajib_pajak`, `kecamatan_wajib_pajak`, `kelurahan_wajib_pajak`) VALUES
(1, 'Jonathan', '$2y$10$A8EZJdUPLRgcX/2meJSb1OzSAIvSvRSSPE0AkBEO9dXZWtRw3xTdy', 'Wajib Pajak', 'jocas030804@gmail.com', '085779000104', '', '', '', '', '', ''),
(2, 'iko', '$2y$10$c7Ird0ryGqEXGX/j6LTQ/u0/qXOH639fLqSKPYNDNJ2gReCTl2L0i', 'Wajib Pajak', 'jocas030804@gmail.com', '085779000104', '', '', '', '', '', ''),
(3, 'taxify', '$2y$10$yjNgHlebg0NJaL/ZsvTz6OXlU8PowTXia3cMmGOhC7P/bUAYQg2o6', 'Wajib Pajak', 'taxify@gmail.com', '09123456786', '', '', '', '', '', ''),
(4, 'jocas', '$2y$10$TC7Z7f77bAX7.ajhaoGB1OG3jbBYnTvq6A99PxuoiQcNYZshfxbA.', 'Wajib Pajak', 'coba1@gmail.com', '0192987381829', '', '', '', '', '', ''),
(5, 'kuapajak', '$2y$10$oM.mHfd.WwKk79CVumeuQO1ZWd2jG7sWCIJFJWahhNwZn5XhH/gkO', 'Wajib Pajak', 'kua384', '091829394944', '', '', '', '', '', '');

-- --------------------------------------------------------

--
-- Struktur dari tabel `users_instansi`
--

CREATE TABLE `users_instansi` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('Instansi','Wajib Pajak') NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users_instansi`
--

INSERT INTO `users_instansi` (`id`, `username`, `password`, `role`, `email`, `full_name`, `created_at`) VALUES
(1, 'admin_instansi_1', '$2y$10$QhVf7r99fVJhAeX1drbf8U7JlEwJf50lb9QakKZnXiNJfM3hjHP4C', 'Instansi', 'admin1@instansi.com', 'Admin Instansi 1', '2025-11-20 04:23:23'),
(2, 'admin_instansi_2', '$2y$10$Bd99L5d5RH5l6RP8TnD8vGO.Jxo4QFkAk5sJfPYQ3zQ3T7z12q7wO', 'Instansi', 'admin2@instansi.com', 'Admin Instansi 2', '2025-11-20 04:23:23'),
(3, 'admin_instansi_3', '$2y$10$w9fKnYmD6T2YjH9IH5lqse7HRnq2xjsfpG3dVJXvK0O/Nqxu3Z0Ii', 'Instansi', 'admin3@instansi.com', 'Admin Instansi 3', '2025-11-20 04:23:23'),
(4, 'admin_instansi_4', '$2y$10$h8RQxLZ9/vc1XrrU.QjOlk/qfi7B5.WfcS3cczd2Eci2yVsUszzdK', 'Instansi', 'admin4@instansi.com', 'Admin Instansi 4', '2025-11-20 04:23:23'),
(5, 'admin_instansi_5', '$2y$10$EwJrdv1g1ZB7xV5eZZJrQ.k5gXMGSXjFubB3F8AWovB88LiyUtMi.', 'Instansi', 'admin5@instansi.com', 'Admin Instansi 5', '2025-11-20 04:23:23'),
(6, 'admin_instansi_6', '$2y$10$pl7KL6QfXt8ZkmU1gtbw0qdrlE8iEkU2dhzdPfwxyHrc64ZalXyZ.', 'Instansi', 'admin6@instansi.com', 'Admin Instansi 6', '2025-11-20 04:23:23');

-- --------------------------------------------------------

--
-- Struktur dari tabel `wajib_pajak`
--

CREATE TABLE `wajib_pajak` (
  `id_wajib_pajak` int(11) NOT NULL,
  `nama` varchar(255) DEFAULT NULL,
  `npwp` varchar(20) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `nomor_telepon` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `wajib_pajak`
--

INSERT INTO `wajib_pajak` (`id_wajib_pajak`, `nama`, `npwp`, `alamat`, `email`, `nomor_telepon`) VALUES
(6, 'Lukas Santoso', '317501230100', 'Samudra Oxford II No 62, RT.1/RW.6,', 'email@divi.web.id', '085779000104');

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `dokumen`
--
ALTER TABLE `dokumen`
  ADD PRIMARY KEY (`id_dokumen`),
  ADD KEY `id_wajib_pajak` (`id_wajib_pajak`);

--
-- Indeks untuk tabel `keluhan`
--
ALTER TABLE `keluhan`
  ADD PRIMARY KEY (`id_keluhan`),
  ADD KEY `id_wajib_pajak` (`id_wajib_pajak`),
  ADD KEY `id_objek_pajak` (`id_objek_pajak`);

--
-- Indeks untuk tabel `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD PRIMARY KEY (`id_notifikasi`),
  ADD KEY `id_wajib_pajak` (`id_wajib_pajak`);

--
-- Indeks untuk tabel `objek_pajak`
--
ALTER TABLE `objek_pajak`
  ADD PRIMARY KEY (`id_objek_pajak`),
  ADD KEY `id_wajib_pajak` (`id_wajib_pajak`);

--
-- Indeks untuk tabel `pembayaran_pajak`
--
ALTER TABLE `pembayaran_pajak`
  ADD PRIMARY KEY (`id_pembayaran`),
  ADD KEY `id_tagihan` (`id_tagihan`);

--
-- Indeks untuk tabel `tagihan_pajak`
--
ALTER TABLE `tagihan_pajak`
  ADD PRIMARY KEY (`id_tagihan`),
  ADD KEY `id_wajib_pajak` (`id_wajib_pajak`),
  ADD KEY `id_objek_pajak` (`id_objek_pajak`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indeks untuk tabel `users_instansi`
--
ALTER TABLE `users_instansi`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indeks untuk tabel `wajib_pajak`
--
ALTER TABLE `wajib_pajak`
  ADD PRIMARY KEY (`id_wajib_pajak`),
  ADD UNIQUE KEY `npwp` (`npwp`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `dokumen`
--
ALTER TABLE `dokumen`
  MODIFY `id_dokumen` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `keluhan`
--
ALTER TABLE `keluhan`
  MODIFY `id_keluhan` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `notifikasi`
--
ALTER TABLE `notifikasi`
  MODIFY `id_notifikasi` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `objek_pajak`
--
ALTER TABLE `objek_pajak`
  MODIFY `id_objek_pajak` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `pembayaran_pajak`
--
ALTER TABLE `pembayaran_pajak`
  MODIFY `id_pembayaran` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `tagihan_pajak`
--
ALTER TABLE `tagihan_pajak`
  MODIFY `id_tagihan` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `users_instansi`
--
ALTER TABLE `users_instansi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT untuk tabel `wajib_pajak`
--
ALTER TABLE `wajib_pajak`
  MODIFY `id_wajib_pajak` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `dokumen`
--
ALTER TABLE `dokumen`
  ADD CONSTRAINT `dokumen_ibfk_1` FOREIGN KEY (`id_wajib_pajak`) REFERENCES `users` (`id_user`);

--
-- Ketidakleluasaan untuk tabel `keluhan`
--
ALTER TABLE `keluhan`
  ADD CONSTRAINT `keluhan_ibfk_1` FOREIGN KEY (`id_wajib_pajak`) REFERENCES `wajib_pajak` (`id_wajib_pajak`),
  ADD CONSTRAINT `keluhan_ibfk_2` FOREIGN KEY (`id_objek_pajak`) REFERENCES `objek_pajak` (`id_objek_pajak`);

--
-- Ketidakleluasaan untuk tabel `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD CONSTRAINT `notifikasi_ibfk_1` FOREIGN KEY (`id_wajib_pajak`) REFERENCES `wajib_pajak` (`id_wajib_pajak`);

--
-- Ketidakleluasaan untuk tabel `objek_pajak`
--
ALTER TABLE `objek_pajak`
  ADD CONSTRAINT `objek_pajak_ibfk_1` FOREIGN KEY (`id_wajib_pajak`) REFERENCES `wajib_pajak` (`id_wajib_pajak`);

--
-- Ketidakleluasaan untuk tabel `pembayaran_pajak`
--
ALTER TABLE `pembayaran_pajak`
  ADD CONSTRAINT `pembayaran_pajak_ibfk_1` FOREIGN KEY (`id_tagihan`) REFERENCES `tagihan_pajak` (`id_tagihan`);

--
-- Ketidakleluasaan untuk tabel `tagihan_pajak`
--
ALTER TABLE `tagihan_pajak`
  ADD CONSTRAINT `tagihan_pajak_ibfk_1` FOREIGN KEY (`id_wajib_pajak`) REFERENCES `wajib_pajak` (`id_wajib_pajak`),
  ADD CONSTRAINT `tagihan_pajak_ibfk_2` FOREIGN KEY (`id_objek_pajak`) REFERENCES `objek_pajak` (`id_objek_pajak`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
