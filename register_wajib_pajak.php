<?php
include 'includes/db_connection.php';

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password_raw = $_POST['password'];
    $role = 'Wajib Pajak';
    $email = trim($_POST['email']);
    $nomor_telepon = trim($_POST['nomor_telepon']);

    if (strlen($password_raw) < 6) {
        $error = 'Password minimal 6 karakter.';
    } else {
        $password = password_hash($password_raw, PASSWORD_DEFAULT);

        // Query untuk menambahkan user
        $sql = "INSERT INTO Users (username, password, role, email, nomor_telepon)
                VALUES ('$username', '$password', '$role', '$email', '$nomor_telepon')";

        if ($conn->query($sql) === TRUE) {
            // Set verification flags on users table so Instansi dapat melihat pendaftar
            $user_id = $conn->insert_id;
            $u_stmt = $conn->prepare("UPDATE users SET is_verified = 0, is_active = 0, status_verifikasi = 'Menunggu' WHERE id_user = ? LIMIT 1");
            if ($u_stmt) {
                $u_stmt->bind_param('i', $user_id);
                $u_stmt->execute();
                $u_stmt->close();
            }

            $success = "Pendaftaran berhasil! Silakan login. Status: Menunggu verifikasi oleh Instansi.";
        } else {
            $error = 'Terjadi kesalahan saat menyimpan data. Silakan coba lagi.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Wajib Pajak</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --accent: #f97316;
            --muted: #94a3b8;
            --background: #f8fafc;
            --surface: #ffffff;
            --text: #0f172a;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: 'Poppins', Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 80px 24px 100px;
            /* background image with light overlay to keep readability */
            background-image: linear-gradient(rgba(255,255,255,0.6), rgba(255,255,255,0.6)), url('assets/images/background.jpeg');
            background-size: cover;
            background-position: center;
            color: var(--text);
        }

        .register-shell {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 0;
            width: min(100%, 1040px);
            background: var(--surface);
            border-radius: 28px;
            box-shadow: 0 35px 80px rgba(15, 23, 42, 0.15);
            overflow: hidden;
        }

        .info-panel {
            padding: 56px 48px;
            background: linear-gradient(135deg, rgba(37,99,235,0.95), rgba(37,99,235,0.8));
            color: #fff;
            position: relative;
        }

        .info-panel h1 {
            font-size: clamp(2rem, 4vw, 2.6rem);
            margin: 0 0 16px;
        }

        .info-panel p {
            line-height: 1.6;
            margin-bottom: 28px;
            opacity: 0.9;
        }

        .feature-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: grid;
            gap: 18px;
        }

        .feature-list li {
            display: flex;
            gap: 12px;
            align-items: start;
        }

        .feature-icon {
            width: 36px;
            height: 36px;
            border-radius: 12px;
            background: rgba(255,255,255,0.2);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
        }

        .form-panel {
            padding: 56px 48px;
        }

        .form-panel h2 {
            margin-top: 0;
            font-size: 2rem;
        }

        .form-panel p {
            margin: 8px 0 32px;
            color: var(--muted);
        }

        form {
            display: grid;
            gap: 20px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        label {
            font-weight: 500;
        }

        input {
            padding: 14px 16px;
            border-radius: 16px;
            border: 1px solid #cbd5f5;
            font-size: 1rem;
            transition: border 0.2s ease, box-shadow 0.2s ease;
        }

        input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37,99,235,0.15);
        }

        .alert {
            border-radius: 16px;
            padding: 14px 18px;
            font-size: 0.95rem;
            border: 1px solid transparent;
        }

        .alert.success {
            background: #ecfdf5;
            border-color: #a7f3d0;
            color: #047857;
        }

        .alert.error {
            background: #fef2f2;
            border-color: #fecaca;
            color: #b91c1c;
        }

        button {
            margin-top: 8px;
            border: none;
            border-radius: 18px;
            padding: 16px;
            font-size: 1rem;
            font-weight: 600;
            color: #fff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        button:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 30px rgba(37,99,235,0.25);
        }

        .login-cta {
            margin-top: 24px;
            text-align: center;
            color: var(--muted);
        }

        .login-cta a {
            color: var(--accent);
            text-decoration: none;
            font-weight: 600;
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
                padding: 80px 16px 100px;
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

            .info-panel, .form-panel {
                padding: 40px 28px;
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
            <a href="login.php">Masuk</a>
        </div>
    </header>

    <main class="content">
        <div class="register-shell">
        <div class="info-panel">
            <h1>Bergabung & Atur Kewajiban Pajak Lebih Mudah</h1>
            <p>Daftarkan akun Wajib Pajak Anda dan nikmati pengelolaan data, status setoran, hingga pengingat pajak yang tersinkron otomatis dengan instansi terkait.</p>
            <ul class="feature-list">
                <li>
                    <span class="feature-icon">📄</span>
                    <div>
                        <strong>Dokumentasi Terpusat</strong>
                        <br>Unggah dan pantau arsip perpajakan dalam satu portal.
                    </div>
                </li>
                <li>
                    <span class="feature-icon">🔔</span>
                    <div>
                        <strong>Pengingat Proaktif</strong>
                        <br>Notifikasi otomatis sebelum jatuh tempo kewajiban.
                    </div>
                </li>
                <li>
                    <span class="feature-icon">🤝</span>
                    <div>
                        <strong>Kolaborasi Instansi</strong>
                        <br>Koordinasi cepat dengan petugas pajak pendamping.
                    </div>
                </li>
            </ul>
        </div>
        <div class="form-panel">
            <h2>Pendaftaran Wajib Pajak</h2>
            <p>Lengkapi informasi berikut untuk membuat akun baru.</p>

            <?php if (!empty($success)): ?>
                <div class="alert success"><?php echo $success; ?></div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form action="register_wajib_pajak.php" method="POST" novalidate>
                <div class="field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" placeholder="Pilih username unik" required>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Minimal 6 karakter" required>
                </div>

                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" placeholder="nama@email.com" required>
                </div>

                <div class="field">
                    <label for="nomor_telepon">Nomor Telepon</label>
                    <input type="text" id="nomor_telepon" name="nomor_telepon" placeholder="Contoh: 0812xxxx" required>
                </div>

                <button type="submit">Daftar Sekarang</button>
            </form>

            <div class="login-cta">
                Sudah punya akun? <a href="login.php">Masuk di sini</a>
            </div>
        </div>
        </div>
    </main>

    <footer class="site-footer">
            <div class="left">
                <strong>Taxify</strong>
                <div>Instansi Pelayanan Pajak Daerah — Jl. Merdeka No.123, Kota Contoh</div>
                <div>Tel: (021) 555-1234 • Email: info@taxify.local</div>
            </div>
            <div class="right">
                &copy; <?php echo date('Y'); ?> Taxify
            </div>
        </footer>

</body>
</html>
