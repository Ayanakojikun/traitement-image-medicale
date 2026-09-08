<?php
/**
 * Orthanc ↔ MySQL Sync Page
 * - Upload DICOM files to Orthanc
 * - Sync all Orthanc studies into MySQL
 * - Browse patients/studies from Orthanc
 */

require_once 'orthanc.php';

$conn = new mysqli('localhost', 'root', '', 'dicom_medical_images');
if ($conn->connect_error) die("DB error: " . $conn->connect_error);

// Ensure orthanc_id column exists
$conn->query("ALTER TABLE dicom_images ADD COLUMN IF NOT EXISTS orthanc_id VARCHAR(64) AFTER file_path");
$conn->query("ALTER TABLE dicom_images ADD COLUMN IF NOT EXISTS patient_name VARCHAR(100) AFTER patient_id");

$message = '';
$msgType = 'success';

// ── UPLOAD DICOM FILES ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['dicom_files'])) {
    $uploaded = 0; $failed = 0; $synced = 0;
    foreach ($_FILES['dicom_files']['tmp_name'] as $i => $tmp) {
        if ($_FILES['dicom_files']['error'][$i] !== UPLOAD_ERR_OK) { $failed++; continue; }
        $r = orthanc_upload($tmp);
        if ($r['code'] === 200 && isset($r['data']['ID'])) {
            $uploaded++;
            if (sync_instance_to_db($r['data']['ID'], $conn)) $synced++;
        } else {
            $failed++;
        }
    }
    $message = "✅ Uploaded: $uploaded | Synced to DB: $synced | Failed: $failed";
    if ($failed > 0) $msgType = 'warning';
}

// ── SYNC ALL FROM ORTHANC ───────────────────────────────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'sync_all') {
    $instances = orthanc('/instances')['data'] ?? [];
    $synced = 0; $failed = 0;
    foreach ($instances as $id) {
        sync_instance_to_db($id, $conn) ? $synced++ : $failed++;
    }
    $message = "✅ Sync complete — Synced: $synced | Failed: $failed | Total Orthanc instances: " . count($instances);
}

// ── DELETE FROM ORTHANC ─────────────────────────────────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = $_GET['id'];
    orthanc("/patients/$id", 'DELETE');
    $message = "🗑️ Patient deleted from Orthanc.";
}

// ── FETCH DATA ──────────────────────────────────────────────────────────────
$sys      = orthanc('/system')['data']   ?? [];
$patients = orthanc('/patients?expand')['data'] ?? [];
$stats    = orthanc('/statistics')['data'] ?? [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Orthanc Integration</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family:'Segoe UI',sans-serif; background:#f0f2f5; color:#333; }

.topbar {
    background: linear-gradient(135deg,#667eea,#764ba2);
    color:white; padding:18px 30px;
    display:flex; align-items:center; gap:20px;
}
.topbar h1 { font-size:1.4em; flex:1; }
.topbar a { color:white; text-decoration:none; background:rgba(255,255,255,0.2);
            padding:8px 18px; border-radius:6px; font-size:0.9em; }
.topbar a:hover { background:rgba(255,255,255,0.35); }

.container { max-width:1400px; margin:30px auto; padding:0 20px; }

/* Status bar */
.status-bar {
    display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
    gap:15px; margin-bottom:25px;
}
.stat-card {
    background:white; border-radius:10px; padding:20px;
    box-shadow:0 2px 8px rgba(0,0,0,0.07); text-align:center;
    border-top:4px solid #667eea;
}
.stat-card .num { font-size:2.2em; font-weight:700; color:#667eea; }
.stat-card .lbl { color:#888; font-size:0.85em; margin-top:4px; }

/* Alert */
.alert { padding:14px 20px; border-radius:8px; margin-bottom:20px; font-weight:500; }
.alert.success { background:#d4edda; color:#155724; border:1px solid #c3e6cb; }
.alert.warning { background:#fff3cd; color:#856404; border:1px solid #ffeeba; }
.alert.error   { background:#f8d7da; color:#721c24; border:1px solid #f5c6cb; }

/* Cards */
.card { background:white; border-radius:12px; padding:25px;
        box-shadow:0 2px 10px rgba(0,0,0,0.07); margin-bottom:25px; }
.card h2 { color:#667eea; margin-bottom:18px; font-size:1.2em; display:flex; align-items:center; gap:8px; }

/* Upload zone */
.upload-zone {
    border:3px dashed #667eea; border-radius:10px; padding:40px;
    text-align:center; cursor:pointer; transition:all 0.3s;
    background:#f8f9ff;
}
.upload-zone:hover, .upload-zone.dragover { background:#eef0ff; border-color:#4a5fd4; }
.upload-zone p { color:#667eea; font-size:1.1em; margin-bottom:10px; }
.upload-zone small { color:#999; }

/* Buttons */
.btn { display:inline-block; padding:10px 22px; border-radius:7px;
       border:none; cursor:pointer; font-size:0.9em; font-weight:600;
       text-decoration:none; transition:all 0.25s; }
.btn-primary { background:#667eea; color:white; }
.btn-primary:hover { background:#5568d3; transform:translateY(-1px); }
.btn-success { background:#28a745; color:white; }
.btn-success:hover { background:#218838; }
.btn-danger  { background:#dc3545; color:white; }
.btn-danger:hover  { background:#c82333; }
.btn-sm { padding:6px 14px; font-size:0.82em; }

/* Patient grid */
.patient-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(320px,1fr)); gap:18px; }
.patient-card {
    border:1px solid #e0e0e0; border-radius:10px; overflow:hidden;
    transition:box-shadow 0.25s;
}
.patient-card:hover { box-shadow:0 6px 20px rgba(102,126,234,0.2); }
.patient-header {
    background:linear-gradient(135deg,#667eea,#764ba2);
    color:white; padding:15px 18px;
}
.patient-header h3 { font-size:1em; margin-bottom:4px; }
.patient-header small { opacity:0.85; font-size:0.8em; }
.patient-body { padding:15px 18px; }
.study-item {
    padding:10px; margin-bottom:8px; background:#f8f9fa;
    border-radius:7px; border-left:3px solid #667eea;
}
.study-item .study-meta { font-size:0.82em; color:#666; margin-top:4px; }
.study-actions { display:flex; gap:8px; margin-top:10px; flex-wrap:wrap; }

/* Thumbnail */
.thumb-grid { display:flex; gap:8px; flex-wrap:wrap; margin-top:8px; }
.thumb {
    width:70px; height:70px; object-fit:cover;
    border-radius:5px; border:2px solid #ddd; cursor:pointer;
    transition:border-color 0.2s;
}
.thumb:hover { border-color:#667eea; }

/* Modal */
.modal-overlay {
    display:none; position:fixed; inset:0;
    background:rgba(0,0,0,0.85); z-index:1000;
    align-items:center; justify-content:center;
}
.modal-overlay.open { display:flex; }
.modal-box {
    background:#111; border-radius:12px; padding:20px;
    max-width:90vw; max-height:90vh; position:relative;
}
.modal-box img { max-width:80vw; max-height:80vh; display:block; border-radius:6px; }
.modal-close {
    position:absolute; top:10px; right:14px;
    color:white; font-size:1.8em; cursor:pointer; line-height:1;
}

/* Empty state */
.empty { text-align:center; padding:50px; color:#aaa; }
.empty .icon { font-size:4em; margin-bottom:15px; }
</style>
</head>
<body>

<div class="topbar">
    <h1>🔗 Orthanc DICOM Integration</h1>
    <span style="opacity:0.8;font-size:0.9em;">
        Orthanc v<?= $sys['Version'] ?? '?' ?> &nbsp;|&nbsp;
        <?= $sys['Name'] ?? 'MyOrthanc' ?> &nbsp;|&nbsp;
        Port <?= $sys['HttpPort'] ?? 8042 ?>
    </span>
    <a href="<?= ORTHANC_URL ?>" target="_blank">Open Orthanc UI ↗</a>
    <a href="index.php">← Dashboard</a>
</div>

<div class="container">

    <?php if ($message): ?>
    <div class="alert <?= $msgType ?>"><?= $message ?></div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="status-bar">
        <div class="stat-card">
            <div class="num"><?= $stats['CountPatients'] ?? count($patients) ?></div>
            <div class="lbl">Patients in Orthanc</div>
        </div>
        <div class="stat-card">
            <div class="num"><?= $stats['CountStudies'] ?? '—' ?></div>
            <div class="lbl">Studies</div>
        </div>
        <div class="stat-card">
            <div class="num"><?= $stats['CountSeries'] ?? '—' ?></div>
            <div class="lbl">Series</div>
        </div>
        <div class="stat-card">
            <div class="num"><?= $stats['CountInstances'] ?? '—' ?></div>
            <div class="lbl">Instances (slices)</div>
        </div>
        <div class="stat-card">
            <?php
                $mb = round(($stats['TotalDiskSizeMB'] ?? 0), 1);
                echo "<div class='num'>{$mb}</div>";
            ?>
            <div class="lbl">MB on disk</div>
        </div>
        <div class="stat-card">
            <?php
                $dbCount = $conn->query("SELECT COUNT(*) as c FROM dicom_images WHERE orthanc_id IS NOT NULL")->fetch_assoc()['c'];
            ?>
            <div class="num"><?= $dbCount ?></div>
            <div class="lbl">Synced to MySQL</div>
        </div>
    </div>

    <!-- Upload -->
    <div class="card">
        <h2>📤 Upload DICOM Files to Orthanc</h2>
        <form method="POST" enctype="multipart/form-data" id="uploadForm">
            <div class="upload-zone" id="dropZone" onclick="document.getElementById('fileInput').click()">
                <p>🗂️ Drag & drop DICOM files here or click to browse</p>
                <small>Supports .dcm files — multiple files allowed</small>
                <input type="file" id="fileInput" name="dicom_files[]" multiple accept=".dcm,.dicom"
                       style="display:none" onchange="updateFileLabel(this)">
            </div>
            <div id="fileLabel" style="margin:12px 0;color:#667eea;font-weight:500;"></div>
            <div style="display:flex;gap:12px;align-items:center;margin-top:15px;">
                <button type="submit" class="btn btn-primary">⬆️ Upload & Import to Orthanc</button>
                <a href="?action=sync_all" class="btn btn-success">🔄 Sync All Orthanc → MySQL</a>
            </div>
        </form>
    </div>

    <!-- Patients from Orthanc -->
    <div class="card">
        <h2>👥 Patients in Orthanc
            <span style="font-size:0.75em;color:#999;font-weight:400;">(live from Orthanc REST API)</span>
        </h2>

        <?php if (empty($patients)): ?>
        <div class="empty">
            <div class="icon">🏥</div>
            <p>No patients in Orthanc yet.</p>
            <p style="margin-top:8px;font-size:0.9em;">Upload DICOM files above or use the Orthanc UI to import studies.</p>
            <a href="<?= ORTHANC_URL ?>" target="_blank" class="btn btn-primary" style="margin-top:15px;">Open Orthanc UI ↗</a>
        </div>
        <?php else: ?>
        <div class="patient-grid">
        <?php foreach ($patients as $patient):
            $pMain  = $patient['MainDicomTags'] ?? [];
            $pName  = $pMain['PatientName']  ?? 'Unknown';
            $pId    = $pMain['PatientID']    ?? $patient['ID'];
            $pDob   = $pMain['PatientBirthDate'] ?? '';
            $pSex   = $pMain['PatientSex']   ?? '';
            $studies = $patient['Studies']   ?? [];
        ?>
        <div class="patient-card">
            <div class="patient-header">
                <h3>👤 <?= htmlspecialchars($pName) ?></h3>
                <small>
                    ID: <?= htmlspecialchars($pId) ?>
                    <?= $pDob ? " | DOB: $pDob" : '' ?>
                    <?= $pSex ? " | Sex: $pSex" : '' ?>
                </small>
            </div>
            <div class="patient-body">
                <?php
                // Fetch studies for this patient
                $studyList = orthanc("/patients/{$patient['ID']}/studies")['data'] ?? [];
                foreach ($studyList as $study):
                    $sMain = $study['MainDicomTags'] ?? [];
                    $sDate = $sMain['StudyDate'] ?? '';
                    $sDesc = $sMain['StudyDescription'] ?? 'No description';
                    $seriesList = orthanc("/studies/{$study['ID']}/series")['data'] ?? [];
                ?>
                <div class="study-item">
                    <strong>📋 <?= htmlspecialchars($sDesc) ?></strong>
                    <div class="study-meta">
                        📅 <?= $sDate ?> &nbsp;|&nbsp;
                        <?= count($seriesList) ?> series
                    </div>

                    <!-- Thumbnails for each series -->
                    <div class="thumb-grid">
                    <?php foreach ($seriesList as $series):
                        $instances = orthanc("/series/{$series['ID']}/instances")['data'] ?? [];
                        if (empty($instances)) continue;
                        $firstInst = $instances[0]['ID'] ?? null;
                        if (!$firstInst) continue;
                        $thumbUrl = ORTHANC_URL . "/instances/$firstInst/preview";
                        $serMeta  = $series['MainDicomTags'] ?? [];
                        $modality = $serMeta['Modality'] ?? '?';
                    ?>
                        <img src="orthanc_proxy.php?path=/instances/<?= $firstInst ?>/preview"
                             class="thumb"
                             title="<?= htmlspecialchars($serMeta['SeriesDescription'] ?? $modality) ?>"
                             onclick="openModal(this.src, '<?= htmlspecialchars($serMeta['SeriesDescription'] ?? $modality) ?>')">
                    <?php endforeach; ?>
                    </div>

                    <div class="study-actions">
                        <a href="orthanc_viewer.php?study=<?= $study['ID'] ?>" class="btn btn-primary btn-sm">🔬 View</a>
                        <a href="?action=sync_study&study_id=<?= $study['ID'] ?>" class="btn btn-success btn-sm">💾 Sync to DB</a>
                        <a href="<?= ORTHANC_URL ?>/app/explorer.html#study?uuid=<?= $study['ID'] ?>"
                           target="_blank" class="btn btn-sm" style="background:#6c757d;color:white;">↗ Orthanc</a>
                    </div>
                </div>
                <?php endforeach; ?>

                <div style="margin-top:10px;">
                    <a href="?action=delete&id=<?= $patient['ID'] ?>"
                       class="btn btn-danger btn-sm"
                       onclick="return confirm('Delete this patient from Orthanc?')">🗑️ Delete</a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

</div>

<!-- Image Modal -->
<div class="modal-overlay" id="modal" onclick="closeModal()">
    <div class="modal-box" onclick="event.stopPropagation()">
        <span class="modal-close" onclick="closeModal()">×</span>
        <p id="modalTitle" style="color:white;margin-bottom:10px;font-weight:600;"></p>
        <img id="modalImg" src="" alt="DICOM Preview">
    </div>
</div>

<!-- Drag & drop + modal JS -->
<script>
const dropZone = document.getElementById('dropZone');
const fileInput = document.getElementById('fileInput');

dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('dragover'); });
dropZone.addEventListener('dragleave', () => dropZone.classList.remove('dragover'));
dropZone.addEventListener('drop', e => {
    e.preventDefault();
    dropZone.classList.remove('dragover');
    fileInput.files = e.dataTransfer.files;
    updateFileLabel(fileInput);
});

function updateFileLabel(input) {
    const n = input.files.length;
    document.getElementById('fileLabel').textContent =
        n > 0 ? `📎 ${n} file${n>1?'s':''} selected` : '';
}

function openModal(src, title) {
    document.getElementById('modalImg').src = src;
    document.getElementById('modalTitle').textContent = title;
    document.getElementById('modal').classList.add('open');
}
function closeModal() {
    document.getElementById('modal').classList.remove('open');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });
</script>
</body>
</html>
<?php $conn->close(); ?>
