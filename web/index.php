<?php
/**
 * DICOM Medical Image Processing - Web Interface
 * Main entry point for the web application
 */

session_start();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'dicom_medical_images');

// Create database connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Create database if it doesn't exist
$sql = "CREATE DATABASE IF NOT EXISTS " . DB_NAME;
if ($conn->query($sql) === TRUE) {
    $conn->select_db(DB_NAME);
    
    // Create tables
    $create_table = "CREATE TABLE IF NOT EXISTS dicom_images (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id VARCHAR(64) NOT NULL,
        patient_name VARCHAR(100),
        study_date VARCHAR(8) NOT NULL,
        modality VARCHAR(16) NOT NULL,
        series_description TEXT,
        series_number INT,
        image_width INT,
        image_height INT,
        slice_thickness FLOAT,
        pixel_spacing_x FLOAT,
        pixel_spacing_y FLOAT,
        window_center FLOAT,
        window_width FLOAT,
        file_path TEXT NOT NULL,
        orthanc_id VARCHAR(64),
        import_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_image (patient_id, study_date, series_number),
        INDEX idx_patient_id (patient_id),
        INDEX idx_study_date (study_date),
        INDEX idx_modality (modality)
    )";
    $conn->query($create_table);

    // Ensure optional columns exist for older installs
    $conn->query("ALTER TABLE dicom_images ADD COLUMN IF NOT EXISTS patient_name VARCHAR(100) AFTER patient_id");
    $conn->query("ALTER TABLE dicom_images ADD COLUMN IF NOT EXISTS orthanc_id  VARCHAR(64)  AFTER file_path");
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DICOM Medical Image Processing</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        
        header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        header h1 {
            font-size: 2.5em;
            margin-bottom: 10px;
        }
        
        header p {
            font-size: 1.1em;
            opacity: 0.9;
        }
        
        .main-content {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 0;
            min-height: 600px;
        }
        
        .sidebar {
            background: #f8f9fa;
            padding: 30px 20px;
            border-right: 1px solid #dee2e6;
        }
        
        .sidebar h2 {
            color: #667eea;
            margin-bottom: 20px;
            font-size: 1.3em;
        }
        
        .menu-item {
            display: block;
            padding: 15px 20px;
            margin-bottom: 10px;
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            text-decoration: none;
            color: #495057;
            transition: all 0.3s;
            cursor: pointer;
        }
        
        .menu-item:hover, .menu-item.active {
            background: #667eea;
            color: white;
            border-color: #667eea;
            transform: translateX(5px);
        }
        
        .content-area {
            padding: 40px;
        }
        
        .section {
            display: none;
        }
        
        .section.active {
            display: block;
        }
        
        .card {
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .card h3 {
            color: #667eea;
            margin-bottom: 15px;
            font-size: 1.5em;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 30px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1em;
            transition: all 0.3s;
            text-decoration: none;
        }
        
        .btn:hover {
            background: #5568d3;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn-success {
            background: #28a745;
        }
        
        .btn-success:hover {
            background: #218838;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #495057;
            font-weight: 500;
        }
        
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1em;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 10px;
            text-align: center;
        }
        
        .stat-card h4 {
            font-size: 2.5em;
            margin-bottom: 10px;
        }
        
        .stat-card p {
            opacity: 0.9;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        table th, table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }
        
        table th {
            background: #f8f9fa;
            color: #667eea;
            font-weight: 600;
        }
        
        table tr:hover {
            background: #f8f9fa;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        .status-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: 600;
        }
        
        .status-online {
            background: #d4edda;
            color: #155724;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>🏥 DICOM Medical Image Processing</h1>
            <p>Application de Traitement d'Images Médicales</p>
        </header>
        
        <div class="main-content">
            <div class="sidebar">
                <h2>Navigation</h2>
                <a href="#" class="menu-item active" onclick="showSection('dashboard')">📊 Dashboard</a>
                <a href="#" class="menu-item" onclick="showSection('import')">📁 Import DICOM</a>
                <a href="#" class="menu-item" onclick="showSection('browse')">🔍 Browse Images</a>
                <a href="#" class="menu-item" onclick="showSection('database')">💾 Database</a>
                <a href="#" class="menu-item" onclick="showSection('about')">ℹ️ About</a>
            </div>
            
            <div class="content-area">
                <!-- Dashboard Section -->
                <div id="dashboard" class="section active">
                    <div class="card">
                        <h3>Welcome to DICOM Medical Image Processing</h3>
                        <div class="alert alert-success">
                            <strong>✓ System Status:</strong> <span class="status-badge status-online">Online</span>
                        </div>
                        <div class="alert alert-info">
                            <strong>Database:</strong> Connected to MySQL (<?php echo DB_NAME; ?>)
                        </div>
                    </div>
                    
                    <div class="card">
                        <h3>Statistics</h3>
                        <div class="stats-grid">
                            <?php
                            $result = $conn->query("SELECT COUNT(*) as total FROM dicom_images");
                            $total = $result->fetch_assoc()['total'];
                            
                            $result = $conn->query("SELECT COUNT(DISTINCT patient_id) as patients FROM dicom_images");
                            $patients = $result->fetch_assoc()['patients'];
                            
                            $result = $conn->query("SELECT COUNT(DISTINCT modality) as modalities FROM dicom_images");
                            $modalities = $result->fetch_assoc()['modalities'];
                            ?>
                            <div class="stat-card">
                                <h4><?php echo $total; ?></h4>
                                <p>Total Images</p>
                            </div>
                            <div class="stat-card">
                                <h4><?php echo $patients; ?></h4>
                                <p>Patients</p>
                            </div>
                            <div class="stat-card">
                                <h4><?php echo $modalities; ?></h4>
                                <p>Modalities</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card">
                        <h3>Quick Actions</h3>
                        <button class="btn" onclick="showSection('import')">Import DICOM Files</button>
                        <button class="btn btn-success" onclick="showSection('browse')">Browse Images</button>
                    </div>
                </div>
                
                <!-- Import Section -->
                <div id="import" class="section">
                    <div class="card">
                        <h3>📁 Import DICOM Files</h3>

                        <!-- ── OPTION 1: Sync from Orthanc ── -->
                        <div style="background:#f0f4ff;border:2px solid #667eea;border-radius:10px;padding:20px;margin-bottom:25px;">
                            <h4 style="color:#667eea;margin-bottom:8px;">🔄 Sync from Orthanc (Recommended)</h4>
                            <p style="color:#555;font-size:0.9em;margin-bottom:15px;">
                                Files already loaded in Orthanc (<strong>localhost:8042</strong>) will be pulled into MySQL and the viewer will open automatically.
                            </p>
                            <div id="orthancStatus" style="margin-bottom:12px;font-size:0.9em;color:#888;">Checking Orthanc…</div>
                            <div id="syncLog" style="display:none;max-height:120px;overflow-y:auto;background:white;border-radius:6px;padding:10px;font-size:0.82em;margin-bottom:12px;border:1px solid #dee2e6;"></div>
                            <button class="btn" id="syncBtn" onclick="syncFromOrthanc()">🔄 Sync All from Orthanc → Open Viewer</button>
                        </div>

                        <div style="text-align:center;color:#aaa;margin-bottom:20px;font-size:0.9em;">── or upload new files ──</div>

                        <!-- ── OPTION 2: Upload new files ── -->
                        <div id="dropZone" style="
                            border: 3px dashed #667eea;
                            border-radius: 12px;
                            padding: 40px 30px;
                            text-align: center;
                            background: #f8f9ff;
                            cursor: pointer;
                            transition: all 0.3s;
                            margin-bottom: 20px;">
                            <div style="font-size:3em;margin-bottom:12px;">🗂️</div>
                            <p style="color:#667eea;font-size:1.1em;font-weight:600;">Drag &amp; drop DICOM files here</p>
                            <p style="color:#999;margin-top:6px;font-size:0.9em;">or click to browse — files will be sent to Orthanc then synced</p>
                            <input type="file" id="dicomFileInput" multiple accept=".dcm,.dicom" style="display:none">
                        </div>

                        <div id="fileList" style="display:none;margin-bottom:15px;">
                            <strong style="color:#495057;">Selected files:</strong>
                            <ul id="fileNames" style="margin-top:8px;padding-left:20px;color:#667eea;"></ul>
                        </div>

                        <div id="uploadProgress" style="display:none;margin-bottom:20px;">
                            <div style="display:flex;justify-content:space-between;margin-bottom:6px;">
                                <span id="progressLabel" style="color:#495057;font-weight:500;">Uploading…</span>
                                <span id="progressPct" style="color:#667eea;font-weight:700;">0%</span>
                            </div>
                            <div style="background:#e9ecef;border-radius:8px;height:10px;overflow:hidden;">
                                <div id="progressBar" style="background:linear-gradient(90deg,#667eea,#764ba2);height:100%;width:0%;transition:width 0.3s;border-radius:8px;"></div>
                            </div>
                            <div id="uploadLog" style="margin-top:10px;max-height:140px;overflow-y:auto;background:#f8f9fa;border-radius:8px;padding:10px;font-size:0.82em;color:#495057;"></div>
                        </div>

                        <div id="uploadResult" style="display:none;"></div>

                        <button id="uploadBtn" class="btn" onclick="startUpload()" disabled style="opacity:0.5;">
                            ⬆️ Upload &amp; Open Viewer
                        </button>
                    </div>
                </div>
                
                <!-- Browse Section -->
                <div id="browse" class="section">
                    <div class="card">
                        <h3>Browse DICOM Images</h3>
                        
                        <form method="GET" style="margin-bottom: 20px;">
                            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr auto; gap: 10px;">
                                <input type="text" name="patient_name" placeholder="Patient Name" value="<?php echo $_GET['patient_name'] ?? ''; ?>">
                                <input type="text" name="modality" placeholder="Modality" value="<?php echo $_GET['modality'] ?? ''; ?>">
                                <input type="date" name="study_date" value="<?php echo $_GET['study_date'] ?? ''; ?>">
                                <button type="submit" class="btn">Search</button>
                            </div>
                        </form>
                        
                        <?php
                        $where = [];
                        $params = [];
                        
                        if (!empty($_GET['patient_name'])) {
                            $where[] = "patient_name LIKE ?";
                            $params[] = '%' . $_GET['patient_name'] . '%';
                        }
                        if (!empty($_GET['modality'])) {
                            $where[] = "modality = ?";
                            $params[] = $_GET['modality'];
                        }
                        if (!empty($_GET['study_date'])) {
                            $where[] = "study_date = ?";
                            $params[] = str_replace('-', '', $_GET['study_date']);
                        }
                        
                        $sql = "SELECT * FROM dicom_images";
                        if (!empty($where)) {
                            $sql .= " WHERE " . implode(' AND ', $where);
                        }
                        $sql .= " ORDER BY study_date DESC LIMIT 50";
                        
                        $stmt = $conn->prepare($sql);
                        if (!empty($params)) {
                            $stmt->bind_param(str_repeat('s', count($params)), ...$params);
                        }
                        $stmt->execute();
                        $result = $stmt->get_result();
                        ?>
                        
                        <table>
                            <thead>
                                <tr>
                                    <th>Preview</th>
                                    <th>Patient Name</th>
                                    <th>Study Date</th>
                                    <th>Modality</th>
                                    <th>Series</th>
                                    <th>Dimensions</th>
                                    <th>Source</th>
                                    <th>Imported</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = $result->fetch_assoc()):
                                    $hasOrthanc = !empty($row['orthanc_id']);
                                    // Build viewer URL: Orthanc files go to orthanc_viewer, others to viewer
                                    if ($hasOrthanc) {
                                        // Get parent study from Orthanc
                                        $instData = @json_decode(file_get_contents('http://localhost:8042/instances/' . $row['orthanc_id']), true);
                                        $studyId  = $instData['ParentStudy'] ?? null;
                                        $viewUrl  = $studyId ? "orthanc_viewer.php?study=$studyId" : "viewer.php?id={$row['id']}";
                                        $thumbUrl = "orthanc_proxy.php?path=/instances/{$row['orthanc_id']}/preview";
                                        $source   = '<span style="background:#d4edda;color:#155724;padding:3px 8px;border-radius:10px;font-size:0.78em;font-weight:600;">🔗 Orthanc</span>';
                                    } else {
                                        $viewUrl  = "viewer.php?id={$row['id']}";
                                        $thumbUrl = null;
                                        $source   = '<span style="background:#e2e3e5;color:#383d41;padding:3px 8px;border-radius:10px;font-size:0.78em;font-weight:600;">💾 Local</span>';
                                    }
                                ?>
                                <tr>
                                    <td style="width:70px;">
                                        <?php if ($thumbUrl): ?>
                                            <img src="<?php echo $thumbUrl; ?>"
                                                 style="width:60px;height:60px;object-fit:cover;border-radius:6px;border:2px solid #dee2e6;cursor:pointer;"
                                                 onclick="window.location.href='<?php echo $viewUrl; ?>'"
                                                 onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                                            <div style="display:none;width:60px;height:60px;background:#f0f0f0;border-radius:6px;align-items:center;justify-content:center;font-size:1.5em;">🩻</div>
                                        <?php else: ?>
                                            <div style="width:60px;height:60px;background:#f0f0f0;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:1.5em;">🩻</div>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?php echo htmlspecialchars($row['patient_name'] ?? 'Unknown Patient'); ?></strong></td>
                                    <td><?php echo $row['study_date']; ?></td>
                                    <td><span style="background:#667eea;color:white;padding:3px 10px;border-radius:10px;font-size:0.85em;font-weight:600;"><?php echo $row['modality']; ?></span></td>
                                    <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?php echo htmlspecialchars($row['series_description']); ?>"><?php echo htmlspecialchars($row['series_description']); ?></td>
                                    <td><?php echo $row['image_width'] . '×' . $row['image_height']; ?></td>
                                    <td><?php echo $source; ?></td>
                                    <td style="font-size:0.85em;color:#888;"><?php echo date('Y-m-d H:i', strtotime($row['import_timestamp'])); ?></td>
                                    <td>
                                        <a href="<?php echo $viewUrl; ?>"
                                           style="background:#667eea;color:white;padding:6px 16px;border-radius:5px;text-decoration:none;font-size:0.85em;font-weight:600;white-space:nowrap;">
                                            👁️ View
                                        </a>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Database Section -->
                <div id="database" class="section">
                    <div class="card">
                        <h3>Database Information</h3>
                        <p><strong>Host:</strong> <?php echo DB_HOST; ?></p>
                        <p><strong>Database:</strong> <?php echo DB_NAME; ?></p>
                        <p><strong>Status:</strong> <span class="status-badge status-online">Connected</span></p>
                        
                        <h4 style="margin-top: 30px; color: #667eea;">Tables</h4>
                        <table>
                            <thead>
                                <tr>
                                    <th>Table Name</th>
                                    <th>Rows</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $result = $conn->query("SHOW TABLES");
                                while ($row = $result->fetch_array()) {
                                    $table = $row[0];
                                    $count = $conn->query("SELECT COUNT(*) as cnt FROM `$table`")->fetch_assoc()['cnt'];
                                    echo "<tr><td>$table</td><td>$count</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- About Section -->
                <div id="about" class="section">
                    <div class="card">
                        <h3>About This Application</h3>
                        <p>Application complète de traitement d'images médicales DICOM avec les fonctionnalités suivantes:</p>
                        
                        <h4 style="margin-top: 20px; color: #667eea;">Fonctionnalités</h4>
                        <ul style="line-height: 2;">
                            <li>📁 Import et gestion de fichiers DICOM</li>
                            <li>💾 Stockage des métadonnées dans MySQL</li>
                            <li>🔍 Recherche et filtrage avancés</li>
                            <li>📊 Visualisation 2D avec zoom</li>
                            <li>🎨 Modification des niveaux de gris</li>
                            <li>🔧 Filtrage spatial (moyenneur, gaussien, médian)</li>
                            <li>📐 Détection de contours (Canny, Laplacien)</li>
                            <li>🧬 Morphologie mathématique</li>
                            <li>✂️ Segmentation d'images</li>
                            <li>🎲 Reconstruction 3D</li>
                            <li>📦 Compression d'images</li>
                        </ul>
                        
                        <h4 style="margin-top: 20px; color: #667eea;">Technologies</h4>
                        <ul style="line-height: 2;">
                            <li>PHP 7.4+</li>
                            <li>MySQL 5.7+</li>
                            <li>Python 3.11+ (pour traitement d'images)</li>
                            <li>PyQt5 (interface desktop)</li>
                            <li>pydicom, numpy, scipy, scikit-image</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // ── Orthanc status check on page load ────────────────────────
        async function checkOrthanc() {
            try {
                const r = await fetch('orthanc_sync_ajax.php?action=status');
                const d = await r.json();
                const el = document.getElementById('orthancStatus');
                if (d.online) {
                    el.innerHTML = `✅ Orthanc online — <strong>${d.patients}</strong> patient(s), <strong>${d.instances}</strong> instance(s) ready to sync`;
                    el.style.color = '#155724';
                } else {
                    el.innerHTML = '❌ Orthanc not reachable at localhost:8042';
                    el.style.color = '#721c24';
                }
            } catch(e) {
                document.getElementById('orthancStatus').textContent = '❌ Could not reach Orthanc';
            }
        }

        // ── Sync all from Orthanc ─────────────────────────────────────
        async function syncFromOrthanc() {
            const btn     = document.getElementById('syncBtn');
            const log     = document.getElementById('syncLog');
            const syncLog = document.getElementById('syncLog');
            btn.disabled  = true;
            btn.textContent = '⏳ Syncing…';
            syncLog.style.display = 'block';
            syncLog.innerHTML = '<div>🔄 Fetching studies from Orthanc…</div>';

            try {
                const r = await fetch('orthanc_sync_ajax.php?action=sync_all');
                const d = await r.json();

                if (d.success) {
                    syncLog.innerHTML += `<div style="color:green">✅ Synced <strong>${d.synced}</strong> instances into MySQL</div>`;
                    d.patients.forEach(p => {
                        syncLog.innerHTML += `<div>👤 ${p.name} — ${p.modality} — ${p.study_date} — <a href="orthanc_viewer.php?study=${p.study_id}" style="color:#667eea;font-weight:600;">Open Viewer →</a></div>`;
                    });
                    // Auto-open viewer for the first study
                    if (d.first_study_id) {
                        syncLog.innerHTML += `<div style="color:#667eea;font-weight:600;">Opening viewer…</div>`;
                        setTimeout(() => window.location.href = 'orthanc_viewer.php?study=' + d.first_study_id, 1000);
                    }
                } else {
                    syncLog.innerHTML += `<div style="color:#dc3545">✗ ${d.error}</div>`;
                }
            } catch(e) {
                syncLog.innerHTML += `<div style="color:#dc3545">✗ ${e.message}</div>`;
            }

            btn.disabled = false;
            btn.textContent = '🔄 Sync All from Orthanc → Open Viewer';
        }

        // Run status check when import tab is opened
        function showSection(sectionId) {
            document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
            document.querySelectorAll('.menu-item').forEach(i => i.classList.remove('active'));
            document.getElementById(sectionId).classList.add('active');
            event.target.classList.add('active');
            if (sectionId === 'import') checkOrthanc();
        }

        // Auto-check on load if import is active
        checkOrthanc();
        const dropZone  = document.getElementById('dropZone');
        const fileInput = document.getElementById('dicomFileInput');
        const uploadBtn = document.getElementById('uploadBtn');
        let selectedFiles = [];

        dropZone.addEventListener('click', () => fileInput.click());

        dropZone.addEventListener('dragover', e => {
            e.preventDefault();
            dropZone.style.background = '#eef0ff';
            dropZone.style.borderColor = '#4a5fd4';
        });
        dropZone.addEventListener('dragleave', () => {
            dropZone.style.background = '#f8f9ff';
            dropZone.style.borderColor = '#667eea';
        });
        dropZone.addEventListener('drop', e => {
            e.preventDefault();
            dropZone.style.background = '#f8f9ff';
            dropZone.style.borderColor = '#667eea';
            handleFiles(e.dataTransfer.files);
        });

        fileInput.addEventListener('change', () => handleFiles(fileInput.files));

        function handleFiles(files) {
            selectedFiles = Array.from(files);
            if (!selectedFiles.length) return;

            const list = document.getElementById('fileNames');
            list.innerHTML = selectedFiles.map(f =>
                `<li>📄 ${f.name} <span style="color:#999;font-size:0.85em;">(${(f.size/1024).toFixed(1)} KB)</span></li>`
            ).join('');
            document.getElementById('fileList').style.display = 'block';
            uploadBtn.disabled = false;
            uploadBtn.textContent = `⬆️ Upload ${selectedFiles.length} file${selectedFiles.length>1?'s':''} & Open Viewer`;
        }

        // ── Upload pipeline ───────────────────────────────────────────────
        async function startUpload() {
            if (!selectedFiles.length) return;

            uploadBtn.disabled = true;
            document.getElementById('uploadProgress').style.display = 'block';
            document.getElementById('uploadResult').style.display   = 'none';

            const log      = document.getElementById('uploadLog');
            const bar      = document.getElementById('progressBar');
            const pct      = document.getElementById('progressPct');
            const label    = document.getElementById('progressLabel');

            let done = 0;
            let failed = 0;
            let lastStudyId = null;
            let lastInstanceId = null;

            for (const file of selectedFiles) {
                label.textContent = `Uploading: ${file.name}`;
                log.innerHTML += `<div>⬆️ Sending <strong>${file.name}</strong> to Orthanc…</div>`;
                log.scrollTop = log.scrollHeight;

                try {
                    const fd = new FormData();
                    fd.append('dicom_file', file);

                    const res  = await fetch('orthanc_upload_single.php', { method:'POST', body: fd });
                    const raw  = await res.text();
                    let data;
                    try { data = JSON.parse(raw); }
                    catch(e) {
                        log.innerHTML += `<div style="color:#dc3545">✗ Server error: <pre style="white-space:pre-wrap;font-size:0.8em">${raw.substring(0,400)}</pre></div>`;
                        failed++; done++; bar.style.width = Math.round((done/selectedFiles.length)*100)+'%'; continue;
                    }

                    if (data.success) {
                        log.innerHTML += `<div style="color:green">✓ Imported — Patient: <strong>${data.patient_name}</strong> | ${data.modality} | ${data.study_date}</div>`;
                        lastStudyId    = data.study_id;
                        lastInstanceId = data.instance_id;
                    } else {
                        log.innerHTML += `<div style="color:#dc3545">✗ ${data.error}</div>`;
                        failed++;
                    }
                } catch(e) {
                    log.innerHTML += `<div style="color:#dc3545">✗ Network error: ${e.message}</div>`;
                    failed++;
                }

                done++;
                const p = Math.round((done / selectedFiles.length) * 100);
                bar.style.width   = p + '%';
                pct.textContent   = p + '%';
                log.scrollTop     = log.scrollHeight;
            }

            label.textContent = '✅ Upload complete!';

            // Redirect to viewer
            if (lastStudyId) {
                document.getElementById('uploadResult').style.display = 'block';
                document.getElementById('uploadResult').innerHTML = `
                    <div class="alert alert-success">
                        ✅ <strong>${done} file${done>1?'s':''} uploaded successfully.</strong>
                        Opening viewer…
                    </div>`;
                setTimeout(() => {
                    window.location.href = 'orthanc_viewer.php?study=' + lastStudyId;
                }, 1200);
            } else {
                document.getElementById('uploadResult').style.display = 'block';
                document.getElementById('uploadResult').innerHTML = `
                    <div class="alert" style="background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;">
                        ⚠️ Upload finished but no valid DICOM study was created. Check the log above.
                    </div>`;
                uploadBtn.disabled = false;
            }
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>
