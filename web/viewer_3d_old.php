<?php
/**
 * viewer_3d.php – Interactive 3D Volume Viewer
 * Automatically generates and displays a 3D reconstruction from a DICOM instance.
 * Auto-loads on page visit with default parameters, allows customization via sidebar controls.
 */

require_once __DIR__ . '/config.php';

$instanceId = trim($_GET['instance_id'] ?? '');
$studyId    = trim($_GET['study_id']    ?? '');

// Sanitise: only allow hex chars and hyphens (Orthanc UUIDs)
$instanceId = preg_replace('/[^a-fA-F0-9\-]/', '', $instanceId);
$studyId    = preg_replace('/[^a-fA-F0-9\-]/', '', $studyId);

// Ensure uploads/3d/ directory exists
$uploadDir = UPLOAD_3D_DIR;
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$result     = null;
$outputImg  = null;
$volumeInfo = null;
$errorMsg   = null;
$autoLoaded = false;

// Auto-load on first visit (GET request without POST)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $instanceId !== '') {
    $autoLoaded = true;
    $_POST['mode']      = 'volume';
    $_POST['threshold'] = 300;
    $_POST['spacing']   = 7.0;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $autoLoaded = false;
}

// Process reconstruction if we have mode set (auto-load or form submission)
if (isset($_POST['mode']) && $instanceId !== '') {
    $mode      = in_array($_POST['mode'] ?? '', ['mip', 'surface', 'volume']) ? $_POST['mode'] : 'volume';
    $threshold = max(0, min(1000, intval($_POST['threshold'] ?? 300)));
    $spacing   = max(0.1, min(50.0, floatval($_POST['spacing']   ?? 7.0)));

    $scriptPath = __DIR__ . '/reconstruct_3d.py';
    $outDir     = realpath($uploadDir);

    // Build command using pythonCmd() helper which sets PYTHONPATH correctly
    $cmd = pythonCmd($scriptPath, [
        '--instance_id' => $instanceId,
        '--mode'        => $mode,
        '--threshold'   => (string)$threshold,
        '--spacing'     => (string)$spacing,
        '--output_dir'  => $outDir,
    ]);

    $raw = shell_exec($cmd);

    if ($raw !== null) {
        // Extract the last JSON line from stdout
        $lines = array_filter(array_map('trim', explode("\n", $raw)));
        $jsonLine = '';
        foreach (array_reverse(array_values($lines)) as $line) {
            if (str_starts_with($line, '{')) { $jsonLine = $line; break; }
        }
        if ($jsonLine) {
            $result = json_decode($jsonLine, true);
        }
    }

    if ($result && ($result['success'] ?? false)) {
        $outputImg  = $result['output_file'] ?? null;
        $infoFile   = $result['info_file']   ?? null;
        if ($infoFile && file_exists($infoFile)) {
            $volumeInfo = json_decode(file_get_contents($infoFile), true);
        }
        // Convert absolute path to web-accessible relative URL
        if ($outputImg && file_exists($outputImg)) {
            $outputImg = '../uploads/3d/' . basename($outputImg);
        }
    } else {
        $errorMsg = $result['error'] ?? 'Unknown error. Check that Python and dependencies are installed.';
        if ($raw && !$result) {
            $errorMsg .= ' Raw output: ' . htmlspecialchars(substr($raw, 0, 500));
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>3D Volume Viewer – Interactive</title>
    <script src="lib/three.module.js"></script>
    <script src="lib/OrbitControls.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #1a1a1a;
            color: #e0e0e0;
            min-height: 100vh;
            overflow: hidden;
        }

        /* ── Layout ── */
        .page-container {
            display: grid;
            grid-template-columns: 320px 1fr 260px;
            min-height: 100vh;
        }

        /* ── Sidebar ── */
        .sidebar {
            background: #2a2a2a;
            padding: 24px 16px;
            display: flex;
            flex-direction: column;
            gap: 0;
            border-right: 2px solid #764ba2;
            overflow-y: auto;
        }

        .sidebar h2 {
            color: #764ba2;
            margin-bottom: 20px;
            font-size: 1.15em;
        }

        /* ── Form elements ── */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #aaa;
            font-size: 0.85em;
            margin-bottom: 6px;
        }

        .form-group select,
        .form-group input[type="number"],
        .form-group input[type="text"] {
            width: 100%;
            padding: 9px 12px;
            background: #333;
            color: white;
            border: 1px solid #555;
            border-radius: 6px;
            font-size: 0.9em;
            outline: none;
            transition: border-color 0.2s;
        }

        .form-group select:focus,
        .form-group input:focus {
            border-color: #764ba2;
        }

        .slider-row {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .slider-row input[type="range"] {
            flex: 1;
            height: 6px;
            border-radius: 3px;
            background: #444;
            outline: none;
            -webkit-appearance: none;
            cursor: pointer;
        }

        .slider-row input[type="range"]::-webkit-slider-thumb {
            -webkit-appearance: none;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #764ba2;
            cursor: pointer;
        }

        .slider-row input[type="range"]::-moz-range-thumb {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #764ba2;
            cursor: pointer;
            border: none;
        }

        .slider-val {
            color: #764ba2;
            font-weight: bold;
            font-size: 0.9em;
            min-width: 36px;
            text-align: right;
        }

        /* ── Buttons ── */
        .btn {
            display: inline-block;
            padding: 10px 18px;
            background: #764ba2;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9em;
            text-decoration: none;
            transition: background 0.2s;
            white-space: nowrap;
        }

        .btn:hover { background: #663d91; }

        .btn-secondary { background: #555; }
        .btn-secondary:hover { background: #666; }

        .btn-full { width: 100%; text-align: center; }

        /* ── Main content ── */
        .main-content {
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* ── Toolbar ── */
        .toolbar {
            background: #2a2a2a;
            padding: 14px 24px;
            display: flex;
            align-items: center;
            gap: 14px;
            border-bottom: 2px solid #764ba2;
            flex-shrink: 0;
        }

        .toolbar h1 {
            color: #764ba2;
            font-size: 1.15em;
            flex: 1;
        }

        /* ── Canvas area ── */
        .canvas-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #000;
            overflow: hidden;
            position: relative;
            min-height: 400px;
        }

        #volume-canvas {
            cursor: move;
            display: block;
            image-rendering: pixelated;
        }

        .zoom-indicator {
            position: absolute;
            top: 12px;
            left: 12px;
            background: rgba(0,0,0,0.7);
            padding: 5px 12px;
            border-radius: 5px;
            font-size: 0.9em;
            font-weight: bold;
            pointer-events: none;
        }

        .placeholder {
            color: #555;
            font-size: 1.1em;
            text-align: center;
            padding: 40px;
        }

        /* ── Volume info panel ── */
        .info-panel {
            background: #2a2a2a;
            border-top: 1px solid #444;
            padding: 16px 24px;
            display: flex;
            gap: 24px;
            flex-wrap: wrap;
            flex-shrink: 0;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .info-item .label {
            color: #888;
            font-size: 0.75em;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .info-item .val {
            color: #764ba2;
            font-weight: bold;
            font-size: 0.95em;
        }

        /* ── Alerts ── */
        .alert {
            padding: 14px 18px;
            border-radius: 6px;
            margin: 20px 24px;
            font-size: 0.9em;
            line-height: 1.6;
        }

        .alert-error   { background: #3d1a1a; border-left: 4px solid #e74c3c; color: #f5a5a5; }
        .alert-success { background: #1a3d1a; border-left: 4px solid #764ba2; color: #a5f5a5; }

        /* ── Instance badge ── */
        .instance-badge {
            background: #333;
            border-radius: 6px;
            padding: 10px 14px;
            margin-bottom: 20px;
        }

        .instance-badge .label { color: #888; font-size: 0.75em; }
        .instance-badge .val   { color: #ccc; font-size: 0.82em; word-break: break-all; }

        /* ── Auto-loading spinner ── */
        .loading-spinner {
            display: inline-block;
            width: 14px;
            height: 14px;
            border: 2px solid #555;
            border-top-color: #764ba2;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            vertical-align: middle;
            margin-right: 6px;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .status-badge {
            display: inline-block;
            background: #764ba2;
            color: white;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 0.75em;
            font-weight: bold;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
<div class="page-container">

    <!-- ── Sidebar: Controls ── -->
    <div class="sidebar">
        <h2>🧊 3D Volume Viewer</h2>

        <?php if ($autoLoaded && !$outputImg): ?>
        <div class="status-badge">
            <span class="loading-spinner"></span>Loading...
        </div>
        <?php endif; ?>

        <?php if ($instanceId): ?>
        <div class="instance-badge">
            <div class="label">Instance ID</div>
            <div class="val"><?php echo htmlspecialchars($instanceId); ?></div>
        </div>
        <?php endif; ?>

        <form method="POST" action="viewer_3d.php?instance_id=<?php echo urlencode($instanceId); ?>&study_id=<?php echo urlencode($studyId); ?>">

            <!-- Mode selector -->
            <div class="form-group">
                <label for="mode">Rendering Mode</label>
                <select name="mode" id="mode">
                    <option value="mip"<?php echo (($_POST['mode'] ?? 'volume') === 'mip') ? ' selected' : ''; ?>>
                        MIP – Maximum Intensity Projection
                    </option>
                    <option value="surface"<?php echo (($_POST['mode'] ?? '') === 'surface') ? ' selected' : ''; ?>>
                        Surface Rendering
                    </option>
                    <option value="volume"<?php echo (($_POST['mode'] ?? 'volume') === 'volume') ? ' selected' : ''; ?>>
                        Volume – Multi-planar (MPR)
                    </option>
                </select>
            </div>

            <!-- Threshold slider -->
            <div class="form-group">
                <label>Threshold (segmentation): <span id="thresholdDisplay"><?php echo intval($_POST['threshold'] ?? 300); ?></span></label>
                <div class="slider-row">
                    <input type="range" name="threshold" id="thresholdSlider"
                           min="0" max="1000" step="10"
                           value="<?php echo intval($_POST['threshold'] ?? 300); ?>"
                           oninput="updateThresholdDisplay()">
                    <span class="slider-val" id="thresholdVal"><?php echo intval($_POST['threshold'] ?? 300); ?></span>
                </div>
            </div>

            <!-- Spacing input -->
            <div class="form-group">
                <label for="spacing">Voxel Spacing (mm)</label>
                <input type="number" name="spacing" id="spacing"
                       min="0.1" max="50" step="0.1"
                       value="<?php echo htmlspecialchars($_POST['spacing'] ?? '7.0'); ?>">
            </div>

            <?php if (!$instanceId): ?>
            <p style="color:#e74c3c;font-size:0.85em;margin-bottom:12px;">
                ⚠ No instance_id provided. Please open this page from the viewer.
            </p>
            <?php endif; ?>

            <button type="submit" class="btn btn-full"
                    <?php echo $instanceId ? '' : 'disabled'; ?>>
                🔄 Regenerate 3D Volume
            </button>
        </form>

        <!-- Download button (shown after successful render) -->
        <?php if ($outputImg): ?>
        <div style="margin-top: 16px;">
            <a href="<?php echo htmlspecialchars($outputImg); ?>" download class="btn btn-secondary btn-full">
                ⬇ Download PNG
            </a>
        </div>
        <?php endif; ?>

        <!-- Back link -->
        <div style="margin-top: auto; padding-top: 20px;">
            <a href="orthanc_viewer.php<?php echo $studyId ? '?study=' . urlencode($studyId) : ''; ?>"
               class="btn btn-secondary btn-full">
                ← Back to 2D Viewer
            </a>
        </div>
    </div>

    <!-- ── Main content ── -->
    <div class="main-content">

        <!-- Toolbar -->
        <div class="toolbar">
            <h1>🧊 3D Volume Viewer</h1>
            <button class="btn btn-secondary" onclick="resetView()">Reset View</button>
            <button class="btn btn-secondary" onclick="fitToScreen()">📐 Fit</button>
        </div>

        <!-- Error / success alerts -->
        <?php if ($errorMsg): ?>
        <div class="alert alert-error">
            <strong>❌ Reconstruction failed:</strong><br>
            <?php echo htmlspecialchars($errorMsg); ?>
        </div>
        <?php elseif ($result && ($result['success'] ?? false)): ?>
        <div class="alert alert-success">
            ✅ Volume rendered successfully — <?php echo intval($result['frames'] ?? 0); ?> frames processed.
        </div>
        <?php endif; ?>

        <!-- Canvas area -->
        <div class="canvas-wrapper" id="canvasWrapper">
            <?php if ($outputImg): ?>
            <div class="zoom-indicator" id="zoomIndicator">100%</div>
            <canvas id="volume-canvas"></canvas>
            <?php else: ?>
            <div class="placeholder">
                <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
                    No image generated. Check error messages above.
                <?php else: ?>
                    Loading 3D volume...<br>
                    <small style="color:#666; margin-top:10px; display:block;">Rendering may take 10-30 seconds</small>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Volume info bar -->
        <?php if ($volumeInfo): ?>
        <div class="info-panel">
            <div class="info-item">
                <span class="label">Shape</span>
                <span class="val"><?php echo implode(' × ', $volumeInfo['shape'] ?? []); ?></span>
            </div>
            <div class="info-item">
                <span class="label">Frames</span>
                <span class="val"><?php echo intval($volumeInfo['frames'] ?? 0); ?></span>
            </div>
            <div class="info-item">
                <span class="label">Spacing</span>
                <span class="val"><?php echo htmlspecialchars($volumeInfo['spacing'] ?? '—'); ?> mm</span>
            </div>
            <div class="info-item">
                <span class="label">Threshold</span>
                <span class="val"><?php echo htmlspecialchars($volumeInfo['threshold'] ?? '—'); ?></span>
            </div>
            <div class="info-item">
                <span class="label">Min Value</span>
                <span class="val"><?php echo number_format(floatval($volumeInfo['min_value'] ?? 0), 1); ?></span>
            </div>
            <div class="info-item">
                <span class="label">Max Value</span>
                <span class="val"><?php echo number_format(floatval($volumeInfo['max_value'] ?? 0), 1); ?></span>
            </div>
            <div class="info-item">
                <span class="label">Mode</span>
                <span class="val"><?php echo strtoupper(htmlspecialchars($volumeInfo['mode'] ?? '—')); ?></span>
            </div>
        </div>
        <?php endif; ?>

    </div><!-- /.main-content -->
</div><!-- /.page-container -->

<script>
// ── Update threshold display ──
function updateThresholdDisplay() {
    const val = document.getElementById('thresholdSlider').value;
    document.getElementById('thresholdDisplay').textContent = val;
    document.getElementById('thresholdVal').textContent = val;
}

// ── Canvas zoom/pan ────────────────────────────────────────────────────────
<?php if ($outputImg): ?>
const imgSrc = <?php echo json_encode($outputImg); ?>;

const canvas    = document.getElementById('volume-canvas');
const ctx       = canvas.getContext('2d');
const wrapper   = document.getElementById('canvasWrapper');

let zoom       = 1.0;
let panX       = 0;
let panY       = 0;
let isDragging = false;
let lastX      = 0;
let lastY      = 0;

const img = new Image();
img.onload = () => {
    canvas.width  = img.naturalWidth;
    canvas.height = img.naturalHeight;
    ctx.drawImage(img, 0, 0);
    fitToScreen();
};

img.src = imgSrc;

// ── Interaction handlers ────────────────────────────────────────────────────

canvas.addEventListener('mousedown', (e) => {
    isDragging = true;
    lastX = e.clientX;
    lastY = e.clientY;
});

canvas.addEventListener('mousemove', (e) => {
    if (isDragging) {
        const dx = e.clientX - lastX;
        const dy = e.clientY - lastY;
        panX += dx;
        panY += dy;
        lastX = e.clientX;
        lastY = e.clientY;
        render();
    }
});

canvas.addEventListener('mouseup', () => {
    isDragging = false;
});

canvas.addEventListener('wheel', (e) => {
    e.preventDefault();
    const factor = e.deltaY > 0 ? 1.1 : 0.9;
    zoom *= factor;
    zoom = Math.max(0.1, Math.min(zoom, 10));
    document.getElementById('zoomIndicator').textContent = Math.round(zoom * 100) + '%';
    render();
});

function render() {
    ctx.fillStyle = '#000';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.save();
    ctx.translate(canvas.width / 2 + panX, canvas.height / 2 + panY);
    ctx.scale(zoom, zoom);
    ctx.translate(-img.naturalWidth / 2, -img.naturalHeight / 2);
    ctx.drawImage(img, 0, 0);
    ctx.restore();
}

function resetView() {
    zoom = 1.0;
    panX = 0;
    panY = 0;
    document.getElementById('zoomIndicator').textContent = '100%';
    render();
}

function fitToScreen() {
    const w = canvas.clientWidth;
    const h = canvas.clientHeight;
    const img_w = img.naturalWidth;
    const img_h = img.naturalHeight;

    zoom = Math.min(w / img_w, h / img_h) * 0.95;
    panX = 0;
    panY = 0;
    document.getElementById('zoomIndicator').textContent = Math.round(zoom * 100) + '%';
    render();
}

// Auto-render when image loads
setTimeout(() => { render(); }, 100);

<?php else: ?>
// No image - auto-submit form on first load if autoLoaded
<?php if ($autoLoaded && !$outputImg): ?>
window.addEventListener('load', () => {
    setTimeout(() => {
        const form = document.querySelector('form');
        if (form && document.querySelector('button[type="submit"]').disabled === false) {
            form.submit();
        }
    }, 500);
});
<?php endif; ?>
<?php endif; ?>
</script>
</body>
</html>
