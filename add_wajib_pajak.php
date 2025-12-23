<?php
// Wajib Pajak pages should use WP session namespace to avoid colliding with Instansi
session_name('taxify_wp');
session_start();
include 'includes/db_connection.php';

 $error = '';
 $success = '';

 // Implement server-side saving so submissions appear in verifikasi_pendaftaran.php
 if ($_SERVER['REQUEST_METHOD'] == 'POST') {
     // Collect and sanitize inputs
     $nik = isset($_POST['nik']) ? trim($_POST['nik']) : '';
     $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
     $alamat = isset($_POST['alamat']) ? trim($_POST['alamat']) : '';
     $rt = isset($_POST['rt']) ? trim($_POST['rt']) : '';
     $rw = isset($_POST['rw']) ? trim($_POST['rw']) : '';
     $kelurahan = isset($_POST['kelurahan']) ? trim($_POST['kelurahan']) : '';
     $kecamatan = isset($_POST['kecamatan']) ? trim($_POST['kecamatan']) : '';
     $kota = isset($_POST['kota']) ? trim($_POST['kota']) : '';
     $nomor_telepon = isset($_POST['nomor_telepon']) ? trim($_POST['nomor_telepon']) : '';
     $email = isset($_POST['email']) ? trim($_POST['email']) : '';

     $npwpd = isset($_POST['npwpd']) ? trim($_POST['npwpd']) : '';
     $nopd = isset($_POST['nopd']) ? trim($_POST['nopd']) : '';
     $nama_objek = isset($_POST['nama_objek']) ? trim($_POST['nama_objek']) : '';
     $alamat_objek = isset($_POST['alamat_objek']) ? trim($_POST['alamat_objek']) : '';
     $jenis_pajak = isset($_POST['jenis_pajak']) ? trim($_POST['jenis_pajak']) : '';

     // Basic validation (ensure required fields are present)
     if ($nama === '' || $npwpd === '' || $nopd === '' || $nama_objek === '') {
         $error = 'Kolom Nama, NPWPD, NOPD, dan Nama Objek wajib diisi.';
     } else {
         // IMPORTANT: Foreign key constraint requires id_wajib_pajak to exist in Wajib_Pajak table
         // First, ensure we have a record in Wajib_Pajak table
         $id_wajib_pajak = null;
         
         // Try to find existing Wajib_Pajak by email or NPWPD
         if (!empty($email)) {
             $stmt_check = $conn->prepare("SELECT id_wajib_pajak FROM Wajib_Pajak WHERE email = ? LIMIT 1");
             $stmt_check->bind_param('s', $email);
             $stmt_check->execute();
             $result_check = $stmt_check->get_result();
             if ($result_check && $result_check->num_rows > 0) {
                 $row_check = $result_check->fetch_assoc();
                 $id_wajib_pajak = (int)$row_check['id_wajib_pajak'];
             }
             $stmt_check->close();
         }
         
         // If not found by email, try by NPWPD
         if ($id_wajib_pajak === null && !empty($npwpd)) {
             $stmt_check2 = $conn->prepare("SELECT id_wajib_pajak FROM Wajib_Pajak WHERE npwp = ? LIMIT 1");
             $stmt_check2->bind_param('s', $npwpd);
             $stmt_check2->execute();
             $result_check2 = $stmt_check2->get_result();
             if ($result_check2 && $result_check2->num_rows > 0) {
                 $row_check2 = $result_check2->fetch_assoc();
                 $id_wajib_pajak = (int)$row_check2['id_wajib_pajak'];
             }
             $stmt_check2->close();
         }
         
         // If still not found, create new Wajib_Pajak record
         if ($id_wajib_pajak === null) {
             // Build alamat lengkap
             $alamat_lengkap = $alamat;
             if (!empty($rt) || !empty($rw)) {
                 $alamat_lengkap .= (!empty($alamat_lengkap) ? ', ' : '') . 'RT ' . $rt . '/RW ' . $rw;
             }
             if (!empty($kelurahan)) {
                 $alamat_lengkap .= (!empty($alamat_lengkap) ? ', ' : '') . $kelurahan;
             }
             if (!empty($kecamatan)) {
                 $alamat_lengkap .= (!empty($alamat_lengkap) ? ', ' : '') . $kecamatan;
             }
             if (!empty($kota)) {
                 $alamat_lengkap .= (!empty($alamat_lengkap) ? ', ' : '') . $kota;
             }
             
             $stmt_wp = $conn->prepare("INSERT INTO Wajib_Pajak (nama, npwp, alamat, email, nomor_telepon) VALUES (?, ?, ?, ?, ?)");
             if ($stmt_wp) {
                 $npwp_value = !empty($npwpd) ? $npwpd : null;
                 $stmt_wp->bind_param('sssss', $nama, $npwp_value, $alamat_lengkap, $email, $nomor_telepon);
                 if ($stmt_wp->execute()) {
                     $id_wajib_pajak = (int)$conn->insert_id;
                 } else {
                     $error = 'Gagal membuat data wajib pajak: ' . htmlspecialchars($stmt_wp->error);
                     $stmt_wp->close();
                 }
                 $stmt_wp->close();
             } else {
                 $error = 'Gagal menyiapkan query wajib pajak: ' . htmlspecialchars($conn->error);
             }
         }
         
         // If we have valid id_wajib_pajak, proceed with Objek_Pajak insertion
         if ($id_wajib_pajak !== null && empty($error)) {
             // Check if status_verifikasi column exists, add if not
             $check_col = $conn->query("SHOW COLUMNS FROM Objek_Pajak LIKE 'status_verifikasi'");
             $has_status_col = $check_col && $check_col->num_rows > 0;
             
             if (!$has_status_col) {
                 // Add status_verifikasi column if it doesn't exist
                 $conn->query("ALTER TABLE Objek_Pajak ADD COLUMN status_verifikasi VARCHAR(50) DEFAULT 'Belum Diverifikasi'");
             }
             
             // Prepare insertion into Objek_Pajak using correct column names from schema
             // Schema uses: jenis_objek (not nama_objek), alamat_objek_pajak (not alamat_objek)
             // Set default values for required columns that might not be filled
             $tahun_pajak = (int)date('Y');
             $rt_objek = !empty($rt) ? $rt : '00';
             $rw_objek = !empty($rw) ? $rw : '00';
             $provinsi_objek = !empty($kota) ? 'DKI Jakarta' : 'DKI Jakarta';
             $kota_objek = !empty($kota) ? $kota : 'Jakarta';
             $kecamatan_objek = !empty($kecamatan) ? $kecamatan : '-';
             $kelurahan_objek = !empty($kelurahan) ? $kelurahan : '-';
             $status_verifikasi = 'Belum Diverifikasi';
             
             // Use jenis_objek for nama_objek (as per schema), and alamat_objek_pajak for alamat_objek
             $stmt = $conn->prepare("INSERT INTO Objek_Pajak (id_wajib_pajak, jenis_objek, lokasi, npwpd, nopd, tahun_pajak, alamat_objek_pajak, rt_objek, rw_objek, provinsi_objek, kota_objek, kecamatan_objek, kelurahan_objek, status_verifikasi) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
             
             if ($stmt) {
                 $stmt->bind_param('isssisssssssss', 
                     $id_wajib_pajak, 
                     $nama_objek,  // stored in jenis_objek column
                     $alamat_objek, // stored in lokasi column
                     $npwpd, 
                     $nopd, 
                     $tahun_pajak, 
                     $alamat_objek, // stored in alamat_objek_pajak column
                     $rt_objek, 
                     $rw_objek, 
                     $provinsi_objek, 
                     $kota_objek, 
                     $kecamatan_objek, 
                     $kelurahan_objek, 
                     $status_verifikasi
                 );
                 
                 if ($stmt->execute()) {
                     $success = 'Pendaftaran objek pajak berhasil dikirim dan menunggu verifikasi.';
                     // Clear form data after successful submission
                     $_POST = array();
                 } else {
                     $error = 'Gagal menyimpan data: ' . htmlspecialchars($stmt->error);
                 }
                 $stmt->close();
             } else {
                 $error = 'Gagal menyiapkan query: ' . htmlspecialchars($conn->error);
             }
         }
     }
 }
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registrasi Objek Pajak - Taxify</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* =========================================
           ROOT VARIABLES & RESET
           ========================================= */
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --primary-light: #eff6ff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border: #e2e8f0;
            --bg-body: #f8fafc;
            --white: #ffffff;
            --success: #10b981;
            --danger: #ef4444;
            --radius: 12px;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.025);
        }

        * { box-sizing: border-box; outline: none; }
        
        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--bg-body);
            color: var(--text-main);
            margin: 0;
            padding-top: 80px; /* Space for navbar */
            padding-bottom: 60px;
            line-height: 1.6;
        }

        /* =========================================
           NAVBAR (Consisten with Dashboard)
           ========================================= */
        .navbar {
            position: fixed; top: 0; left: 0; right: 0;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--border);
            padding: 12px 5%;
            display: flex; justify-content: space-between; align-items: center;
            z-index: 1000;
        }
        .navbar-brand { font-weight: 700; font-size: 1.25rem; color: var(--primary); text-decoration: none; display: flex; align-items: center; gap: 8px;}
        .navbar-nav { display: flex; gap: 20px; }
        .navbar-nav a { text-decoration: none; color: var(--text-muted); font-weight: 500; font-size: 0.9rem; transition: color 0.2s; }
        .navbar-nav a:hover, .navbar-nav a.active { color: var(--primary); }

        /* =========================================
           LAYOUT UTAMA
           ========================================= */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: grid;
            grid-template-columns: 1fr 320px; /* Main Content | Sidebar */
            gap: 40px;
            align-items: start;
        }

        .main-content {
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        /* HEADER PAGE */
        .page-header { margin-bottom: 10px; }
        .page-header h1 { font-size: 1.8rem; font-weight: 700; margin: 0; color: var(--text-main); }
        .page-header p { color: var(--text-muted); margin-top: 4px; font-size: 0.95rem; }

        /* =========================================
           CARDS DESIGN
           ========================================= */
        .card {
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            overflow: hidden;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .card-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; gap: 12px;
            background: linear-gradient(to right, #ffffff, #fcfdff);
        }
        
        .card-icon {
            width: 36px; height: 36px;
            border-radius: 8px;
            background: var(--primary-light);
            color: var(--primary);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.1rem;
        }

        .card-title { font-size: 1.05rem; font-weight: 600; margin: 0; color: var(--text-main); }
        .card-body { padding: 24px; }

        /* =========================================
           FORMS & INPUTS
           ========================================= */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .form-group { display: flex; flex-direction: column; gap: 6px; }
        .form-group.full-width { grid-column: span 2; }

        label { font-size: 0.85rem; font-weight: 500; color: #334155; }
        label span.required { color: var(--danger); }

        input, select, textarea {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.9rem;
            color: var(--text-main);
            background: #fff;
            transition: all 0.2s;
        }

        input:focus, select:focus, textarea:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        textarea { resize: vertical; min-height: 80px; }

        /* =========================================
           DYNAMIC TAX CALCULATION UI
           ========================================= */
        .tax-calc-box {
            background: #f0f9ff;
            border: 1px dashed #bae6fd;
            border-radius: 8px;
            padding: 20px;
            margin-top: 15px;
            animation: fadeIn 0.3s ease;
        }

        .tax-calc-result {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #bae6fd;
            display: flex; justify-content: space-between; align-items: center;
        }
        .tax-label { font-size: 0.9rem; color: #0369a1; font-weight: 500; }
        .tax-amount { font-size: 1.2rem; color: var(--primary); font-weight: 700; }

        /* =========================================
           FILE UPLOAD (MODERN)
           ========================================= */
        .file-upload-wrapper { position: relative; width: 100%; }
        
        .file-dropzone {
            border: 2px dashed var(--border);
            border-radius: var(--radius);
            padding: 30px 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            background: #fcfcfc;
        }
        
        .file-dropzone:hover {
            border-color: var(--primary);
            background: var(--primary-light);
        }
        
        .file-dropzone.has-file {
            border-color: var(--success);
            background: #f0fdf4;
        }

        .icon-upload { font-size: 2rem; color: var(--text-muted); margin-bottom: 10px; display: block; }
        .file-text-main { font-weight: 500; color: var(--text-main); display: block; }
        .file-text-sub { font-size: 0.8rem; color: var(--text-muted); display: block; margin-top: 4px; }
        
        /* Checkbox Styling */
        .checkbox-wrapper {
            display: flex; align-items: flex-start; gap: 10px;
            margin-top: 10px;
            padding: 15px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid var(--border);
        }
        .checkbox-wrapper input { width: auto; margin-top: 4px; }
        .checkbox-wrapper span { font-size: 0.85rem; color: var(--text-muted); line-height: 1.5; }

        /* =========================================
           SIDEBAR INFO
           ========================================= */
        .sidebar { position: sticky; top: 100px; }
        .info-card {
            background: var(--primary);
            color: white;
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow-lg);
            margin-bottom: 20px;
        }
        .info-card h4 { margin: 0 0 12px; font-size: 1.1rem; }
        .info-card p { font-size: 0.9rem; opacity: 0.9; margin-bottom: 12px; line-height: 1.5; }
        .info-list { list-style: none; padding: 0; margin: 0; font-size: 0.9rem; }
        .info-list li { margin-bottom: 8px; display: flex; align-items: center; gap: 8px; }
        .info-list li::before { content: "✓"; font-weight: bold; opacity: 0.8; }

        .helper-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 20px;
        }
        .helper-card h5 { margin: 0 0 10px; font-size: 1rem; color: var(--text-main); }
        .helper-text { font-size: 0.85rem; color: var(--text-muted); line-height: 1.6; }

        /* =========================================
           BUTTONS & ALERTS
           ========================================= */
        .btn-submit {
            background: var(--primary);
            color: white;
            border: none;
            width: 100%;
            padding: 14px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s;
            box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.4);
        }
        .btn-submit:hover { background: var(--primary-dark); transform: translateY(-2px); }

        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem; }
        .alert-error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .alert-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }

        /* Responsive */
        @media (max-width: 900px) {
            .container { grid-template-columns: 1fr; }
            .sidebar { display: none; } /* Hide sidebar on mobile for simplicity */
        }
        @media (max-width: 600px) {
            .form-grid { grid-template-columns: 1fr; }
            .form-group.full-width { grid-column: span 1; }
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-5px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>

    <nav class="navbar">
        <a href="#" class="navbar-brand">
            <span style="font-size: 1.5rem;">🏛️</span> Taxify
        </a>
        <div class="navbar-nav">
            <a href="dashboard_wajib_pajak.php">Dashboard</a>
            <a href="#" class="active">Tambah Objek</a>
            <a href="logout.php">Keluar</a>
        </div>
    </nav>

    <div class="container">
        
        <div class="main-content">
            
            <div class="page-header">
                <h1>Registrasi Objek Pajak</h1>
                <p>Silakan lengkapi formulir di bawah ini dengan data yang valid.</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error">❌ <?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success">✅ <?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <form action="add_wajib_pajak.php" method="POST" enctype="multipart/form-data">
                
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">👤</div>
                        <h3 class="card-title">Identitas Pemohon</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-grid">
                            <div class="form-group full-width">
                                <label>NIK (Nomor Induk Kependudukan) <span class="required">*</span></label>
                                <input type="text" name="nik" placeholder="16 digit NIK" required>
                            </div>
                            <div class="form-group full-width">
                                <label>Nama Lengkap Wajib Pajak <span class="required">*</span></label>
                                <input type="text" name="nama" required value="<?php echo isset($_POST['nama']) ? htmlspecialchars($_POST['nama']) : ''; ?>">
                            </div>
                            <div class="form-group full-width">
                                <label>Alamat Lengkap</label>
                                <textarea name="alamat" placeholder="Nama Jalan, No. Rumah..."></textarea>
                            </div>
                            <div class="form-group">
                                <label>RT / RW</label>
                                <div style="display:flex; gap:10px;">
                                    <input type="text" name="rt" placeholder="RT">
                                    <input type="text" name="rw" placeholder="RW">
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Kelurahan / Desa</label>
                                <input type="text" name="kelurahan">
                            </div>
                            <div class="form-group">
                                <label>Kecamatan</label>
                                <input type="text" name="kecamatan">
                            </div>
                            <div class="form-group">
                                <label>Kota / Kabupaten</label>
                                <input type="text" name="kota">
                            </div>
                            <div class="form-group">
                                <label>Nomor Telepon / WA</label>
                                <input type="text" name="nomor_telepon">
                            </div>
                            <div class="form-group">
                                <label>Email Aktif</label>
                                <input type="email" name="email">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">🏠</div>
                        <h3 class="card-title">Data Objek Pajak</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>NPWPD <span class="required">*</span></label>
                                <input type="text" name="npwpd" required>
                            </div>
                            <div class="form-group">
                                <label>NOPD <span class="required">*</span></label>
                                <input type="text" name="nopd" required>
                            </div>
                            <div class="form-group full-width">
                                <label>Nama Objek Pajak (Merk Dagang) <span class="required">*</span></label>
                                <input type="text" name="nama_objek" required placeholder="Contoh: Hotel Merdeka / Restoran Padang Murah">
                            </div>
                            <div class="form-group full-width">
                                <label>Alamat Lokasi Objek</label>
                                <textarea name="alamat_objek"></textarea>
                            </div>
                            <div class="form-group full-width">
                                <label>Jenis Pajak & Perhitungan <span class="required">*</span></label>
                                <select id="jenis_pajak" name="jenis_pajak" required>
                                    <option value="">-- Pilih Jenis Pajak --</option>
                                    <option value="04_air_tanah">Pajak Air Tanah</option>
                                    <option value="05_hotel">Pajak Hotel (10%)</option>
                                    <option value="06_restoran">Pajak Restoran (5%)</option>
                                    <option value="07_hiburan">Pajak Hiburan (15%)</option>
                                    <option value="08_reklame">Pajak Reklame (10%)</option>
                                    <option value="10_parkir">Pajak Parkir (10%)</option>
                                    <option value="14_pbb">PBB (0.5%)</option>
                                </select>

                                <div id="tax-params" class="tax-calc-box" style="display:none;">
                                    
                                    <div id="param-air" style="display:none;" class="form-group">
                                        <label>Volume Air (m³)</label>
                                        <input type="number" step="0.01" name="volume_air" placeholder="0.00">
                                    </div>
                                    <div id="param-hotel" style="display:none;" class="form-group">
                                        <label>Biaya Sewa Kamar (Total)</label>
                                        <input type="number" name="biaya_kamar" placeholder="Rp">
                                    </div>
                                    <div id="param-restoran" style="display:none;" class="form-group">
                                        <label>Total Omzet / Tagihan</label>
                                        <input type="number" name="total_tagihan_restoran" placeholder="Rp">
                                    </div>
                                    <div id="param-hiburan" style="display:none;" class="form-group">
                                        <label>Pendapatan Tiket</label>
                                        <input type="number" name="pendapatan_tiket" placeholder="Rp">
                                    </div>
                                    <div id="param-reklame" style="display:none;" class="form-group">
                                        <label>Nilai Kontrak Reklame</label>
                                        <input type="number" name="biaya_reklame" placeholder="Rp">
                                    </div>
                                    <div id="param-parkir" style="display:none;" class="form-group">
                                        <label>Pendapatan Parkir</label>
                                        <input type="number" name="pendapatan_parkir" placeholder="Rp">
                                    </div>
                                    <div id="param-pbb" style="display:none;" class="form-grid">
                                        <div class="form-group">
                                            <label>NJOP Tanah</label>
                                            <input type="number" name="njop_tanah" placeholder="Rp">
                                        </div>
                                        <div class="form-group">
                                            <label>NJOP Bangunan</label>
                                            <input type="number" name="njop_bangunan" placeholder="Rp">
                                        </div>
                                    </div>

                                    <div class="tax-calc-result" id="tax-preview">
                                        <span class="tax-label">Estimasi Pajak Terutang:</span>
                                        <span class="tax-amount" id="tax-value">Rp 0</span>
                                    </div>
                                </div>
                                </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">📎</div>
                        <h3 class="card-title">Dokumen Pendukung</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label>Metode Penyampaian</label>
                            <select name="metode_penyampaian">
                                <option value="web_bapenda">Upload via Website (Disarankan)</option>
                                <option value="email">Kirim via Email</option>
                            </select>
                        </div>

                        <div class="form-group" style="margin-top:15px;">
                            <label>Upload File (PDF, Max 1MB)</label>
                            <div class="file-upload-wrapper">
                                <input type="file" id="file_pendukung" name="file_pendukung" accept="application/pdf" style="display:none;">
                                <div class="file-dropzone" id="dropzone">
                                    <span class="icon-upload">📄</span>
                                    <span class="file-text-main" id="file-label-main">Klik untuk memilih file PDF</span>
                                    <span class="file-text-sub" id="file-label-sub">atau tarik file ke sini</span>
                                </div>
                            </div>
                        </div>

                        <div class="checkbox-wrapper">
                            <input type="checkbox" id="setuju" name="setuju" value="1" required>
                            <label for="setuju" style="margin:0; cursor:pointer;">
                                Saya menyatakan bahwa seluruh data yang diisi adalah benar, lengkap, dan dapat dipertanggungjawabkan secara hukum.
                            </label>
                        </div>

                        <div style="margin-top: 24px;">
                            <button type="submit" class="btn-submit">Simpan & Daftarkan Objek Pajak</button>
                            <div style="text-align:center; margin-top:10px;">
                                <a href="dashboard_wajib_pajak.php" style="color:var(--text-muted); text-decoration:none; font-size:0.9rem;">Batal & Kembali</a>
                            </div>
                        </div>
                    </div>
                </div>

            </form>
        </div>

        <aside class="sidebar">
            <div class="info-card">
                <h4>Mengapa Mendaftar?</h4>
                <p>Dengan mendaftarkan objek pajak secara online, Anda:</p>
                <ul class="info-list">
                    <li>Menghemat waktu antrean</li>
                    <li>Pemantauan status real-time</li>
                    <li>Rekam jejak digital yang aman</li>
                </ul>
            </div>

            <div class="helper-card">
                <h5>📞 Butuh Bantuan?</h5>
                <p class="helper-text">Jika Anda mengalami kesulitan dalam pengisian formulir, silakan hubungi Call Center kami.</p>
                <p class="helper-text" style="font-weight:600; color:var(--primary); margin-top:8px;">021-555-TAX (829)</p>
            </div>
        </aside>

    </div>

    <script>
        // 1. FILE UPLOAD UX
        const fileInput = document.getElementById('file_pendukung');
        const dropzone = document.getElementById('dropzone');
        const labelMain = document.getElementById('file-label-main');
        const labelSub = document.getElementById('file-label-sub');

        dropzone.addEventListener('click', () => fileInput.click());

        fileInput.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                const file = this.files[0];
                if(file.type !== 'application/pdf') {
                    alert('Hanya file PDF yang diperbolehkan!');
                    this.value = '';
                    return;
                }
                if(file.size > 1048576) { // 1MB
                    alert('Ukuran file terlalu besar (Maks 1MB)');
                    this.value = '';
                    return;
                }
                labelMain.textContent = file.name;
                labelSub.textContent = (file.size / 1024).toFixed(1) + ' KB';
                dropzone.classList.add('has-file');
                dropzone.querySelector('.icon-upload').textContent = '✅';
            }
        });

        // 2. TAX CALCULATION LOGIC
        const jenisSelect = document.getElementById('jenis_pajak');
        const taxParamsBox = document.getElementById('tax-params');
        const taxValueDisplay = document.getElementById('tax-value');
        
        // Map inputs to their container IDs
        const paramContainers = {
            '04_air_tanah': 'param-air',
            '05_hotel': 'param-hotel',
            '06_restoran': 'param-restoran',
            '07_hiburan': 'param-hiburan',
            '08_reklame': 'param-reklame',
            '10_parkir': 'param-parkir',
            '14_pbb': 'param-pbb'
        };

        function formatRupiah(num) {
            return 'Rp ' + num.toFixed(0).replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
        }

        function calculateTax() {
            const type = jenisSelect.value;
            let total = 0;

            if (type === '04_air_tanah') {
                const vol = parseFloat(document.querySelector('[name="volume_air"]').value) || 0;
                total = vol * 500;
            } else if (type === '05_hotel') {
                const val = parseFloat(document.querySelector('[name="biaya_kamar"]').value) || 0;
                total = val * 0.10;
            } else if (type === '06_restoran') {
                const val = parseFloat(document.querySelector('[name="total_tagihan_restoran"]').value) || 0;
                total = val * 0.05;
            } else if (type === '07_hiburan') {
                const val = parseFloat(document.querySelector('[name="pendapatan_tiket"]').value) || 0;
                total = val * 0.15;
            } else if (type === '08_reklame') {
                const val = parseFloat(document.querySelector('[name="biaya_reklame"]').value) || 0;
                total = val * 0.10;
            } else if (type === '10_parkir') {
                const val = parseFloat(document.querySelector('[name="pendapatan_parkir"]').value) || 0;
                total = val * 0.10;
            } else if (type === '14_pbb') {
                const t = parseFloat(document.querySelector('[name="njop_tanah"]').value) || 0;
                const b = parseFloat(document.querySelector('[name="njop_bangunan"]').value) || 0;
                total = (t + b) * 0.005;
            }

            taxValueDisplay.textContent = formatRupiah(total);
        }

        jenisSelect.addEventListener('change', function() {
            // Hide all params first
            Object.values(paramContainers).forEach(id => {
                document.getElementById(id).style.display = 'none';
            });
            
            // Show selected param
            const selectedId = paramContainers[this.value];
            if (selectedId) {
                taxParamsBox.style.display = 'block';
                document.getElementById(selectedId).style.display = 'block';
                if(selectedId === 'param-pbb') {
                     document.getElementById(selectedId).style.display = 'grid'; // PBB needs grid
                }
            } else {
                taxParamsBox.style.display = 'none';
            }
            calculateTax();
        });

        // Listen to all calculation inputs
        document.querySelectorAll('#tax-params input').forEach(input => {
            input.addEventListener('input', calculateTax);
        });

    </script>
</body>
</html>