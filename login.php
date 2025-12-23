<?php
session_start();
include 'includes/db_connection.php';

$error = '';

// Handle CAPTCHA refresh request
if (isset($_GET['refresh_captcha']) && $_GET['refresh_captcha'] === '1') {
    $_SESSION['captcha_num1'] = rand(1, 9);
    $_SESSION['captcha_num2'] = rand(1, 9);
    // Redirect to clear the query string
    header("Location: login.php");
    exit();
}

// Ensure a CAPTCHA question exists
if (!isset($_SESSION['captcha_num1']) || !isset($_SESSION['captcha_num2'])) {
    $_SESSION['captcha_num1'] = rand(1, 9);
    $_SESSION['captcha_num2'] = rand(1, 9);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $captcha_input = isset($_POST['captcha']) ? trim($_POST['captcha']) : '';

    $captcha_answer = (isset($_SESSION['captcha_num1']) ? $_SESSION['captcha_num1'] : 0) + (isset($_SESSION['captcha_num2']) ? $_SESSION['captcha_num2'] : 0);

    // Validate CAPTCHA first
    if ($captcha_input === '' || intval($captcha_input) !== intval($captcha_answer)) {
        $error = 'Jawaban CAPTCHA salah!';
        // regenerate question
        $_SESSION['captcha_num1'] = rand(1, 9);
        $_SESSION['captcha_num2'] = rand(1, 9);
    } else {
        // Prepared statement to avoid SQL injection
        $sql = "SELECT * FROM users WHERE username = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $error = 'Terjadi kesalahan server.';
        } else {
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $result = $stmt->get_result();
            $stmt->close();

            if ($result && $result->num_rows > 0) {
                $row = $result->fetch_assoc();

                if (password_verify($password, $row['password'])) {
                    // If Wajib Pajak account not verified or inactive, block login
                    if (($row['role'] === 'Wajib Pajak' || $row['role'] === 'WP') && (empty($row['is_verified']) || $row['is_verified'] == 0 || empty($row['is_active']) || $row['is_active'] == 0)) {
                        $error = 'Akun belum diverifikasi instansi. Silakan tunggu verifikasi.';
                        $_SESSION['captcha_num1'] = rand(1, 9);
                        $_SESSION['captcha_num2'] = rand(1, 9);
                    } else {
                        // Jika password cocok, create a dedicated session name per role
                        $role = $row['role'];

                        // Clear any existing session data & cookie
                        $_SESSION = [];
                        if (ini_get('session.use_cookies')) {
                            $params = session_get_cookie_params();
                            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
                        }
                        session_destroy();

                        // Choose a session name per role and restart session
                        if ($role === 'Instansi') {
                            session_name('taxify_instansi');
                        } else {
                            session_name('taxify_wp');
                        }
                        session_start();

                        // Set session variables in the new session
                        $_SESSION['username'] = $row['username'];
                        $_SESSION['role'] = $role;  // Menyimpan peran pengguna
                        $_SESSION['user_id'] = isset($row['id_user']) ? $row['id_user'] : null;
                        // reset captcha so it can't be reused
                        unset($_SESSION['captcha_num1'], $_SESSION['captcha_num2']);

                        // Redirect ke halaman sesuai peran
                        if ($role == 'Instansi') {
                            header("Location: dashboard_instansi.php");
                        } else {
                            header("Location: dashboard_wajib_pajak.php");
                        }
                        exit();
                    }
                } else {
                    $error = 'Password salah!';
                    $_SESSION['captcha_num1'] = rand(1, 9);
                    $_SESSION['captcha_num2'] = rand(1, 9);
                }
            } else {
                $error = 'Username tidak ditemukan!';
                $_SESSION['captcha_num1'] = rand(1, 9);
                $_SESSION['captcha_num2'] = rand(1, 9);
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --accent: #f97316;
            --background: #f4f6fb;
            --text: #0f172a;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', Arial, sans-serif;
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            /* keep decorative gradients but add background image with overlay */
            background-image: linear-gradient(rgba(255,255,255,0.6), rgba(255,255,255,0.6)), url('assets/images/background.jpeg');
            background-size: cover;
            background-position: center;
            padding: 80px 24px 100px;
            color: var(--text);
        }

        .login-shell {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            width: min(100%, 960px);
            background: #fff;
            border-radius: 24px;
            box-shadow: 0 25px 70px rgba(15, 23, 42, 0.12);
            overflow: hidden;
        }

        .hero-panel {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            padding: 48px 40px;
            position: relative;
            text-align: left;
        }

        .hero-panel::after {
            content: '';
            position: absolute;
            inset: 32px;
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 16px;
            pointer-events: none;
            opacity: 0.6;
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
        }

        .hero-panel p {
            margin: 0 0 24px;
            opacity: 0.9;
            line-height: 1.5;
        }

        .features-list {
            list-style: none;
            padding: 0;
            margin: 20px 0 0 0;
            display: grid;
            gap: 10px;
        }

        .features-list li {
            display: flex;
            gap: 12px;
            align-items: flex-start;
            font-size: 0.95rem;
            color: rgba(255,255,255,0.95);
        }

        .feature-icon {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: rgba(255,255,255,0.12);
            flex-shrink: 0;
            font-size: 1rem;
        }

        .form-panel {
            padding: 48px 40px;
        }

        .form-panel h2 {
            margin: 0;
            font-size: 1.8rem;
        }

        .form-panel p {
            margin: 8px 0 32px;
            color: #475569;
        }

        form {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        label {
            font-weight: 500;
            margin-bottom: 6px;
        }

        .input-field {
            display: flex;
            flex-direction: column;
        }

        input {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 12px 14px;
            font-size: 1rem;
            transition: border 0.15s ease, box-shadow 0.15s ease;
            background: #ffffff;
        }

        input:focus {
            outline: none;
            border-color: rgba(37,99,235,0.9);
            box-shadow: 0 6px 18px rgba(37,99,235,0.08);
        }

        .helper-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.95rem;
            gap: 12px;
        }

        .helper-row a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
        }

        .helper-row a:hover {
            text-decoration: underline;
        }

        button {
            border: none;
            border-radius: 8px;
            padding: 14px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.12s ease, box-shadow 0.12s ease;
            width: 100%;
        }

        button:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 18px rgba(37,99,235,0.16);
        }

        .register-cta {
            margin-top: 24px;
            font-size: 0.95rem;
            color: #475569;
        }

        .register-cta a {
            color: var(--accent);
            font-weight: 600;
            text-decoration: none;
        }

        .alert {
            border-radius: 14px;
            padding: 12px 16px;
            background: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            margin-bottom: 12px;
            font-size: 0.95rem;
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

        /* center the main card between navbar and footer */
        .content {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: calc(100vh - 160px);
            padding: 24px;
        }

        @media (max-width: 768px) {
            body {
                padding: 80px 12px 100px;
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

            .site-footer {
                padding: 12px 16px;
                flex-direction: column;
                gap: 8px;
                text-align: center;
            }

            .site-footer .right {
                text-align: center;
            }

            .content {
                padding: 16px;
            }
        }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="logo"><a class="logo-link" href="index.php"><img src="assets/images/taxify_logo.png" alt="Taxify logo"></a></div>
        <div class="nav-actions">
            <a href="index.php">Beranda</a>
            <a href="register_wajib_pajak.php">Daftar</a>
        </div>
    </header>

    <main class="content">
        <div class="login-shell">
        <div class="hero-panel">
            <div class="hero-badge">
                <span>🔐</span>
                <strong>Taxify Security</strong>
            </div>
            <h1>Masuk untuk Kelola Kewajiban Pajak</h1>
            <p>Dashboard terpadu bagi Wajib Pajak dan Instansi untuk memantau status, mengunggah dokumen, serta mengatur pengingat kewajiban pajak secara real time.</p>
            <ul class="features-list">
                <li><span class="feature-icon">🛡️</span> Akses aman dengan verifikasi multi-level</li>
                <li><span class="feature-icon">👥</span> Support tim instansi siap membantu</li>
            </ul>
        </div>
        <div class="form-panel">
            <h2>Selamat Datang Kembali</h2>
            <p>Masukkan kredensial yang telah terdaftar untuk melanjutkan.</p>

            <?php if (!empty($error)): ?>
                <div class="alert"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form action="login.php" method="POST" novalidate>
                <div class="input-field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" placeholder="contoh: instansi001" required>
                </div>

                <div class="input-field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Masukkan password Anda" required>
                </div>

                <div class="captcha-field">
                    <label for="captcha">Verifikasi CAPTCHA</label>
                    <div class="captcha-inline">
                        <div class="captcha-question">Berapa hasil dari <strong><?php echo $_SESSION['captcha_num1']; ?> + <?php echo $_SESSION['captcha_num2']; ?></strong>?</div>
                        <input type="text" id="captcha" name="captcha" placeholder="Jawaban" required style="width:120px;padding:8px;border-radius:8px;border:1px solid #e5e7eb;">
                        <a href="login.php?refresh_captcha=1" class="captcha-refresh" aria-label="Ganti soal" style="background: transparent; border: none; color: var(--primary); cursor: pointer; font-size: 0.9rem; text-decoration: none; font-weight: 500; padding: 0; transition: opacity 0.2s ease;" onmouseover="this.style.opacity='0.8'" onmouseout="this.style.opacity='1'">🔄</a>
                    </div>
                </div>

                <div class="helper-row">
                    <div>
                        <input type="checkbox" id="remember">
                        <label for="remember">Ingat saya</label>
                    </div>
                    <a href="#">Lupa password?</a>
                </div>

                <button type="submit">Masuk ke Dashboard</button>
            </form>

            <div class="register-cta">
                Belum punya akun? <a href="register_wajib_pajak.php">Daftar sekarang</a>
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

</body>
</html>
