<?php
// Instansi session namespace
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

// Guard: only Instansi
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'Instansi') {
    header('Location: login_instansi.php');
    exit();
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    try {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } catch (Exception $e) {
        $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
    }
}

$message = '';

// Handle approve/reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        die('Invalid CSRF token');
    }

    $wp_id = isset($_POST['wp_id']) ? (int)$_POST['wp_id'] : 0;
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $catatan = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';

    if ($user_id > 0 && in_array($action, ['approve', 'reject'], true)) {
        // perform updates in transaction on users table (project stores WP profile in users)
        $conn->begin_transaction();
        try {
            $instansi_id = isset($_SESSION['instansi_id']) ? (int)$_SESSION['instansi_id'] : null;
            if ($action === 'approve') {
                $u_stmt = $conn->prepare("UPDATE users SET is_verified = 1, is_active = 1, status_verifikasi = 'Disetujui' WHERE id_user = ? LIMIT 1");
                $u_stmt->bind_param('i', $user_id);
                $u_stmt->execute();
                $u_stmt->close();

                $message = 'Akun berhasil disetujui.';
            } else {
                $u_stmt = $conn->prepare("UPDATE users SET is_verified = 0, is_active = 0, status_verifikasi = 'Ditolak' WHERE id_user = ? LIMIT 1");
                $u_stmt->bind_param('i', $user_id);
                $u_stmt->execute();
                $u_stmt->close();

                $message = 'Akun telah ditolak.';
            }

            // Optional: insert audit_log (if table exists)
            if (!empty($catatan)) {
                $log_stmt = $conn->prepare("INSERT INTO audit_log (user_id, action, note, created_at) VALUES (?, ?, ?, NOW())");
                if ($log_stmt) {
                    $act = ($action === 'approve') ? 'approve_wp' : 'reject_wp';
                    $log_stmt->bind_param('iss', $user_id, $act, $catatan);
                    $log_stmt->execute();
                    $log_stmt->close();
                }
            }

            $conn->commit();
        } catch (Exception $e) {
            $conn->rollback();
            $message = 'Terjadi kesalahan: ' . htmlspecialchars($e->getMessage());
        }
    }
    // regenerate token to avoid resubmission
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    header('Location: verifikasi_akun_wp.php?msg=' . urlencode($message));
    exit();
}

// Fetch pending WP accounts from users table (project uses a single users table for WP profile)
$pending_sql = "
    SELECT u.id_user AS user_id, u.username, u.email, u.nik AS nik_npwp, u.status_verifikasi, u.alamat_wajib_pajak, u.nomor_telepon
    FROM users u
    WHERE (u.role = 'Wajib Pajak' OR u.role = 'WP')
        AND (u.is_verified = 0 OR u.is_verified IS NULL OR u.status_verifikasi = 'Menunggu')
    ORDER BY u.id_user DESC
";
$pending = $conn->query($pending_sql);

$notice = $_GET['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Verifikasi Akun Wajib Pajak - Taxify</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .page{max-width:1100px;margin:28px auto;padding:18px}
        table{width:100%;border-collapse:collapse}
        th,td{padding:10px;border:1px solid #eef2f7;text-align:left}
        th{background:#fbfdff}
        .actions{display:flex;gap:8px;align-items:center}
        .btn{padding:8px 12px;border-radius:8px;border:0;cursor:pointer}
        .btn-approve{background:#10b981;color:#fff}
        .btn-reject{background:#ef4444;color:#fff}
        .note{color:#6b7280;font-size:0.9rem}
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<div class="page">
    <h1>Verifikasi Akun Wajib Pajak</h1>
    <?php if ($notice): ?>
        <div class="note"><?php echo htmlspecialchars($notice); ?></div>
    <?php endif; ?>

    <?php if ($pending && $pending->num_rows > 0): ?>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Username</th>
                    <th>NPWP/NIK</th>
                    <th>Email</th>
                    <th>Telepon</th>
                    <th>Alamat</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php $i = 1; while ($row = $pending->fetch_assoc()): ?>
                <tr>
                    <td><?php echo $i++; ?></td>
                    <td><?php echo htmlspecialchars($row['username']); ?></td>
                    <td><?php echo htmlspecialchars($row['nik_npwp'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                    <td><?php echo htmlspecialchars($row['nomor_telepon'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($row['alamat_wajib_pajak'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($row['status_verifikasi'] ?? 'Menunggu'); ?></td>
                    <td>
                        <form method="POST" style="display:grid;gap:6px;"> 
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="user_id" value="<?php echo (int)$row['user_id']; ?>">
                            <select name="action">
                                <option value="approve">Setujui</option>
                                <option value="reject">Tolak</option>
                            </select>
                            <textarea name="catatan" placeholder="Catatan (opsional)" rows="2" style="width:220px"></textarea>
                            <div class="actions">
                                <button type="submit" class="btn btn-approve">Kirim</button>
                            </div>
                        </form>
                    </td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>Tidak ada akun Wajib Pajak yang menunggu verifikasi.</p>
    <?php endif; ?>
</div>
</body>
</html>
