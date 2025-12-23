<?php
/**
 * Script untuk reset password instansi
 * Hapus file ini setelah selesai atau lindungi dengan autentikasi
 */

include 'includes/db_connection.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password'])) {
    $username = trim($_POST['username'] ?? '');
    $new_password = $_POST['new_password'] ?? '';
    
    if (empty($username) || empty($new_password)) {
        $error = 'Username dan password baru harus diisi!';
    } else {
        // Hash password baru
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update password di database
        $sql = "UPDATE users_instansi SET password = ? WHERE username = ?";
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            $stmt->bind_param('ss', $hashed_password, $username);
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $message = "Password untuk username '{$username}' berhasil direset!";
                } else {
                    $error = "Username '{$username}' tidak ditemukan atau password sama dengan yang lama.";
                }
            } else {
                $error = "Error: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $error = "Error preparing statement: " . $conn->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password Instansi</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 600px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h1 {
            color: #2563eb;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
        }
        input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
        }
        button {
            background: #2563eb;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
        }
        button:hover {
            background: #1d4ed8;
        }
        .message {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        .error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .warning {
            background: #fef3c7;
            color: #92400e;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border: 1px solid #fde68a;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Reset Password Instansi</h1>
        
        <div class="warning">
            <strong>⚠️ Peringatan:</strong> File ini sebaiknya dihapus atau dilindungi setelah selesai digunakan!
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="message success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label for="username">Username Instansi:</label>
                <input type="text" id="username" name="username" required placeholder="contoh: admin_instansi_1">
            </div>
            
            <div class="form-group">
                <label for="new_password">Password Baru:</label>
                <input type="password" id="new_password" name="new_password" required placeholder="Masukkan password baru">
            </div>
            
            <button type="submit" name="reset_password">Reset Password</button>
        </form>
        
        <hr style="margin: 30px 0;">
        
        <h2>Daftar Username yang Tersedia:</h2>
        <ul>
            <?php
            $sql = "SELECT username, email, full_name FROM users_instansi ORDER BY id";
            $result = $conn->query($sql);
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    echo "<li><strong>" . htmlspecialchars($row['username']) . "</strong>";
                    if (!empty($row['full_name'])) {
                        echo " - " . htmlspecialchars($row['full_name']);
                    }
                    echo "</li>";
                }
            } else {
                echo "<li>Tidak ada data</li>";
            }
            ?>
        </ul>
    </div>
</body>
</html>



