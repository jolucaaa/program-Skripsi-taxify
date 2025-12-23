<?php
/**
 * pembayaran_simulasi.php
 * Simulasi pembayaran VA untuk Wajib Pajak
 */
// session untuk Wajib Pajak
if (session_status() === PHP_SESSION_NONE) {
    session_name('taxify_wp');
    session_start();
}

require_once __DIR__ . '/includes/db_connection.php';

// Role check - terima varian 'Wajib Pajak' atau 'WP'
if (empty($_SESSION['role']) || (stripos($_SESSION['role'], 'Wajib') === false && strcasecmp($_SESSION['role'], 'WP') !== 0)) {
    header('Location: login.php');
    exit();
}

$message = '';
$channels = [];

// Ambil channel aktif
$res = $conn->query("SELECT code, name FROM payment_channel WHERE active=1 ORDER BY name");
if ($res) {
    while ($r = $res->fetch_assoc()) $channels[] = $r;
}

// Ambil info user dari session
$username = $_SESSION['username'] ?? null;
$user_id = $_SESSION['user_id'] ?? null;  // Sesuai dengan key di login.php (id dari users table)
$user_email = $_SESSION['email'] ?? null;

// Fallback: query dari DB jika tidak ada email/info di session
if ($username && !$user_email) {
    $u = $conn->real_escape_string($username);
    $ru = $conn->query("SELECT id_user, email FROM users WHERE username = '$u' LIMIT 1");
    if ($ru && $ru->num_rows > 0) {
        $ur = $ru->fetch_assoc();
        if (!$user_id) $user_id = (int)$ur['id_user'];
        $user_email = $ur['email'] ?? null;
    }
}

// PENTING: Cari id_wajib_pajak yang terkait dengan user ini via email atau username
// Karena id_wajib_pajak di Tagihan_Pajak mereferensi ke tabel Wajib_Pajak, bukan users
$id_wajib_pajak_mapping = null;
if ($user_email) {
    $e = $conn->real_escape_string($user_email);
    $mapping_q = $conn->query("SELECT id_wajib_pajak FROM Wajib_Pajak WHERE email = '$e' LIMIT 1");
    if ($mapping_q && $mapping_q->num_rows > 0) {
        $mapping_r = $mapping_q->fetch_assoc();
        $id_wajib_pajak_mapping = (int)$mapping_r['id_wajib_pajak'];
    }
}

// Terima id dari 'id' atau 'id_tagihan'
$idTagihan = isset($_REQUEST['id_tagihan']) ? (int)$_REQUEST['id_tagihan'] : (isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0);

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}

// Handle simulate_pay (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'simulate_pay') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = 'Token tidak valid.';
    } else {
        $ref_post = $_POST['ref_code'] ?? '';
        $conn->begin_transaction();
        try {
            // update pembayaran by reference
            $s1 = $conn->prepare("UPDATE pembayaran_pajak SET status = 'Sukses', updated_at = NOW() WHERE reference = ? LIMIT 1");
            if ($s1) { $s1->bind_param('s', $ref_post); $s1->execute(); $s1->close(); }

            // update tagihan status
            $s2 = $conn->prepare("UPDATE Tagihan_Pajak SET status_pembayaran = 'Lunas' WHERE id_tagihan = ? LIMIT 1");
            if ($s2) { $s2->bind_param('i', $idTagihan); $s2->execute(); $s2->close(); }

            $conn->commit();
            // regenerate token
            $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
                    // Redirect kembali ke dashboard WP (view_tagihan.php tidak ada di repo)
                    header('Location: dashboard_wajib_pajak.php?paid=1');
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $message = 'Gagal memproses simulasi: ' . htmlspecialchars($e->getMessage());
        }
    }
}

// Ambil detail tagihan dan cek ownership (mapping ke tabel Wajib_Pajak)
$tagihan = null;
if ($idTagihan > 0) {
    // Query langsung dari Tagihan_Pajak
    $sql = "SELECT id_tagihan, jumlah_pajak, status_pembayaran, id_wajib_pajak
            FROM Tagihan_Pajak
            WHERE id_tagihan = ? LIMIT 1";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('i', $idTagihan);
        if ($stmt->execute()) {
            $stmt->bind_result($tid, $tjumlah, $tstatus, $tid_wp);
            if ($stmt->fetch()) {
                // Normalisasi nilai
                $tid_wp_int = (int)$tid_wp;

                // Cek kepemilikan: cocokkan dengan id_user (beberapa instalasi pakai users.id_user sebagai id_wajib_pajak),
                // atau cocokkan dengan mapping id_wajib_pajak yang kita cari dari tabel Wajib_Pajak via email
                $owns = false;
                if ($user_id && $tid_wp_int === (int)$user_id) {
                    $owns = true;
                }
                if (!$owns && $id_wajib_pajak_mapping && $tid_wp_int === (int)$id_wajib_pajak_mapping) {
                    $owns = true;
                }

                if ($owns) {
                    $tagihan = [
                        'id_tagihan'        => $tid,
                        'jumlah_pajak'      => $tjumlah,
                        'periode'           => '',
                        'jatuh_tempo'       => '',
                        'status_pembayaran' => $tstatus,
                        'id_wajib_pajak'    => $tid_wp_int,
                    ];
                }
            }
        }
        $stmt->close();
    }
}

if (!$tagihan) {
    // Jika masih tidak ketemu, tampilkan debug info dan kasih opsi kembali
    $debug_msg = "Debug Info:<br>";
    $debug_msg .= "ID Tagihan: " . htmlspecialchars($idTagihan) . "<br>";
    $debug_msg .= "User ID (dari users.id_user): " . htmlspecialchars($user_id ?? 'null') . "<br>";
    $debug_msg .= "Username: " . htmlspecialchars($username ?? 'null') . "<br>";
    $debug_msg .= "Email: " . htmlspecialchars($user_email ?? 'null') . "<br>";
    $debug_msg .= "ID Wajib Pajak (mapping via email): " . htmlspecialchars($id_wajib_pajak_mapping ?? 'null') . " (type: " . gettype($id_wajib_pajak_mapping) . ")<br>";
    
    // Query untuk lihat data tagihan yang ada (tanpa filter ownership)
    $all_sql = "SELECT id_tagihan, id_wajib_pajak, jumlah_pajak FROM Tagihan_Pajak WHERE id_tagihan = ? LIMIT 1";
    $all_stmt = $conn->prepare($all_sql);
    if ($all_stmt) {
        $all_stmt->bind_param('i', $idTagihan);
        $all_stmt->execute();
        $all_res = $all_stmt->get_result();
        if ($all_res && $all_res->num_rows > 0) {
            $all_row = $all_res->fetch_assoc();
            $debug_msg .= "<hr>";
            $debug_msg .= "Tagihan ditemukan di DB:<br>";
            $debug_msg .= "  - id_wajib_pajak: " . htmlspecialchars($all_row['id_wajib_pajak']) . " (type: " . gettype($all_row['id_wajib_pajak']) . ")<br>";
            $debug_msg .= "  - jumlah_pajak: " . htmlspecialchars($all_row['jumlah_pajak']) . "<br>";
            
            $wp_db = (int)$all_row['id_wajib_pajak'];
            $wp_map = (int)$id_wajib_pajak_mapping;
            $debug_msg .= "Perbandingan: (int)" . $wp_map . " === (int)" . $wp_db . " ? " . ($wp_map === $wp_db ? 'TRUE' : 'FALSE') . "<br>";
            
            if ($id_wajib_pajak_mapping) {
                if ((int)$all_row['id_wajib_pajak'] === $id_wajib_pajak_mapping) {
                    $debug_msg .= "<strong style='color:green'>✓ Cocok! Tagihan ini milik Anda.</strong>";
                } else {
                    $debug_msg .= "<strong style='color:red'>✗ Mismatch! Tagihan id_wajib_pajak " . htmlspecialchars($all_row['id_wajib_pajak']) . " tidak cocok dengan mapping Anda " . htmlspecialchars($id_wajib_pajak_mapping) . "</strong>";
                }
            } else {
                $debug_msg .= "<strong style='color:orange'>⚠ Tidak ada mapping wajib_pajak ditemukan untuk email Anda</strong>";
            }
        } else {
            $debug_msg .= "Tagihan ID #" . htmlspecialchars($idTagihan) . " tidak ditemukan di database";
        }
        $all_stmt->close();
    }
    
    die('<div class="alert alert-danger" style="padding:15px;background:#f8d7da;border:1px solid #f5c6cb;border-radius:4px;margin:10px 0">'
        . '<h4>Akses Ditolak</h4>'
        . '<p>' . $debug_msg . '</p>'
        . '<p><a href="dashboard_wajib_pajak.php">Kembali ke Dashboard</a></p>'
        . '</div>');
}

// Bank selection
$selectedBankCode = $_POST['bank_code'] ?? ($_GET['bank_code'] ?? ($channels[0]['code'] ?? '111'));
$selectedBankName = $channels[0]['name'] ?? 'Bank Transfer';
foreach ($channels as $c) if ($c['code'] === $selectedBankCode) { $selectedBankName = $c['name']; break; }

// Generate VA & reference jika belum lunas
$va = '';
$ref = '';
if (($tagihan['status_pembayaran'] ?? '') !== 'Lunas') {
    $va = $selectedBankCode . str_pad($idTagihan, 10, '0', STR_PAD_LEFT);
    $ref = 'SIM-' . $selectedBankCode . '-' . $idTagihan . '-' . time();

    $methodName = 'VA ' . $selectedBankName;
    $sqlPay = "INSERT INTO pembayaran_pajak (id_tagihan, jumlah_bayar, tanggal_bayar, metode_pembayaran, `status`, `reference`, created_at, updated_at) VALUES (?, ?, NOW(), ?, 'Pending', ?, NOW(), NOW()) ON DUPLICATE KEY UPDATE metode_pembayaran=VALUES(metode_pembayaran), `reference`=VALUES(`reference`), updated_at=NOW()";
    $stmtPay = $conn->prepare($sqlPay);
    if ($stmtPay) {
        $stmtPay->bind_param('idss', $idTagihan, $tagihan['jumlah_pajak'], $methodName, $ref);
        $stmtPay->execute();
        $stmtPay->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Simulasi Pembayaran - Taxify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .shell{max-width:900px;margin:28px auto;padding:18px}
        .row{display:flex;gap:12px;align-items:flex-start}
        label{display:block;margin-bottom:6px;font-weight:600}
        input,select{padding:8px;border-radius:8px;border:1px solid #d1d5db}
        .note{color:#6b7280}
        .result{background:#f8fafc;padding:12px;border-radius:8px;border:1px solid #e6eef8}
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<div class="shell">
    <h1>Simulasi Pembayaran</h1>
    <?php if ($message): ?><div class="note"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

    <div style="max-width:700px">
        <div style="margin-bottom:12px">
            <strong>ID Tagihan:</strong> <?= htmlspecialchars($tagihan['id_tagihan']); ?>
        </div>
        <div style="margin-bottom:8px">
            <strong>Total:</strong> Rp <?= number_format($tagihan['jumlah_pajak'],0,',','.'); ?>
        </div>

        <?php if (($tagihan['status_pembayaran'] ?? '') === 'Lunas'): ?>
            <div class="note">Tagihan ini sudah Lunas.</div>
        <?php else: ?>
            <form method="post" id="paymentForm">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <div style="margin-bottom:12px">
                    <label for="bank_code">Pilih Bank / Channel</label>
                    <select id="bank_code" name="bank_code" class="">
                        <?php foreach ($channels as $c): ?>
                            <option value="<?php echo htmlspecialchars($c['code']); ?>" <?php echo ($c['code'] === $selectedBankCode) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="action" value="change_bank" style="margin-left:8px;padding:6px 10px;border-radius:6px;border:1px solid #cbd5e1;background:#f3f4f6;">Terapkan</button>
                </div>

                <div style="margin-bottom:12px">
                    <label>Nomor Virtual Account</label>
                    <div class="result"><?= htmlspecialchars($va) ?> <small style="display:block">Reference: <?= htmlspecialchars($ref) ?></small></div>
                </div>

                <input type="hidden" name="ref_code" value="<?php echo htmlspecialchars($ref); ?>">
                <div>
                    <button type="submit" name="action" value="simulate_pay" class="btn">Simulasi Bayar Sekarang</button>
                    <a href="dashboard_wajib_pajak.php" class="btn" style="margin-left:8px">Batal</a>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <p class="note" style="margin-top:14px">Catatan: Konfirmasi pembayaran oleh Instansi akan men-set status pembayaran menjadi <strong>Sukses</strong> dan tagihan menjadi <strong>Lunas</strong>.</p>
</div>
</body>
</html>
<?php // duplicate block removed - end of file ?>
