<?php
/**
 * File helper untuk testing login instansi
 * Hapus file ini setelah selesai debugging
 */

include 'includes/db_connection.php';

echo "<h2>Data Users Instansi di Database</h2>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>ID</th><th>Username</th><th>Role</th><th>Email</th><th>Full Name</th><th>Password Hash</th></tr>";

$sql = "SELECT * FROM users_instansi";
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['id']) . "</td>";
        echo "<td>" . htmlspecialchars($row['username']) . "</td>";
        echo "<td>" . htmlspecialchars($row['role']) . "</td>";
        echo "<td>" . htmlspecialchars($row['email'] ?? '-') . "</td>";
        echo "<td>" . htmlspecialchars($row['full_name'] ?? '-') . "</td>";
        echo "<td>" . htmlspecialchars(substr($row['password'], 0, 30)) . "...</td>";
        echo "</tr>";
    }
} else {
    echo "<tr><td colspan='6'>Tidak ada data users_instansi</td></tr>";
}

echo "</table>";

echo "<hr>";
echo "<h2>Test Password Hash Generator</h2>";
echo "<p>Masukkan password untuk generate hash baru:</p>";
echo "<form method='POST'>";
echo "<input type='text' name='test_password' placeholder='Masukkan password'>";
echo "<button type='submit'>Generate Hash</button>";
echo "</form>";

if (isset($_POST['test_password']) && !empty($_POST['test_password'])) {
    $test_pass = $_POST['test_password'];
    $hash = password_hash($test_pass, PASSWORD_DEFAULT);
    echo "<p><strong>Password:</strong> " . htmlspecialchars($test_pass) . "</p>";
    echo "<p><strong>Hash:</strong> " . htmlspecialchars($hash) . "</p>";
    echo "<p><strong>SQL untuk update:</strong></p>";
    echo "<pre>UPDATE users_instansi SET password = '" . htmlspecialchars($hash) . "' WHERE username = 'username_anda';</pre>";
}

echo "<hr>";
echo "<h2>Test Login</h2>";
echo "<p>Test apakah password cocok dengan hash:</p>";
echo "<form method='POST'>";
echo "<p>Username: <input type='text' name='test_username'></p>";
echo "<p>Password: <input type='password' name='test_password2'></p>";
echo "<button type='submit' name='test_login'>Test Login</button>";
echo "</form>";

if (isset($_POST['test_login'])) {
    $test_username = $_POST['test_username'] ?? '';
    $test_password2 = $_POST['test_password2'] ?? '';
    
    if (!empty($test_username) && !empty($test_password2)) {
        $sql = "SELECT * FROM users_instansi WHERE username = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('s', $test_username);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result && $result->num_rows > 0) {
                $user = $result->fetch_assoc();
                echo "<p><strong>User ditemukan:</strong></p>";
                echo "<pre>" . print_r($user, true) . "</pre>";
                
                if (password_verify($test_password2, $user['password'])) {
                    echo "<p style='color: green;'><strong>✓ Password COCOK!</strong></p>";
                } else {
                    echo "<p style='color: red;'><strong>✗ Password TIDAK COCOK!</strong></p>";
                    echo "<p>Hash di database: " . htmlspecialchars($user['password']) . "</p>";
                }
            } else {
                echo "<p style='color: red;'>Username tidak ditemukan!</p>";
            }
            $stmt->close();
        }
    }
}
?>



