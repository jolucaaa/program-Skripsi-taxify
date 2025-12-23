<?php
// Wajib Pajak pages use dedicated session name to avoid clashing with Instansi sessions
session_name('taxify_wp');
session_start();
include 'includes/db_connection.php';

// Cek apakah pengguna sudah login dan merupakan Wajib Pajak (bukan Instansi)
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

// Ambil data pengguna dari session
$username = $_SESSION['username'];

// Hanya redirect jika session role menyatakan pengguna adalah Instansi.
// Jangan melakukan query DB di setiap refresh karena perubahan di tabel
// lain seharusnya tidak otomatis mengubah pengalaman pengguna yang sedang login.
$user_role = $_SESSION['role'] ?? null;
if ($user_role === 'Instansi') {
    header("Location: dashboard_instansi.php");
    exit();
}

// --- Handle keluhan submission from dashboard (if any)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_keluhan') {
    $keluhan = isset($_POST['keluhan']) ? trim($_POST['keluhan']) : '';
    $deskripsi_keluhan = isset($_POST['deskripsi_keluhan']) ? trim($_POST['deskripsi_keluhan']) : '';
    $id_objek_pajak = isset($_POST['id_objek_pajak']) && is_numeric($_POST['id_objek_pajak']) ? (int)$_POST['id_objek_pajak'] : null;

    // ambil info user (id_user + email) dari tabel users
    $id_wajib_pajak = null; // will attempt to map to wajib_pajak table
    $email_user = null;
    $u = $conn->real_escape_string($username);
    $resu = $conn->query("SELECT id_user, email FROM users WHERE username = '$u' LIMIT 1");
    if ($resu && $resu->num_rows > 0) {
        $rowu = $resu->fetch_assoc();
        $id_user = (int)$rowu['id_user'];
        $email_user = isset($rowu['email']) ? $rowu['email'] : null;
        // coba mapping ke tabel wajib_pajak berdasarkan email
        if (!empty($email_user)) {
            $email_esc = $conn->real_escape_string($email_user);
            $map = $conn->query("SELECT id_wajib_pajak FROM wajib_pajak WHERE email = '$email_esc' LIMIT 1");
            if ($map && $map->num_rows > 0) {
                $mapr = $map->fetch_assoc();
                $id_wajib_pajak = (int)$mapr['id_wajib_pajak'];
            }
        }
    }

    // Jika tidak ditemukan mapping ke wajib_pajak, tetap izinkan menyimpan keluhan dengan id_wajib_pajak = NULL
    if (($keluhan !== '' || $deskripsi_keluhan !== '')) {
        $today = date('Y-m-d');
        $status = 'Diterima';
        // Jika $id_wajib_pajak ditemukan gunakan placeholder ?, jika null kita masukkan NULL literal
        if ($id_wajib_pajak !== null) {
            $stmt = $conn->prepare("INSERT INTO keluhan (id_wajib_pajak, keluhan, tanggal_keluhan, status_keluhan, id_objek_pajak, deskripsi_keluhan) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param('isssis', $id_wajib_pajak, $keluhan, $today, $status, $id_objek_pajak, $deskripsi_keluhan);
                $ok = $stmt->execute();
                if ($ok) {
                    $complaint_message = 'Keluhan/pertanyaan Anda berhasil dikirim. Petugas akan menanggapi melalui dashboard.';
                } else {
                    $complaint_message = 'Gagal mengirim keluhan: ' . htmlspecialchars($stmt->error);
                }
                $stmt->close();
            } else {
                $complaint_message = 'Gagal menyiapkan query keluhan: ' . htmlspecialchars($conn->error);
            }
        } else {
            // Insert dengan id_wajib_pajak = NULL
            $stmt = $conn->prepare("INSERT INTO keluhan (id_wajib_pajak, keluhan, tanggal_keluhan, status_keluhan, id_objek_pajak, deskripsi_keluhan) VALUES (NULL, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param('sssis', $keluhan, $today, $status, $id_objek_pajak, $deskripsi_keluhan);
                $ok = $stmt->execute();
                if ($ok) {
                    $complaint_message = 'Keluhan/pertanyaan Anda berhasil dikirim. Petugas akan menanggapi melalui dashboard.';
                } else {
                    $complaint_message = 'Gagal mengirim keluhan: ' . htmlspecialchars($stmt->error);
                }
                $stmt->close();
            } else {
                $complaint_message = 'Gagal menyiapkan query keluhan: ' . htmlspecialchars($conn->error);
            }
        }
    }
}

// --- Handle pembayaran submission (pay a tagihan)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'pay_tagihan') {
    $id_tagihan = isset($_POST['id_tagihan']) && is_numeric($_POST['id_tagihan']) ? (int)$_POST['id_tagihan'] : 0;
    $jumlah_bayar = isset($_POST['jumlah_bayar']) ? (float)str_replace(',', '.', $_POST['jumlah_bayar']) : 0;
    $metode_pembayaran = isset($_POST['metode_pembayaran']) ? trim($_POST['metode_pembayaran']) : '';

    // ambil id_user dan email
    $u = $conn->real_escape_string($username);
    $resu = $conn->query("SELECT id_user, email FROM Users WHERE username = '$u' LIMIT 1");
    $id_wajib_pajak = null;
    $user_email_for_payment = null;
    if ($resu && $resu->num_rows > 0) {
        $rowu = $resu->fetch_assoc();
        $id_wajib_pajak = (int)$rowu['id_user'];
        $user_email_for_payment = isset($rowu['email']) ? $rowu['email'] : null;
    }

    // Validate tagihan belongs to user and get total due
    if ($id_wajib_pajak && $id_tagihan > 0 && $jumlah_bayar > 0) {
        $q = $conn->prepare("SELECT tp.jumlah_pajak, tp.status_pembayaran 
                             FROM Tagihan_Pajak tp
                             WHERE tp.id_tagihan = ? 
                               AND (tp.id_wajib_pajak = ? 
                                    OR (tp.id_wajib_pajak IN (
                                        SELECT wp.id_wajib_pajak FROM Wajib_Pajak wp
                                        WHERE wp.email = ?
                                    ))
                                    OR tp.id_objek_pajak IN (
                                        SELECT op.id_objek_pajak FROM Objek_Pajak op
                                        WHERE op.id_wajib_pajak = ?
                                           OR op.id_wajib_pajak IN (
                                               SELECT wp.id_wajib_pajak FROM Wajib_Pajak wp
                                               WHERE wp.email = ?
                                           )
                                    )
                                   )
                             LIMIT 1");
        $q->bind_param('iisss', $id_tagihan, $id_wajib_pajak, $user_email_for_payment, $id_wajib_pajak, $user_email_for_payment);
        $q->execute();
        $res = $q->get_result();
        if ($res && $res->num_rows > 0) {
            $r = $res->fetch_assoc();
            $due = (float)$r['jumlah_pajak'];

            // Insert pembayaran
            $pstmt = $conn->prepare("INSERT INTO pembayaran_pajak (id_tagihan, jumlah_bayar, tanggal_bayar, metode_pembayaran) VALUES (?, ?, ?, ?)");
            $today = date('Y-m-d');
            if ($pstmt) {
                $pstmt->bind_param('idss', $id_tagihan, $jumlah_bayar, $today, $metode_pembayaran);
                $pstmt->execute();
                $pstmt->close();

                // Update tagihan status to Lunas if pembayaran >= due
                if ($jumlah_bayar >= $due) {
                    $up = $conn->prepare("UPDATE Tagihan_Pajak SET status_pembayaran = 'Lunas' WHERE id_tagihan = ?");
                    $up->bind_param('i', $id_tagihan);
                    $up->execute();
                    $up->close();
                }
            }
        }
        $q->close();
    }

    // PRG: redirect to avoid double submit
    header('Location: dashboard_wajib_pajak.php?paid=1');
    exit();
}

$complaint_message = $complaint_message ?? '';

// Query untuk mengambil data pengguna
$sql = "SELECT * FROM Users WHERE username = '$username' LIMIT 1";
$result = $conn->query($sql);
$user = null;
if ($result && $result->num_rows > 0) {
    $user = $result->fetch_assoc();
} else {
    // fallback minimal data supaya tampilan tidak error
    $user = [
        'username' => $username,
        'email' => '',
        'nomor_telepon' => '',
    ];
}

// Ambil data user untuk mendapatkan email
$user_email = isset($user['email']) ? $user['email'] : null;
$user_id = isset($user['id_user']) ? (int)$user['id_user'] : null;

// Ambil data objek pajak pengguna
// Strategi: Cari objek pajak yang terkait dengan user melalui Wajib_Pajak
$user_id_val = isset($user['id_user']) ? (int)$user['id_user'] : 0;
$user_email_val = isset($user['email']) ? $conn->real_escape_string($user['email']) : '';

// Dapatkan semua id_wajib_pajak yang terkait dengan user ini (untuk objek pajak)
$related_wajib_pajak_ids_objects = [];
if ($user_id_val > 0) {
    $related_wajib_pajak_ids_objects[] = $user_id_val;
}
if (!empty($user_email_val)) {
    $wp_email_sql_objects = "SELECT id_wajib_pajak FROM Wajib_Pajak WHERE email = '$user_email_val'";
    $wp_email_result_objects = $conn->query($wp_email_sql_objects);
    if ($wp_email_result_objects) {
        while ($wp_row_objects = $wp_email_result_objects->fetch_assoc()) {
            $related_wajib_pajak_ids_objects[] = (int)$wp_row_objects['id_wajib_pajak'];
        }
    }
}
$related_wajib_pajak_ids_objects = array_unique($related_wajib_pajak_ids_objects);

// Query objek pajak: Tampilkan SEMUA objek pajak yang terkait dengan user (termasuk yang belum diverifikasi)
if (!empty($related_wajib_pajak_ids_objects)) {
    $ids_str_objects = implode(',', array_map('intval', $related_wajib_pajak_ids_objects));
    $sql_objects = "SELECT op.* 
                    FROM Objek_Pajak op
                    WHERE op.id_wajib_pajak IN ($ids_str_objects)
                    ORDER BY op.id_objek_pajak DESC";
} else {
    $sql_objects = "SELECT op.* 
                    FROM Objek_Pajak op
                    WHERE op.id_wajib_pajak = $user_id_val
                    ORDER BY op.id_objek_pajak DESC";
}
$objects_result = $conn->query($sql_objects);

// Debug: Log jika tidak ada objek pajak
if (!$objects_result) {
    error_log('dashboard_wajib_pajak objects query error: ' . $conn->error);
} elseif ($objects_result->num_rows == 0) {
    error_log("Dashboard debug: No objects found. User ID = $user_id_val, Email = $user_email_val, Related WP IDs = " . implode(',', $related_wajib_pajak_ids_objects));
}

// Ambil data tagihan pajak pengguna
// Strategi: Cari tagihan berdasarkan objek pajak yang dimiliki user
// Dapatkan semua id_wajib_pajak yang terkait dengan user ini
$related_wajib_pajak_ids = [];
if ($user_id_val > 0) {
    $related_wajib_pajak_ids[] = $user_id_val;
}
if (!empty($user_email_val)) {
    $wp_email_sql = "SELECT id_wajib_pajak FROM Wajib_Pajak WHERE email = '$user_email_val'";
    $wp_email_result = $conn->query($wp_email_sql);
    if ($wp_email_result) {
        while ($wp_row = $wp_email_result->fetch_assoc()) {
            $related_wajib_pajak_ids[] = (int)$wp_row['id_wajib_pajak'];
        }
    }
}
$related_wajib_pajak_ids = array_unique($related_wajib_pajak_ids);

// Query tagihan: Cari tagihan berdasarkan objek pajak yang dimiliki oleh user yang login
// Hanya tampilkan tagihan yang BELUM LUNAS (status_pembayaran != 'Lunas')
// Logika: Tagihan muncul jika objek pajak tersebut dimiliki oleh user yang login
// Cara menentukan kepemilikan: 
//   1. Objek_Pajak.id_wajib_pajak -> Wajib_Pajak.id_wajib_pajak -> Wajib_Pajak.email
//   2. Jika Wajib_Pajak.email = Users.email (user yang login), maka objek pajak tersebut milik user
//   3. Tagihan untuk objek pajak tersebut harus muncul di dashboard user (hanya yang belum lunas)
if (!empty($user_email_val)) {
    $email_escaped = $conn->real_escape_string($user_email_val);
    // Query utama: Cari tagihan yang objek pajak-nya dimiliki oleh user (berdasarkan email di Wajib_Pajak)
    // Hanya tampilkan yang belum lunas
    $sql_bills = "SELECT DISTINCT tp.* 
                  FROM Tagihan_Pajak tp
                  INNER JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
                  LEFT JOIN Wajib_Pajak wp ON op.id_wajib_pajak = wp.id_wajib_pajak
                  WHERE wp.email = '$email_escaped'
                    AND (tp.status_pembayaran IS NULL OR tp.status_pembayaran != 'Lunas')
                  ORDER BY tp.tanggal_jatuh_tempo DESC";
} else {
    // Fallback jika tidak ada email: cari berdasarkan user_id
    if (!empty($related_wajib_pajak_ids)) {
        $ids_str = implode(',', array_map('intval', $related_wajib_pajak_ids));
        $sql_bills = "SELECT DISTINCT tp.* 
                      FROM Tagihan_Pajak tp
                      INNER JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
                      WHERE op.id_wajib_pajak IN ($ids_str)
                        AND (tp.status_pembayaran IS NULL OR tp.status_pembayaran != 'Lunas')
                      ORDER BY tp.tanggal_jatuh_tempo DESC";
    } else {
        $sql_bills = "SELECT DISTINCT tp.* 
                      FROM Tagihan_Pajak tp
                      INNER JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
                      WHERE op.id_wajib_pajak = $user_id_val
                        AND (tp.status_pembayaran IS NULL OR tp.status_pembayaran != 'Lunas')
                      ORDER BY tp.tanggal_jatuh_tempo DESC";
    }
}
$bills_result = $conn->query($sql_bills);

// Debug: Log jika tidak ada hasil
if (!$bills_result) {
    error_log('dashboard_wajib_pajak bills query error: ' . $conn->error);
} elseif ($bills_result->num_rows == 0) {
    // Debug: Cek objek pajak yang dimiliki user
    $debug_objek = "SELECT id_objek_pajak, id_wajib_pajak FROM Objek_Pajak WHERE id_wajib_pajak IN (" . (empty($related_wajib_pajak_ids) ? '0' : implode(',', array_map('intval', $related_wajib_pajak_ids))) . ")";
    $debug_objek_result = $conn->query($debug_objek);
    
    // Debug: Cek semua tagihan di database
    $debug_all_tagihan = "SELECT tp.id_tagihan, tp.id_wajib_pajak as tp_wp_id, tp.id_objek_pajak, 
                                 op.id_wajib_pajak as op_wp_id, op.jenis_objek,
                                 wp.email as wp_email, u.email as user_email, u.id_user
                          FROM Tagihan_Pajak tp
                          LEFT JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
                          LEFT JOIN Wajib_Pajak wp ON op.id_wajib_pajak = wp.id_wajib_pajak
                          LEFT JOIN Users u ON tp.id_wajib_pajak = u.id_user OR u.email = wp.email
                          LIMIT 10";
    $debug_tagihan_result = $conn->query($debug_all_tagihan);
    
    error_log("Dashboard debug: User ID = $user_id_val, Email = $user_email_val");
    error_log("Dashboard debug: Related WP IDs = " . implode(',', $related_wajib_pajak_ids));
    error_log("Dashboard debug: Objek count = " . ($debug_objek_result ? $debug_objek_result->num_rows : 0));
    error_log("Dashboard debug: Total tagihan in DB = " . ($debug_tagihan_result ? $debug_tagihan_result->num_rows : 0));
    
    if ($debug_tagihan_result && $debug_tagihan_result->num_rows > 0) {
        while ($debug_row = $debug_tagihan_result->fetch_assoc()) {
            error_log("Tagihan #" . $debug_row['id_tagihan'] . 
                     " - TP.id_wajib_pajak: " . ($debug_row['tp_wp_id'] ?? 'NULL') .
                     ", OP.id_wajib_pajak: " . ($debug_row['op_wp_id'] ?? 'NULL') .
                     ", WP.email: " . ($debug_row['wp_email'] ?? 'NULL') .
                     ", User.email: " . ($debug_row['user_email'] ?? 'NULL') .
                     ", User.id_user: " . ($debug_row['id_user'] ?? 'NULL'));
        }
    }
}

// Debug: Jika tidak ada hasil, cek semua tagihan yang ada
if (!$bills_result) {
    error_log('dashboard_wajib_pajak bills query error: ' . $conn->error);
    $bills_result = null;
} elseif ($bills_result->num_rows == 0) {
    // Cek apakah ada tagihan di database dan log untuk debugging
    $debug_sql = "SELECT tp.id_tagihan, tp.id_wajib_pajak, tp.id_objek_pajak, 
                         op.id_wajib_pajak as op_wajib_pajak,
                         wp.email as wp_email,
                         u.email as user_email, u.id_user
                  FROM Tagihan_Pajak tp
                  LEFT JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
                  LEFT JOIN Wajib_Pajak wp ON tp.id_wajib_pajak = wp.id_wajib_pajak
                  LEFT JOIN Users u ON tp.id_wajib_pajak = u.id_user
                  LIMIT 5";
    $debug_result = $conn->query($debug_sql);
    if ($debug_result && $debug_result->num_rows > 0) {
        error_log("Dashboard debug: Found " . $debug_result->num_rows . " tagihan in DB. User ID: $user_id_val, Email: $user_email_val");
        while ($debug_row = $debug_result->fetch_assoc()) {
            error_log("Tagihan ID: " . $debug_row['id_tagihan'] . 
                     ", TP.id_wajib_pajak: " . $debug_row['id_wajib_pajak'] . 
                     ", OP.id_wajib_pajak: " . $debug_row['op_wajib_pajak'] . 
                     ", WP.email: " . ($debug_row['wp_email'] ?? 'NULL') . 
                     ", User.email: " . ($debug_row['user_email'] ?? 'NULL'));
        }
    }
}

// Ambil data keluhan pengguna
if (!empty($related_wajib_pajak_ids)) {
    $ids_str = implode(',', array_map('intval', $related_wajib_pajak_ids));
    $sql_complaints = "SELECT k.* 
                       FROM Keluhan k
                       WHERE k.id_wajib_pajak IN ($ids_str)
                          OR k.id_objek_pajak IN (
                              SELECT op.id_objek_pajak FROM Objek_Pajak op
                              WHERE op.id_wajib_pajak IN ($ids_str)
                          )";
} else {
    $sql_complaints = "SELECT k.* 
                       FROM Keluhan k
                       WHERE k.id_wajib_pajak = $user_id_val
                          OR k.id_objek_pajak IN (
                              SELECT op.id_objek_pajak FROM Objek_Pajak op
                              WHERE op.id_wajib_pajak = $user_id_val
                          )";
}
$complaints_result = $conn->query($sql_complaints);

// Ambil daftar objek pengguna untuk opsi keluhan (dipakai di form keluhan)
if (!empty($related_wajib_pajak_ids)) {
    $ids_str = implode(',', array_map('intval', $related_wajib_pajak_ids));
    $sql_user_objects = "SELECT op.id_objek_pajak, op.jenis_objek 
                         FROM Objek_Pajak op
                         WHERE op.id_wajib_pajak IN ($ids_str)";
} else {
    $sql_user_objects = "SELECT op.id_objek_pajak, op.jenis_objek 
                         FROM Objek_Pajak op
                         WHERE op.id_wajib_pajak = $user_id_val";
}
$objects_for_form = [];
$res_objs_for_form = $conn->query($sql_user_objects);
if ($res_objs_for_form) {
    while ($r = $res_objs_for_form->fetch_assoc()) {
        $objects_for_form[] = $r;
    }
}

// Read payment success flag (PRG)
$payment_message = '';
if (isset($_GET['paid']) && $_GET['paid'] == '1') {
    $payment_message = 'Pembayaran berhasil diproses.';
}

// Hitung jumlah baris untuk statistik (supaya tidak undefined saat dipakai di header)
$objects_count = $objects_result ? $objects_result->num_rows : 0;
$bills_count = $bills_result ? $bills_result->num_rows : 0;
$complaints_count = $complaints_result ? $complaints_result->num_rows : 0;

// Statistik tambahan: total tagihan dan jumlah belum dibayar
// Gunakan logika yang sama dengan query tagihan untuk konsistensi
$total_tagihan = 0;
$unpaid_count = 0;
$total_unpaid = 0;
if (!empty($user_email_val)) {
    $email_escaped = $conn->real_escape_string($user_email_val);
    // Query statistik: Cari tagihan yang objek pajak-nya dimiliki oleh user (berdasarkan email di Wajib_Pajak)
    // Hanya hitung yang belum lunas untuk konsistensi dengan tampilan
    $sql_sum = "SELECT COUNT(*) as count_all, SUM(jumlah_pajak) as sum_all, 
                       SUM(CASE WHEN status_pembayaran <> 'Lunas' OR status_pembayaran IS NULL THEN 1 ELSE 0 END) as sum_unpaid_count, 
                       SUM(CASE WHEN status_pembayaran <> 'Lunas' OR status_pembayaran IS NULL THEN jumlah_pajak ELSE 0 END) as total_unpaid_amount 
                FROM Tagihan_Pajak tp
                INNER JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
                LEFT JOIN Wajib_Pajak wp ON op.id_wajib_pajak = wp.id_wajib_pajak
                WHERE wp.email = '$email_escaped'
                  AND (tp.status_pembayaran IS NULL OR tp.status_pembayaran != 'Lunas')";
} else {
    if (!empty($related_wajib_pajak_ids)) {
        $ids_str = implode(',', array_map('intval', $related_wajib_pajak_ids));
        $sql_sum = "SELECT COUNT(*) as count_all, SUM(jumlah_pajak) as sum_all, 
                       SUM(CASE WHEN status_pembayaran <> 'Lunas' OR status_pembayaran IS NULL THEN 1 ELSE 0 END) as sum_unpaid_count, 
                       SUM(CASE WHEN status_pembayaran <> 'Lunas' OR status_pembayaran IS NULL THEN jumlah_pajak ELSE 0 END) as total_unpaid_amount 
                FROM Tagihan_Pajak tp
                INNER JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
                WHERE op.id_wajib_pajak IN ($ids_str)
                  AND (tp.status_pembayaran IS NULL OR tp.status_pembayaran != 'Lunas')";
    } else {
        $sql_sum = "SELECT COUNT(*) as count_all, SUM(jumlah_pajak) as sum_all, 
                       SUM(CASE WHEN status_pembayaran <> 'Lunas' OR status_pembayaran IS NULL THEN 1 ELSE 0 END) as sum_unpaid_count, 
                       SUM(CASE WHEN status_pembayaran <> 'Lunas' OR status_pembayaran IS NULL THEN jumlah_pajak ELSE 0 END) as total_unpaid_amount 
                FROM Tagihan_Pajak tp
                INNER JOIN Objek_Pajak op ON tp.id_objek_pajak = op.id_objek_pajak
                WHERE op.id_wajib_pajak = $user_id_val
                  AND (tp.status_pembayaran IS NULL OR tp.status_pembayaran != 'Lunas')";
    }
}
$res_sum = $conn->query($sql_sum);
if ($res_sum) {
    $rsum = $res_sum->fetch_assoc();
    $total_tagihan = $rsum['sum_all'] ? (float)$rsum['sum_all'] : 0;
    $unpaid_count = $rsum['sum_unpaid_count'] ? (int)$rsum['sum_unpaid_count'] : 0;
    $total_unpaid = $rsum['total_unpaid_amount'] ? (float)$rsum['total_unpaid_amount'] : 0;
}

$user_display_name = isset($user['username']) && $user['username'] !== '' ? $user['username'] : $username;
// NPWP (jika ada di tabel Users sebagai npwp)
$npwp_display = (isset($user['npwp']) && !empty($user['npwp'])) ? $user['npwp'] : '-';

// Notifikasi (saat ini default 0 jika tidak ada tabel notifications)
$notifications_count = 0;
// Jika tabel Notifications ada, coba ambil jumlah notifikasi belum dibaca
$check_notifications_sql = "SHOW TABLES LIKE 'Notifications'";
$tn = $conn->query($check_notifications_sql);
if ($tn && $tn->num_rows > 0) {
    $notif_sql = "SELECT COUNT(*) as cnt FROM Notifications WHERE id_user = (SELECT id_user FROM Users WHERE username = '$username') AND is_read = 0";
    $nr = $conn->query($notif_sql);
    if ($nr) {
        $nrow = $nr->fetch_assoc();
        $notifications_count = $nrow['cnt'] ? $nrow['cnt'] : 0;
    }
}

// Pastikan koneksi database berhasil
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// Validasi data tagihan pajak
if (!$bills_result) {
    echo "<div style='color: red;'>Gagal mengambil data tagihan pajak: " . htmlspecialchars($conn->error) . "</div>";
    exit();
}

// Validasi data pembayaran
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'pay_tagihan') {
    $id_tagihan = isset($_POST['id_tagihan']) ? (int)$_POST['id_tagihan'] : 0;
    $jumlah_bayar = isset($_POST['jumlah_bayar']) ? (float)str_replace(',', '.', $_POST['jumlah_bayar']) : 0;
    $metode_pembayaran = isset($_POST['metode_pembayaran']) ? trim($_POST['metode_pembayaran']) : '';

    if ($id_tagihan > 0 && $jumlah_bayar > 0 && !empty($metode_pembayaran)) {
        // Validasi apakah tagihan milik pengguna
        $stmt = $conn->prepare("SELECT tp.jumlah_pajak, tp.status_pembayaran 
                                FROM Tagihan_Pajak tp
                                WHERE tp.id_tagihan = ? 
                                  AND (tp.id_wajib_pajak = (SELECT id_user FROM Users WHERE username = ?)
                                       OR tp.id_wajib_pajak IN (
                                           SELECT wp.id_wajib_pajak FROM Wajib_Pajak wp
                                           WHERE wp.email = (SELECT email FROM Users WHERE username = ?)
                                       )
                                       OR tp.id_objek_pajak IN (
                                           SELECT op.id_objek_pajak FROM Objek_Pajak op
                                           WHERE op.id_wajib_pajak = (SELECT id_user FROM Users WHERE username = ?)
                                              OR op.id_wajib_pajak IN (
                                                  SELECT wp.id_wajib_pajak FROM Wajib_Pajak wp
                                                  WHERE wp.email = (SELECT email FROM Users WHERE username = ?)
                                              )
                                       )
                                      )
                                LIMIT 1");
        $stmt->bind_param('issss', $id_tagihan, $username, $username, $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $tagihan = $result->fetch_assoc();
            if (strtolower($tagihan['status_pembayaran']) !== 'lunas') {
                // Proses pembayaran
                $stmt = $conn->prepare("INSERT INTO pembayaran_pajak (id_tagihan, jumlah_bayar, tanggal_bayar, metode_pembayaran) VALUES (?, ?, ?, ?)");
                $tanggal_bayar = date('Y-m-d');
                $stmt->bind_param('idss', $id_tagihan, $jumlah_bayar, $tanggal_bayar, $metode_pembayaran);
                if ($stmt->execute()) {
                    // Perbarui status tagihan jika lunas
                    if ($jumlah_bayar >= $tagihan['jumlah_pajak']) {
                        $update_stmt = $conn->prepare("UPDATE Tagihan_Pajak SET status_pembayaran = 'Lunas' WHERE id_tagihan = ?");
                        $update_stmt->bind_param('i', $id_tagihan);
                        $update_stmt->execute();
                    }
                    header('Location: dashboard_wajib_pajak.php?paid=1');
                    exit();
                } else {
                    echo "<div style='color: red;'>Gagal memproses pembayaran: " . htmlspecialchars($stmt->error) . "</div>";
                }
            } else {
                echo "<div style='color: orange;'>Tagihan ini sudah lunas.</div>";
            }
        } else {
            echo "<div style='color: red;'>Tagihan tidak ditemukan atau bukan milik Anda.</div>";
        }
    } else {
        echo "<div style='color: red;'>Data pembayaran tidak valid. Harap periksa kembali.</div>";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Pelayanan Wajib Pajak</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        * {
            font-family: 'Poppins', sans-serif;
        }

        body {
            background-color: #f8fafc;
            margin: 0;
            padding-top: 60px;
            padding-bottom: 80px;
        }

        /* ============================================
           NAVBAR (Modern Enterprise)
           ============================================ */
        .navbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            width: 100%;
            background: #ffffff;
            border-bottom: 1px solid #e5e7eb;
            padding: 14px 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            z-index: 1000;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
        }

        .navbar .logo {
            display: flex;
            align-items: center;
        }

        .navbar .logo-link {
            display: inline-block;
            text-decoration: none;
        }

        .navbar .logo-link img {
            height: 36px;
            width: auto;
            display: block;
        }

        /* User Dropdown */
        .user-dropdown {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
        }

        .user-dropdown-toggle {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 12px;
            border-radius: 8px;
            background: transparent;
            border: 1px solid #e5e7eb;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 0.95rem;
            color: #0f172a;
            text-decoration: none;
        }

        .user-dropdown-toggle:hover {
            background: #f3f4f6;
            border-color: #d1d5db;
        }

        .user-dropdown-toggle .user-info {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .user-dropdown-toggle .user-name {
            font-weight: 600;
            color: #0f172a;
            font-size: 0.95rem;
        }

        .user-dropdown-toggle .user-npwp {
            font-size: 0.8rem;
            color: #6b7280;
        }

        .dropdown-chevron {
            width: 18px;
            height: 18px;
            color: #6b7280;
            transition: transform 0.2s ease;
        }

        .user-dropdown.active .dropdown-chevron {
            transform: rotate(180deg);
        }

        .dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            margin-top: 8px;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            min-width: 200px;
            display: none;
            z-index: 1001;
        }

        .user-dropdown.active .dropdown-menu {
            display: block;
        }

        .dropdown-menu a {
            display: block;
            padding: 12px 16px;
            color: #0f172a;
            text-decoration: none;
            font-size: 0.95rem;
            border-bottom: 1px solid #f3f4f6;
            transition: background 0.2s ease;
        }

        .dropdown-menu a:last-child {
            border-bottom: none;
        }

        .dropdown-menu a:hover {
            background: #f9fafb;
            color: #2563eb;
        }

        .dropdown-menu a.logout {
            color: #dc2626;
        }

        .dropdown-menu a.logout:hover {
            background: #fef2f2;
        }

        /* Notification Bell */
        .notif-icon {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            color: #0f172a;
            text-decoration: none;
            border-radius: 8px;
            transition: background 0.2s ease;
            position: relative;
        }

        .notif-icon:hover {
            background: #f3f4f6;
        }

        .notif-icon svg {
            width: 20px;
            height: 20px;
        }

        .notif-badge {
            position: absolute;
            top: 2px;
            right: 2px;
            background: #ef4444;
            color: white;
            font-size: 0.7rem;
            font-weight: 700;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* ============================================
           MAIN CONTAINER
           ============================================ */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 32px;
        }

        .page-title {
            font-size: 1.75rem;
            font-weight: 700;
            color: #0f172a;
            margin: 32px 0 24px;
        }

        /* ============================================
           STATISTICS CARDS (Premium Widgets)
           ============================================ */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 32px;
        }

        .stat-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
            border: 1px solid #f0f1f3;
            transition: all 0.3s ease;
            display: flex;
            align-items: flex-start;
            gap: 16px;
        }

        .stat-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            border-color: #e5e7eb;
        }

        .stat-icon-wrapper {
            width: 56px;
            height: 56px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .stat-icon-wrapper svg {
            width: 28px;
            height: 28px;
            color: white;
        }

        .stat-card.blue .stat-icon-wrapper {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        }

        .stat-card.orange .stat-icon-wrapper {
            background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
        }

        .stat-card.red .stat-icon-wrapper {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        }

        .stat-card.green .stat-icon-wrapper {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        }

        .stat-content {
            flex: 1;
        }

        .stat-label {
            font-size: 0.9rem;
            color: #6b7280;
            font-weight: 500;
            margin-bottom: 8px;
        }

        .stat-value {
            font-size: 1.75rem;
            font-weight: 700;
            color: #0f172a;
        }

        /* ============================================
           TABS (Modern System)
           ============================================ */
        .tabs-container {
            margin: 32px 0 24px;
        }

        .tabs {
            display: flex;
            gap: 28px;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 0;
        }

        .tab-btn {
            background: none;
            border: none;
            padding: 14px 0;
            font-size: 1rem;
            font-weight: 500;
            color: #6b7280;
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
            border-bottom: 3px solid transparent;
            margin-bottom: -2px;
        }

        .tab-btn:hover {
            color: #0f172a;
        }

        .tab-btn.active {
            color: #2563eb;
            border-bottom-color: #2563eb;
        }

        /* ============================================
           TAB CONTENT
           ============================================ */
        .tab-section {
            display: none;
            animation: fadeIn 0.2s ease-in;
        }

        .tab-section.active {
            display: block;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(4px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .tab-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .tab-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .btn:hover {
            background: #1d4ed8;
            transform: translateY(-1px);
        }

        /* ============================================
           TABLE
           ============================================ */
        .table-wrapper {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e5e7eb;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: #f9fafb;
            border-bottom: 2px solid #e5e7eb;
        }

        th {
            padding: 14px 16px;
            text-align: left;
            font-size: 0.85rem;
            font-weight: 700;
            color: #374151;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        td {
            padding: 16px;
            border-top: 1px solid #f3f4f6;
            font-size: 0.95rem;
            color: #0f172a;
        }

        tbody tr:hover {
            background: #f9fafb;
        }

        .action-cell {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .action-link {
            display: inline-flex;
            padding: 6px 12px;
            background: #2563eb;
            color: white;
            border-radius: 6px;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .action-link:hover {
            background: #1d4ed8;
        }

        .action-link.secondary {
            background: #f3f4f6;
            color: #0f172a;
        }

        .action-link.secondary:hover {
            background: #e5e7eb;
        }

        /* ============================================
           EMPTY STATE
           ============================================ */
        .empty-state {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 60px 32px;
            text-align: center;
        }

        .empty-state-icon {
            width: 80px;
            height: 80px;
            margin-bottom: 20px;
            color: #d1d5db;
        }

        .empty-state-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 8px;
        }

        .empty-state-text {
            font-size: 0.95rem;
            color: #6b7280;
            margin-bottom: 20px;
            max-width: 400px;
        }

        .empty-state-action {
            display: inline-flex;
            padding: 10px 16px;
            background: #2563eb;
            color: white;
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.95rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .empty-state-action:hover {
            background: #1d4ed8;
        }

        /* ============================================
           FOOTER
           ============================================ */
        .site-footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            width: 100%;
            background: #ffffff;
            border-top: 1px solid #e5e7eb;
            padding: 18px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.85rem;
            color: #6b7280;
            z-index: 100;
            box-shadow: 0 -1px 3px rgba(0, 0, 0, 0.08);
        }

        .site-footer .left {
            max-width: 600px;
        }

        .site-footer .left strong {
            display: inline;
            color: #0f172a;
            font-weight: 600;
            margin-right: 12px;
        }

        .site-footer .right {
            text-align: right;
        }

        /* ============================================
           FORMS
           ============================================ */
        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            font-size: 0.9rem;
            font-weight: 600;
            color: #0f172a;
            margin-bottom: 6px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 0.95rem;
            font-family: 'Poppins', sans-serif;
            transition: all 0.2s ease;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }

        /* ============================================
           MESSAGES
           ============================================ */
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-size: 0.95rem;
        }

        .alert.success {
            background: #ecfdf5;
            border: 1px solid #bbf7d0;
            color: #065f46;
        }

        /* ============================================
           RESPONSIVE
           ============================================ */
        @media (max-width: 768px) {
            .container {
                padding: 0 16px;
            }

            .navbar {
                padding: 12px 16px;
            }

            .page-title {
                font-size: 1.5rem;
                margin: 20px 0 16px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }

            .tab-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }

            .tabs {
                gap: 16px;
            }

            .tab-btn {
                padding: 10px 0;
                font-size: 0.95rem;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .site-footer {
                padding: 12px 16px;
                flex-direction: column;
                gap: 8px;
                text-align: center;
                font-size: 0.8rem;
            }

            .site-footer .right {
                text-align: center;
            }

            body {
                padding-bottom: 120px;
            }

            .dropdown-menu {
                right: -50%;
            }
        }

        @media (max-width: 480px) {
            .user-dropdown-toggle .user-info {
                display: none;
            }

            .user-dropdown-toggle {
                padding: 6px 10px;
            }
        }
    </style>
</head>
<body>

    <!-- Modern Navbar with User Dropdown -->
    <header class="navbar">
        <div class="logo">
            <a class="logo-link" href="index.php">
                <img src="assets/images/taxify_logo.png" alt="Taxify logo">
            </a>
        </div>
        <div class="user-dropdown" id="userDropdown">
            <button class="user-dropdown-toggle" onclick="toggleDropdown(event)">
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($user_display_name); ?></div>
                    <div class="user-npwp">NPWP: <?php echo htmlspecialchars($npwp_display); ?></div>
                </div>
                <svg class="dropdown-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="6 9 12 15 18 9"></polyline>
                </svg>
            </button>
            <div class="dropdown-menu">
                <a href="notifikasi_wajib_pajak.php">📬 Notifikasi (<?php echo (int)$notifications_count; ?>)</a>
                <a href="logout.php" class="logout">🚪 Logout</a>
            </div>
        </div>
    </header>

    <div class="container">
        <h1 class="page-title">Dashboard Wajib Pajak</h1>

        <!-- Modern Statistics Cards -->
        <section class="stats-grid">
            <div class="stat-card blue">
                <div class="stat-icon-wrapper">
                    <svg viewBox="0 0 24 24" fill="currentColor">
                        <path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10.5z" />
                    </svg>
                </div>
                <div class="stat-content">
                    <div class="stat-label">Objek Pajak</div>
                    <div class="stat-value"><?php echo (int)$objects_count; ?></div>
                </div>
            </div>
            <div class="stat-card orange">
                <div class="stat-icon-wrapper">
                    <svg viewBox="0 0 24 24" fill="currentColor">
                        <path d="M6 2h7l5 5v13a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zm7 1.5V8h4.5L13 3.5zM8 11h8v1H8v-1zm0 3h8v1H8v-1z" />
                    </svg>
                </div>
                <div class="stat-content">
                    <div class="stat-label">Total Tagihan</div>
                    <div class="stat-value">Rp <?php echo number_format($total_tagihan,0,',','.'); ?></div>
                </div>
            </div>
            <div class="stat-card red">
                <div class="stat-icon-wrapper">
                    <svg viewBox="0 0 24 24" fill="currentColor">
                        <path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z" />
                    </svg>
                </div>
                <div class="stat-content">
                    <div class="stat-label">Belum Dibayar</div>
                    <div class="stat-value"><?php echo (int)$unpaid_count; ?></div>
                </div>
            </div>
            <div class="stat-card green">
                <div class="stat-icon-wrapper">
                    <svg viewBox="0 0 24 24" fill="currentColor">
                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z" />
                    </svg>
                </div>
                <div class="stat-content">
                    <div class="stat-label">Sisa Belum Bayar</div>
                    <div class="stat-value">Rp <?php echo number_format($total_unpaid, 0, ',', '.'); ?></div>
                </div>
            </div>
        </section>

        <!-- Modern Tab System -->
        <div class="tabs-container">
            <nav class="tabs">
                <button class="tab-btn active" data-target="tab-tagihan">💳 Tagihan</button>
                <button class="tab-btn" data-target="tab-objek">🏠 Objek Pajak</button>
                <button class="tab-btn" data-target="tab-keluhan">💬 Keluhan</button>
            </nav>
        </div>

        <!-- TAB: OBJEK PAJAK -->
        <section id="tab-objek" class="tab-section">
            <div class="tab-header">
                <h2>Objek Pajak Anda</h2>
                <a class="btn" href="add_wajib_pajak.php">+ Daftarkan Objek</a>
            </div>
            <?php if ($objects_count > 0): ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>ID Objek</th>
                                <th>Jenis Objek</th>
                                <th>Lokasi</th>
                                <th>Luas</th>
                                <th>Nilai Objek</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $objects_result->data_seek(0);
                            while ($row = $objects_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['id_objek_pajak']); ?></td>
                                <td><?php echo htmlspecialchars($row['jenis_objek']); ?></td>
                                <td><?php echo htmlspecialchars($row['lokasi']); ?></td>
                                <td><?php echo htmlspecialchars($row['luas']); ?></td>
                                <td>Rp <?php echo number_format($row['nilai_objek'], 0, ',', '.'); ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <div class="empty-state">
                        <svg class="empty-state-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10.5z" />
                        </svg>
                        <div class="empty-state-title">Belum Ada Objek Pajak</div>
                        <div class="empty-state-text">Daftarkan objek pajak Anda untuk mulai melacak aset dan pembayaran.</div>
                        <a href="add_wajib_pajak.php" class="empty-state-action">Daftarkan Objek Sekarang</a>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <!-- TAB: TAGIHAN PAJAK -->
        <section id="tab-tagihan" class="tab-section active">
            <div class="tab-header">
                <h2>Tagihan Pajak</h2>
            </div>
            <?php if (!empty($payment_message)): ?>
                <div class="alert success">
                    ✓ <?php echo htmlspecialchars($payment_message); ?>
                </div>
            <?php endif; ?>
            <?php if ($bills_count > 0): ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>ID Tagihan</th>
                                <th>Jumlah Pajak</th>
                                <th>Jatuh Tempo</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $bills_result->data_seek(0);
                            while ($row = $bills_result->fetch_assoc()): 
                                $status_class = strtolower($row['status_pembayaran']) === 'lunas' ? 'paid' : 'pending';
                            ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($row['id_tagihan']); ?></strong></td>
                                <td><strong>Rp <?php echo number_format($row['jumlah_pajak'],0,',','.'); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['tanggal_jatuh_tempo']); ?></td>
                                <td>
                                    <span style="padding: 6px 12px; border-radius: 6px; font-size: 0.85rem; font-weight: 600; <?php echo $status_class === 'paid' ? 'background: #ecfdf5; color: #065f46;' : 'background: #fef2f2; color: #991b1b;'; ?>">
                                        <?php echo htmlspecialchars($row['status_pembayaran']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-cell">
                                        <a href="view_tagihan.php?id=<?php echo urlencode($row['id_tagihan']); ?>" class="action-link">Lihat</a>
                                        <?php if (strtolower($row['status_pembayaran']) !== 'lunas'): ?>
                                            <?php $sim_url = 'pembayaran_simulasi.php?id_tagihan=' . urlencode((int)$row['id_tagihan']) . '&jumlah=' . urlencode((int)$row['jumlah_pajak']); ?>
                                            <a href="<?php echo $sim_url; ?>" class="action-link secondary">Bayar</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <div class="empty-state">
                        <svg class="empty-state-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z" />
                            <polyline points="13 2 13 9 20 9" />
                            <path d="M9 14h6" />
                            <path d="M9 18h2" />
                        </svg>
                        <div class="empty-state-title">Tidak Ada Tagihan</div>
                        <div class="empty-state-text">Selamat! Anda tidak memiliki tagihan pajak yang belum dibayar. Tapi tetap pantau akun Anda untuk tagihan mendatang.</div>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <!-- TAB: KELUHAN -->
        <section id="tab-keluhan" class="tab-section">
            <div class="tab-header">
                <h2>Keluhan & Pertanyaan</h2>
            </div>
            <?php if (!empty($complaint_message)): ?>
                <div class="alert success">
                    ✓ <?php echo htmlspecialchars($complaint_message); ?>
                </div>
            <?php endif; ?>

            <!-- Form Keluhan -->
            <div style="background: #ffffff; border-radius: 12px; border: 1px solid #e5e7eb; padding: 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);">
                <h3 style="font-size: 1.1rem; font-weight: 700; color: #0f172a; margin-bottom: 16px;">Ajukan Keluhan atau Pertanyaan</h3>
                <form method="POST" action="dashboard_wajib_pajak.php">
                    <input type="hidden" name="action" value="submit_keluhan">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Judul Keluhan / Pertanyaan *</label>
                            <input type="text" name="keluhan" placeholder="Contoh: Kesalahan Perhitungan Tagihan" required style="width:100%;">
                        </div>
                        <div class="form-group">
                            <label>Terkait Objek (Opsional)</label>
                            <select name="id_objek_pajak" style="width:100%;">
                                <option value="">-- Pilih Objek --</option>
                                <?php foreach ($objects_for_form as $oo): ?>
                                    <option value="<?php echo (int)$oo['id_objek_pajak']; ?>"><?php echo htmlspecialchars($oo['jenis_objek']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Deskripsi Lengkap *</label>
                        <textarea name="deskripsi_keluhan" rows="5" placeholder="Jelaskan keluhan Anda secara detail. Sertakan nomor tagihan atau bukti jika relevan." required style="width:100%; resize: vertical;"></textarea>
                    </div>
                    <div style="text-align: right;">
                        <button type="submit" class="btn">📨 Kirim Keluhan</button>
                    </div>
                </form>
            </div>

            <!-- Daftar Keluhan -->
            <?php if ($complaints_count > 0): ?>
                <h3 style="font-size: 1.1rem; font-weight: 700; color: #0f172a; margin-bottom: 16px;">Keluhan Anda</h3>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>ID Keluhan</th>
                                <th>Keluhan</th>
                                <th>Tanggal</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $complaints_result->data_seek(0);
                            while ($row = $complaints_result->fetch_assoc()): 
                            ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($row['id_keluhan']); ?></strong></td>
                                <td><?php echo htmlspecialchars(substr($row['keluhan'], 0, 50) . (strlen($row['keluhan']) > 50 ? '...' : '')); ?></td>
                                <td><?php echo htmlspecialchars($row['tanggal_keluhan'] ?? 'N/A'); ?></td>
                                <td>
                                    <span style="padding: 6px 12px; border-radius: 6px; font-size: 0.85rem; font-weight: 600; background: #dbeafe; color: #1e40af;">
                                        <?php echo htmlspecialchars($row['status_keluhan']); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div style="text-align: center; padding: 20px;">
                    <p style="color: #6b7280;">Belum ada keluhan yang diajukan. Silakan ajukan keluhan di atas jika ada pertanyaan atau masalah.</p>
                </div>
            <?php endif; ?>
        </section>

        <!-- JavaScript untuk Tab Navigation dan Pay Form Toggle -->
        <script>
            function toggleDropdown(event) {
                event.preventDefault();
                document.getElementById('userDropdown').classList.toggle('active');
            }

            // Tutup dropdown saat klik di luar
            document.addEventListener('click', function(e) {
                const userDropdown = document.getElementById('userDropdown');
                if (!userDropdown.contains(e.target)) {
                    userDropdown.classList.remove('active');
                }
            });

            function togglePayForm(id) {
                const form = document.getElementById('pay-form-' + id);
                if (form) {
                    form.style.display = form.style.display === 'none' ? 'block' : 'none';
                }
            }

            // Tab Navigation
            const tabButtons = document.querySelectorAll('.tab-btn');
            const tabSections = document.querySelectorAll('.tab-section');

            tabButtons.forEach(btn => {
                btn.addEventListener('click', function() {
                    const target = this.getAttribute('data-target');
                    
                    // Hapus active dari semua tab
                    tabButtons.forEach(b => b.classList.remove('active'));
                    tabSections.forEach(s => s.classList.remove('active'));
                    
                    // Tambahkan active ke tab yang diklik
                    this.classList.add('active');
                    document.getElementById(target).classList.add('active');
                });
            });
        </script>
    </div>

    <!-- Modern Footer -->
    <footer class="site-footer">
        <div class="left">
            <strong>Taxify —</strong> Pelayanan Pajak Daerah Terintegrasi | Jl. Merdeka No.123, Kota Contoh | Tel: (021) 555-1234 | Email: info@taxify.local
        </div>
        <div class="right">
            &copy; <?php echo date('Y'); ?> Taxify — Semua Hak Dilindungi
        </div>
    </footer>

</body>
</html>
