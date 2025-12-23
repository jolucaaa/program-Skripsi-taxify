<?php
// Use a dedicated session name for instansi users to avoid clashing with WP sessions
session_name('taxify_instansi');
session_start();
include 'includes/db_connection.php';

$login_error = '';
$reset_error = '';
$reset_success = '';
$active_tab = 'login';
$reset_master_key = 'TAXIFY-RESET-2025'; // Ganti untuk keamanan produksi

// Handle CAPTCHA refresh request
if (isset($_GET['refresh_captcha']) && $_GET['refresh_captcha'] === '1') {
    $_SESSION['captcha_num1'] = rand(1, 9);
    $_SESSION['captcha_num2'] = rand(1, 9);
    // Redirect to clear the query string
    header("Location: login_instansi.php#tab-login");
    exit();
}

// Ensure a CAPTCHA question exists for the session
if (!isset($_SESSION['captcha_num1']) || !isset($_SESSION['captcha_num2'])) {
    $_SESSION['captcha_num1'] = rand(1, 9);
    $_SESSION['captcha_num2'] = rand(1, 9);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_type = $_POST['form_type'] ?? 'login';
    $active_tab = $form_type === 'reset_password' ? 'reset' : 'login';

    if ($form_type === 'reset_password') {
        $reset_username = isset($_POST['reset_username']) ? trim($_POST['reset_username']) : '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $reset_key_input = isset($_POST['reset_key']) ? trim($_POST['reset_key']) : '';

        if ($reset_key_input === '') {
            $reset_error = 'Kunci reset wajib diisi.';
        } elseif ($reset_key_input !== $reset_master_key) {
            $reset_error = 'Kunci reset yang Anda masukkan salah.';
        } elseif ($reset_username === '') {
            $reset_error = 'Username tidak boleh kosong.';
        } elseif ($new_password === '' || $confirm_password === '') {
            $reset_error = 'Password baru dan konfirmasi harus diisi.';
        } elseif ($new_password !== $confirm_password) {
            $reset_error = 'Konfirmasi password tidak cocok.';
        } elseif (strlen($new_password) < 6) {
            $reset_error = 'Password baru minimal 6 karakter.';
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $sql_reset = "UPDATE users_instansi SET password = ? WHERE username = ? AND role = 'Instansi'";
            $stmt_reset = $conn->prepare($sql_reset);

            if ($stmt_reset) {
                $stmt_reset->bind_param('ss', $hashed_password, $reset_username);
                if ($stmt_reset->execute() && $stmt_reset->affected_rows > 0) {
                    $reset_success = 'Password untuk "' . $reset_username . '" berhasil diperbarui. Silakan login menggunakan password baru.';
                    $active_tab = 'login';
                } else {
                    $reset_error = 'Username tidak ditemukan atau bukan akun Instansi.';
                }
                $stmt_reset->close();
            } else {
                $reset_error = 'Terjadi kesalahan saat mempersiapkan query reset: ' . $conn->error;
            }
        }
    } else {
        // Ambil data dari form login
        $username = isset($_POST['username']) ? trim($_POST['username']) : '';
        $password = isset($_POST['password']) ? $_POST['password'] : '';
        $captcha_input = isset($_POST['captcha']) ? trim($_POST['captcha']) : '';
        $captcha_answer = $_SESSION['captcha_num1'] + $_SESSION['captcha_num2'];

        // Validasi CAPTCHA
        if ($captcha_input === '' || intval($captcha_input) !== $captcha_answer) {
            $login_error = 'Jawaban CAPTCHA salah!';
            $_SESSION['captcha_num1'] = rand(1, 9);
            $_SESSION['captcha_num2'] = rand(1, 9);
        } else {
            if ($conn->connect_error) {
                $login_error = 'Koneksi database gagal: ' . $conn->connect_error;
            } else {
                $sql = "SELECT * FROM users_instansi WHERE username = ? AND role = 'Instansi'";
                $stmt = $conn->prepare($sql);

                if ($stmt) {
                    $stmt->bind_param('s', $username);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    if ($result && $result->num_rows > 0) {
                        $user = $result->fetch_assoc();
                        if (password_verify($password, $user['password'])) {
                            // Ensure we are using instansi session
                            if (session_name() !== 'taxify_instansi') {
                                // reset session with correct name
                                $_SESSION = [];
                                if (ini_get('session.use_cookies')) {
                                    $params = session_get_cookie_params();
                                    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
                                }
                                session_destroy();
                                session_name('taxify_instansi');
                                session_start();
                            }
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['role'] = $user['role'];
                            $_SESSION['instansi_id'] = $user['id'] ?? null;
                            $_SESSION['full_name'] = $user['full_name'] ?? '';
                            unset($_SESSION['captcha_num1'], $_SESSION['captcha_num2']);
                            header("Location: dashboard_instansi.php");
                            exit();
                        }
                        $login_error = 'Password salah! Gunakan password terbaru atau reset melalui tab "Reset Password".';
                        $_SESSION['captcha_num1'] = rand(1, 9);
                        $_SESSION['captcha_num2'] = rand(1, 9);
                    } else {
                        $login_error = 'Username tidak ditemukan atau bukan akun Instansi.';
                        $_SESSION['captcha_num1'] = rand(1, 9);
                        $_SESSION['captcha_num2'] = rand(1, 9);
                    }
                    $stmt->close();
                } else {
                    $login_error = 'Terjadi kesalahan server saat mempersiapkan query.';
                }
            }
        }
    }
}

// Ambil daftar akun instansi untuk panel developer
$instansi_accounts = [];
$accounts_query = $conn->query("SELECT username, full_name, email, created_at FROM users_instansi ORDER BY id ASC");
if ($accounts_query) {
    while ($row = $accounts_query->fetch_assoc()) {
        $instansi_accounts[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Instansi</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        /* ============================================
           CSS VARIABLES
           ============================================ */
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --accent: #f97316;
            --muted: #94a3b8;
            --background: #f4f6fb;
            --surface: #ffffff;
            --text: #0f172a;
            --text-muted: #475569;
            --border: #cbd5f5;
            --error-bg: #fee2e2;
            --error-text: #b91c1c;
            --error-border: #fecaca;
        }

        /* ============================================
           RESET & BASE STYLES
           ============================================ */
        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', Arial, sans-serif;
            margin: 0;
            min-height: 100vh;
            padding: 0;
            padding-top: 60px;
            padding-bottom: 80px;
            background-image: linear-gradient(rgba(255,255,255,0.6), rgba(255,255,255,0.6)), url('assets/images/background.jpeg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;
            color: var(--text);
            display: flex;
            flex-direction: column;
        }

        /* ============================================
           LAYOUT
           ============================================ */
        .login-shell {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            width: 100%;
            max-width: 960px;
            margin: 36px auto;
            background: rgba(255,255,255,0.88);
            border-radius: 24px;
            box-shadow: 0 25px 70px rgba(15, 23, 42, 0.12);
            overflow: hidden;
        }

        /* ============================================
           HERO PANEL
           ============================================ */
        .hero-panel {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            padding: 48px 40px;
            position: relative;
        }

        .hero-panel::after {
            content: '';
            position: absolute;
            inset: 32px;
            border: 1px solid rgba(255,255,255,0.25);
            border-radius: 20px;
            pointer-events: none;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            background: rgba(255,255,255,0.15);
            border-radius: 999px;
            font-size: 0.85rem;
            margin-bottom: 32px;
        }

        .hero-panel h1 {
            font-size: clamp(1.8rem, 4vw, 2.4rem);
            margin: 0 0 16px;
            font-weight: 600;
        }

        .hero-panel p {
            margin: 0 0 24px;
            opacity: 0.9;
            line-height: 1.6;
        }

        .stat-card {
            display: flex;
            align-items: center;
            gap: 12px;
            background: rgba(255,255,255,0.12);
            border-radius: 18px;
            padding: 16px;
            margin-top: 24px;
        }

        .stat-card span {
            font-size: 1.75rem;
            font-weight: 600;
        }

        /* ============================================
           FORM PANEL
           ============================================ */
        .form-panel {
            padding: 48px 40px;
        }

        .form-panel h2 {
            margin: 0;
            font-size: 1.8rem;
            font-weight: 600;
        }

        .form-panel p {
            margin: 8px 0 32px;
            color: var(--text-muted);
            line-height: 1.6;
        }

        /* ============================================
           FORM ELEMENTS
           ============================================ */
        form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .input-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        label {
            font-weight: 500;
            color: var(--text);
        }

        input[type="text"],
        input[type="password"],
        input[type="email"] {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 12px 14px;
            font-size: 1rem;
            font-family: inherit;
            transition: border 0.15s ease, box-shadow 0.15s ease;
            background: #ffffff;
        }

        input[type="text"]:focus,
        input[type="password"]:focus,
        input[type="email"]:focus {
            outline: none;
            border-color: rgba(37,99,235,0.9);
            box-shadow: 0 6px 18px rgba(37,99,235,0.08);
        }

        input[type="checkbox"] {
            margin-right: 8px;
            cursor: pointer;
        }

        /* ============================================
           CAPTCHA
           ============================================ */
        .captcha-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .captcha-wrapper {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .captcha-image {
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 4px;
            background: #fff;
            cursor: pointer;
            transition: opacity 0.2s ease;
        }

        .captcha-image:hover {
            opacity: 0.8;
        }

        .captcha-image img {
            display: block;
            height: 50px;
            width: auto;
        }

        .captcha-refresh {
            padding: 8px 12px;
            background: var(--background);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--primary);
            font-size: 0.875rem;
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .captcha-refresh:hover {
            background: rgba(37,99,235,0.1);
        }

        /* ============================================
           HELPER ROW
           ============================================ */
        .helper-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.95rem;
            gap: 12px;
        }

        .helper-row > div {
            display: flex;
            align-items: center;
        }

        .helper-row label {
            margin: 0;
            font-weight: 400;
            cursor: pointer;
            color: var(--text-muted);
        }

        .helper-row a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            transition: opacity 0.2s ease;
        }

        .helper-row a:hover {
            opacity: 0.8;
            text-decoration: underline;
        }

        /* ============================================
           BUTTONS
           ============================================ */
        button[type="submit"] {
            border: none;
            border-radius: 8px;
            padding: 14px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            font-size: 1rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: transform 0.12s ease, box-shadow 0.12s ease;
            width: 100%;
        }

        button[type="submit"]:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 18px rgba(37,99,235,0.16);
        }

        button[type="submit"]:active {
            transform: translateY(0);
        }

        /* ============================================
           CTA LINKS
           ============================================ */
        .register-cta {
            margin-top: 24px;
            font-size: 0.95rem;
            color: var(--text-muted);
            text-align: center;
        }

        .register-cta a {
            color: var(--accent);
            font-weight: 600;
            text-decoration: none;
            transition: opacity 0.2s ease;
        }

        .register-cta a:hover {
            opacity: 0.8;
            text-decoration: underline;
        }
        .form-tabs {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }
        .form-tab-btn {
            border: none;
            border-radius: 12px;
            padding: 12px 16px;
            font-weight: 600;
            background: #e5e7eb;
            color: #475569;
            cursor: pointer;
            transition: background 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
        }
        .form-tab-btn.active {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            box-shadow: 0 12px 20px rgba(37,99,235,0.25);
        }
        .tab-pane {
            display: none;
            animation: fadeIn 0.2s ease;
        }
        .tab-pane.active {
            display: block;
        }
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(6px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .alert-success {
            border-radius: 14px;
            padding: 12px 16px;
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #bbf7d0;
            margin-bottom: 16px;
            font-size: 0.95rem;
            line-height: 1.5;
        }
        .reset-note {
            font-size: 0.9rem;
            color: #0f172a;
            background: #eef2ff;
            padding: 10px 14px;
            border-radius: 10px;
            border: 1px solid #c7d2fe;
            margin-bottom: 16px;
        }
        /* Dev panel hidden for security in production */
        .dev-panel {
            display: none !important;
        }

        /* ============================================
           ALERTS
           ============================================ */
        .alert {
            border-radius: 14px;
            padding: 12px 16px;
            background: var(--error-bg);
            color: var(--error-text);
            border: 1px solid var(--error-border);
            margin-bottom: 16px;
            font-size: 0.95rem;
            line-height: 1.5;
        }

        /* ============================================
           NAVBAR
           ============================================ */
        .navbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            width: 100%;
            background: rgba(255,255,255,0.92);
            border-bottom: 1px solid rgba(229,231,235,0.8);
            padding: 12px 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            z-index: 1000;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            backdrop-filter: blur(8px);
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

        .navbar .nav-actions {
            display: flex;
            gap: 16px;
            align-items: center;
        }

        .navbar .nav-actions a {
            color: var(--text);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.95rem;
            padding: 8px 16px;
            border-radius: 8px;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        .navbar .nav-actions a:hover {
            background-color: rgba(244,246,251,1);
            color: var(--primary);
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
            background: rgba(248,250,252,0.92);
            border-top: 1px solid rgba(229,231,235,0.8);
            padding: 16px 32px;
            margin: 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 14px;
            color: #374151;
            z-index: 100;
            box-shadow: 0 -1px 3px rgba(0, 0, 0, 0.04);
            backdrop-filter: blur(8px);
        }

        .site-footer .left {
            max-width: 720px;
        }

        .site-footer .left strong {
            display: block;
            margin-bottom: 6px;
            color: #0f172a;
            font-weight: 600;
        }

        .site-footer .left div {
            margin: 4px 0;
            color: #6b7280;
            font-size: 0.9rem;
        }

        .site-footer .right {
            text-align: right;
            color: #6b7280;
            font-size: 0.9rem;
        }

        /* ============================================
           RESPONSIVE
           ============================================ */
        @media (max-width: 768px) {
            body {
                padding-top: 60px;
                padding-left: 12px;
                padding-right: 12px;
                padding-bottom: 100px;
            }

            .navbar {
                padding: 12px 16px;
            }

            .navbar .nav-actions {
                gap: 8px;
            }

            .navbar .nav-actions a {
                padding: 6px 12px;
                font-size: 0.875rem;
            }

            .hero-panel {
                text-align: center;
                padding: 40px 32px;
            }

            .hero-panel::after {
                inset: 16px;
            }

            .form-panel {
                padding: 40px 32px;
            }

            .login-shell {
                border-radius: 16px;
                margin-top: 24px;
                margin-bottom: 24px;
            }

            .site-footer {
                padding: 12px 16px;
                flex-direction: column;
                gap: 8px;
                text-align: center;
            }

            .site-footer .right {
                text-align: center;
            }

            .captcha-wrapper {
                flex-direction: column;
                align-items: stretch;
            }

            .captcha-refresh {
                width: 100%;
                text-align: center;
            }
        }

        @media (max-width: 480px) {
            .hero-panel,
            .form-panel {
                padding: 32px 24px;
            }
        }
    </style>
</head>
<body>

    <header class="navbar">
        <div class="logo">
            <a class="logo-link" href="index.php">
                <img src="assets/images/taxify_logo.png" alt="Taxify logo">
            </a>
        </div>
        <div class="nav-actions">
            <a href="index.php">Beranda</a>
            <a href="login.php">Login Wajib Pajak</a>
        </div>
    </header>

    <div class="login-shell">
        <div class="hero-panel">
            <div class="hero-badge">
                <span>🏛️</span>
                <strong>Taxify Instansi</strong>
            </div>
            <h1>Masuk sebagai Instansi</h1>
            <p>Portal akses khusus untuk instansi pelayanan pajak daerah. Kelola data wajib pajak, proses tagihan, dan pantau status kewajiban pajak dengan sistem terintegrasi.</p>
            <div class="stat-card">
                <span>🔒</span>
                <div>
                    Sistem keamanan multi-level dengan CAPTCHA
                    <br>Akses terbatas untuk petugas instansi terverifikasi
                </div>
            </div>
        </div>
        <div class="form-panel">
            <h2>Single Sign On (SSO)</h2>
            <p>Pilih tab di bawah ini untuk login atau melakukan reset password akun instansi.</p>

            <div class="form-tabs">
                <button type="button" class="form-tab-btn <?php echo $active_tab === 'login' ? 'active' : ''; ?>" data-target="tab-login">Login Instansi</button>
                <button type="button" class="form-tab-btn <?php echo $active_tab === 'reset' ? 'active' : ''; ?>" data-target="tab-reset">Reset Password</button>
            </div>

            <div id="tab-login" class="tab-pane <?php echo $active_tab === 'login' ? 'active' : ''; ?>">
                <?php if (!empty($login_error)): ?>
                    <div class="alert"><?php echo htmlspecialchars($login_error); ?></div>
                <?php endif; ?>

                <form action="login_instansi.php" method="POST" novalidate>
                    <input type="hidden" name="form_type" value="login">
                    <div class="input-field">
                        <label for="username">Username Instansi</label>
                        <input type="text" id="username" name="username" placeholder="contoh: admin_instansi_1" required autocomplete="username">
                    </div>
                    
                    <div class="input-field">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="Masukkan password Anda" required autocomplete="current-password">
                    </div>

                    <div class="input-field">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <label for="captcha" style="margin: 0; font-weight: 500;">Pertanyaan Keamanan</label>
                            <a href="login_instansi.php?refresh_captcha=1#tab-login" style="border: none; background: transparent; color: var(--primary); cursor: pointer; font-size: 0.9rem; text-decoration: none; font-weight: 500; padding: 0; transition: opacity 0.2s ease;" onmouseover="this.style.opacity='0.8'" onmouseout="this.style.opacity='1'">🔄 Ganti Soal</a>
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="color: var(--text); font-weight: 600; white-space: nowrap;"><?php echo $_SESSION['captcha_num1']; ?> + <?php echo $_SESSION['captcha_num2']; ?> = </span>
                            <input type="text" id="captcha" name="captcha" placeholder="Jawaban" required autocomplete="off" style="flex: 1; border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px 14px; font-size: 1rem; transition: border 0.15s ease, box-shadow 0.15s ease;" onfocus="this.style.borderColor='rgba(37,99,235,0.9)'; this.style.boxShadow='0 6px 18px rgba(37,99,235,0.08)'" onblur="this.style.borderColor='#e5e7eb'; this.style.boxShadow='none'">
                        </div>
                    </div>

                    <div class="helper-row">
                        <div>
                            <input type="checkbox" id="remember" name="remember">
                            <label for="remember">Ingat saya</label>
                        </div>
                        <a href="#tab-reset" onclick="document.querySelector('[data-target=\'tab-reset\']').click(); return false;">Lupa password?</a>
                    </div>

                    <button type="submit">Masuk ke Dashboard Instansi</button>
                </form>
            </div>

            <div id="tab-reset" class="tab-pane <?php echo $active_tab === 'reset' ? 'active' : ''; ?>">
                <div class="reset-note">
                    Gunakan form ini untuk memperbarui password akun instansi. Kunci reset default adalah
                    <code><?php echo htmlspecialchars($reset_master_key); ?></code> (ubah di kode untuk produksi).
                </div>

                <?php if (!empty($reset_error)): ?>
                    <div class="alert"><?php echo htmlspecialchars($reset_error); ?></div>
                <?php endif; ?>

                <?php if (!empty($reset_success)): ?>
                    <div class="alert-success"><?php echo htmlspecialchars($reset_success); ?></div>
                <?php endif; ?>

                <form action="login_instansi.php#tab-reset" method="POST">
                    <input type="hidden" name="form_type" value="reset_password">
                    <div class="input-field">
                        <label for="reset_username">Username Instansi</label>
                        <input type="text" id="reset_username" name="reset_username" placeholder="contoh: admin_instansi_1" required>
                    </div>
                    <div class="input-field">
                        <label for="new_password">Password Baru</label>
                        <input type="password" id="new_password" name="new_password" placeholder="Minimal 6 karakter" required>
                    </div>
                    <div class="input-field">
                        <label for="confirm_password">Konfirmasi Password Baru</label>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Ulangi password baru" required>
                    </div>
                    <div class="input-field">
                        <label for="reset_key">Kunci Reset</label>
                        <input type="text" id="reset_key" name="reset_key" placeholder="Masukkan kunci reset" required>
                    </div>
                    <button type="submit">Perbarui Password</button>
                </form>
            </div>

            <div class="register-cta">
                Bukan petugas instansi? <a href="login.php">Login sebagai Wajib Pajak</a>
            </div>

            <div class="dev-panel">
                <h3>Daftar Akun Instansi Tersedia</h3>
                <p>Tabel ini membantu Anda mengetahui username yang sudah ada. Jika lupa password, gunakan tab reset untuk memperbarui.</p>
                <div class="table-responsive" style="overflow-x:auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>Username</th>
                                <th>Nama Lengkap</th>
                                <th>Email</th>
                                <th>Dibuat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($instansi_accounts)): ?>
                                <?php foreach ($instansi_accounts as $acc): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($acc['username']); ?></td>
                                        <td><?php echo htmlspecialchars($acc['full_name'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($acc['email'] ?? '-'); ?></td>
                                        <td>
                                            <?php
                                            $created_display = '-';
                                            if (!empty($acc['created_at'])) {
                                                $created_display = date('d M Y H:i', strtotime($acc['created_at']));
                                            }
                                            echo htmlspecialchars($created_display);
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4">Belum ada data akun instansi di sistem.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="dev-note">
                    Tips: ubah nilai kunci reset pada variabel <code>$reset_master_key</code> agar hanya tim Anda yang mengetahui kodenya.
                </div>
            </div>
        </div>
    </div>
    
    <footer class="site-footer">
        <div class="left">
            <strong>Taxify</strong>
            <div>Instansi Pelayanan Pajak Daerah — Jl. Merdeka No.123, Kota Contoh</div>
            <div>Tel: (021) 555-1234</div>
        </div>
        <div class="right">
            &copy; <?php echo date('Y'); ?> Taxify
        </div>
    </footer>

    <script>
        (function () {
            const tabButtons = document.querySelectorAll('.form-tab-btn');
            const panes = document.querySelectorAll('.tab-pane');

            tabButtons.forEach(btn => {
                btn.addEventListener('click', function () {
                    tabButtons.forEach(b => b.classList.remove('active'));
                    panes.forEach(p => p.classList.remove('active'));
                    this.classList.add('active');
                    const targetId = this.getAttribute('data-target');
                    const pane = document.getElementById(targetId);
                    if (pane) {
                        pane.classList.add('active');
                    }
                });
            });
        })();
    </script>

</body>
</html>



