<?php
/**
 * viewer_3d.php – Orthanc-backed frame viewer with slice navigation
 */

$instanceId = trim($_GET['instance_id'] ?? '');
$studyId    = trim($_GET['study_id'] ?? '');
$instanceId = preg_replace('/[^a-fA-F0-9\-]/', '', $instanceId);
$studyId    = preg_replace('/[^a-fA-F0-9\-]/', '', $studyId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>3D Volume Viewer</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', sans-serif; background: #111; color: #eee; overflow: hidden; }
        .layout { display: grid; grid-template-columns: 300px 1fr 280px; height: 100vh; }
        .panel { padding: 22px; display: flex; flex-direction: column; gap: 18px; background: #1d1d1d; }
        .panel.left { border-right: 2px solid #6c4bcf; }
        .panel.right { border-left: 2px solid #6c4bcf; }
        h1, h2, h3 { color: #8a7be3; }
        label { display: block; margin-bottom: 8px; color: #aaa; font-size: 0.85em; text-transform: uppercase; letter-spacing: 0.05em; }
        select, input[type='range'], input[type='number'] { width: 100%; padding: 10px 12px; border-radius: 8px; border: 1px solid #333; background: #222; color: #eee; }
        input[type='range'] { accent-color: #8a7be3; }
        button { padding: 12px 16px; border: none; border-radius: 10px; background: #6c4bcf; color: white; cursor: pointer; font-size: 0.95em; transition: filter 0.2s; }
        button:hover { filter: brightness(1.1); }
        button:disabled { background: #444; cursor: not-allowed; }
        .status { padding: 12px 14px; border-radius: 10px; background: #151515; border: 1px solid #333; color: #ccc; font-size: 0.9em; }
        .status.success { border-color: #3d8a50; background: #152a16; color: #a9f5b1; }
        .status.error { border-color: #8a3d3d; background: #301919; color: #f5a5a5; }
        .viewer { position: relative; background: #000; overflow: hidden; display: flex; justify-content: center; align-items: center; }
        .viewer::before { content: ''; position: absolute; inset: 0; background: radial-gradient(circle, transparent 40%, rgba(0,0,0,0.55) 100%); pointer-events: none; }
        #dicomImage { max-width: 100%; max-height: 100%; transform-origin: center center; image-rendering: pixelated; cursor: grab; }
        #dicomImage.grabbing { cursor: grabbing; }
        .message { position: absolute; top: 16px; left: 16px; padding: 10px 14px; border-radius: 8px; background: rgba(20,20,20,0.9); color: #ccc; pointer-events: none; font-size: 0.9em; }
        .info-grid { display: grid; gap: 14px; }
        .info-card { padding: 14px 16px; border-radius: 14px; background: #141414; border: 1px solid #2f2f2f; }
        .info-card span { display: block; color: #777; font-size: 0.8em; margin-bottom: 6px; }
        .info-card strong { display: block; font-size: 1.1em; color: #ddd; }
        .slider-row { display: flex; align-items: center; gap: 12px; }
        .slider-value { min-width: 48px; text-align: right; color: #8a7be3; font-weight: 700; }
        a.button { display: inline-flex; justify-content: center; align-items: center; text-decoration: none; }
        .footer-link { color: #999; font-size: 0.85em; text-decoration: none; }
    </style>
</head>
<body>
<div class="layout">
    <div class="panel left">
        <div>
            <h2>3D Volume</h2>
            <p class="status">Use Orthanc frames for direct slice rendering.</p>
        </div>

        <div>
            <label for="modeSelect">Rendering Mode</label>
            <select id="modeSelect" disabled>
                <option value="surface">Surface</option>
                <option value="mip">MIP</option>
                <option value="volume">MPR</option>
            </select>
        </div>

        <div>
            <label for="thresholdSlider">Threshold</label>
            <div class="slider-row">
                <input type="range" id="thresholdSlider" min="0" max="1000" step="10" value="300" disabled>
                <div class="slider-value" id="thresholdVal">300</div>
            </div>
        </div>

        <div>
            <label for="spacingInput">Voxel Spacing (mm)</label>
            <input type="number" id="spacingInput" min="0.1" max="50" step="0.1" value="7.0" disabled>
        </div>

        <button id="refreshBtn" <?php echo $instanceId ? '' : 'disabled'; ?>>Refresh Frame</button>
        <div id="statusMessage" class="status">Instance ID: <?php echo $instanceId ? htmlspecialchars($instanceId) : 'None'; ?></div>
        <a href="orthanc_viewer.php<?php echo $studyId ? '?study=' . urlencode($studyId) : ''; ?>" class="button" style="margin-top: 12px; display: block;"><button type="button">← Back to 2D</button></a>
    </div>

    <div class="viewer">
        <img id="dicomImage" alt="DICOM frame" src="" />
        <div class="message" id="viewerMessage">Waiting for slice data...</div>
    </div>

    <div class="panel right">
        <div>
            <h3>Volume Information</h3>
            <div class="info-grid">
                <div class="info-card"><span>Shape</span><strong id="shapeValue">—</strong></div>
                <div class="info-card"><span>Frames</span><strong id="framesValue">—</strong></div>
                <div class="info-card"><span>Min</span><strong id="minValue">—</strong></div>
                <div class="info-card"><span>Max</span><strong id="maxValue">—</strong></div>
                <div class="info-card"><span>Spacing</span><strong id="spacingValue">—</strong></div>
                <div class="info-card"><span>Mode</span><strong id="modeValue">ORTHANC</strong></div>
            </div>
        </div>

        <div class="info-card">
            <label for="sliceSlider">📍 Slice Navigator</label>
            <input type="range" id="sliceSlider" min="0" max="0" value="0" <?php echo $instanceId ? '' : 'disabled'; ?>>
            <div class="slider-row"><span id="sliceLabel">Slice 0 / 0</span></div>
        </div>

        <div class="info-card">
            <span>Instructions</span>
            <strong>Scroll to zoom</strong>
            <strong>Drag to pan</strong>
        </div>
    </div>
</div>

<script>
const instanceId = '<?php echo $instanceId; ?>';
const hasInstance = instanceId !== '';
const dicomImage = document.getElementById('dicomImage');
const viewerMessage = document.getElementById('viewerMessage');
const sliceSlider = document.getElementById('sliceSlider');
const sliceLabel = document.getElementById('sliceLabel');
const framesValue = document.getElementById('framesValue');
const shapeValue = document.getElementById('shapeValue');
const minValue = document.getElementById('minValue');
const maxValue = document.getElementById('maxValue');
const spacingValue = document.getElementById('spacingValue');
const modeValue = document.getElementById('modeValue');
const refreshBtn = document.getElementById('refreshBtn');
const thresholdSlider = document.getElementById('thresholdSlider');
const thresholdVal = document.getElementById('thresholdVal');

let totalFrames = 0;
let imageWidth = 0;
let imageHeight = 0;
let zoom = 1.0;
let panX = 0;
let panY = 0;
let dragging = false;
let dragStartX = 0;
let dragStartY = 0;

function orthancProxyPath(path) {
    return `orthanc_proxy.php?path=${encodeURIComponent(path)}`;
}

function setMessage(text, type = 'normal') {
    viewerMessage.textContent = text;
    viewerMessage.style.color = type === 'error' ? '#f5a5a5' : '#ccc';
    viewerMessage.style.backgroundColor = type === 'error' ? 'rgba(40,0,0,0.85)' : 'rgba(20,20,20,0.85)';
}

function updateTransform() {
    dicomImage.style.transform = `translate(${panX}px, ${panY}px) scale(${zoom})`;
}

function loadFrame(index) {
    if (!hasInstance) return;
    if (index < 0) index = 0;
    if (totalFrames > 0 && index >= totalFrames) index = totalFrames - 1;
    sliceSlider.value = index;
    sliceLabel.textContent = `Slice ${index + 1} / ${totalFrames}`;

    const path = `/instances/${instanceId}/frames/${index}/rendered`;
    dicomImage.src = orthancProxyPath(path);
    setMessage(`Loading frame ${index + 1} of ${totalFrames}...`);
}

async function loadVolumeInfo() {
    if (!hasInstance) return;
    setMessage('Loading Orthanc metadata...');
    try {
        const resp = await fetch(orthancProxyPath(`/instances/${instanceId}/simplified-tags`));
        if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
        const tags = await resp.json();
        totalFrames = parseInt(tags.NumberOfFrames || '0', 10) || 0;
        const rows = parseInt(tags.Rows || '0', 10) || 0;
        const cols = parseInt(tags.Columns || '0', 10) || 0;
        const spacing = tags.PixelSpacing ? tags.PixelSpacing.split(' ')[0] : '7.0';

        framesValue.textContent = totalFrames;
        shapeValue.textContent = totalFrames > 0 ? `${totalFrames}×${rows}×${cols}` : 'Unknown';
        minValue.textContent = 'N/A';
        maxValue.textContent = 'N/A';
        spacingValue.textContent = `${spacing} mm`;
        modeValue.textContent = 'ORTHANC';

        sliceSlider.max = Math.max(totalFrames - 1, 0);
        if (totalFrames > 0) {
            loadFrame(0);
            setMessage('Frame loaded. Use the slider to change slices.');
        } else {
            setMessage('No frames found in Orthanc for this instance.', 'error');
        }
    } catch (err) {
        setMessage('Failed to load Orthanc metadata: ' + err.message, 'error');
    }
}

sliceSlider.addEventListener('input', () => {
    const idx = parseInt(sliceSlider.value, 10);
    loadFrame(idx);
});

refreshBtn.addEventListener('click', () => {
    loadFrame(parseInt(sliceSlider.value, 10));
});

dicomImage.addEventListener('load', () => {
    imageWidth = dicomImage.naturalWidth;
    imageHeight = dicomImage.naturalHeight;
    setMessage(`Frame ${parseInt(sliceSlider.value, 10)+1} loaded (${imageWidth}×${imageHeight})`);
});

dicomImage.addEventListener('error', () => {
    setMessage('Unable to load frame image from Orthanc.', 'error');
});

dicomImage.addEventListener('mousedown', (event) => {
    dragging = true;
    dragStartX = event.clientX - panX;
    dragStartY = event.clientY - panY;
    dicomImage.classList.add('grabbing');
});

window.addEventListener('mousemove', (event) => {
    if (!dragging) return;
    panX = event.clientX - dragStartX;
    panY = event.clientY - dragStartY;
    updateTransform();
});

window.addEventListener('mouseup', () => {
    dragging = false;
    dicomImage.classList.remove('grabbing');
});

document.addEventListener('wheel', (event) => {
    if (!hasInstance) return;
    if (!event.target.closest('.viewer')) return;
    event.preventDefault();
    zoom *= event.deltaY > 0 ? 0.92 : 1.08;
    zoom = Math.min(Math.max(zoom, 0.2), 5);
    updateTransform();
});

thresholdSlider.addEventListener('input', () => {
    thresholdVal.textContent = thresholdSlider.value;
});

window.addEventListener('load', () => {
    if (hasInstance) {
        loadVolumeInfo();
    } else {
        setMessage('No instance_id provided. Open this page from the Orthanc viewer.');
    }
});
</script>
</body>
</html>
<?php
/**
 * viewer_3d.php – Simple 3D Volume Viewer with slice navigation
 */

set_time_limit(600);
require_once __DIR__ . '/config.php';

$instanceId = trim($_GET['instance_id'] ?? '');
$studyId    = trim($_GET['study_id']    ?? '');
$instanceId = preg_replace('/[^a-fA-F0-9\-]/', '', $instanceId);
$studyId    = preg_replace('/[^a-fA-F0-9\-]/', '', $studyId);

$uploadDir = UPLOAD_3D_DIR;
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

$volumeInfo = null;
$errorMsg   = null;

// Process reconstruction ONLY on explicit POST submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mode']) && $instanceId !== '') {
    $mode      = in_array($_POST['mode'] ?? '', ['mip', 'surface', 'volume']) ? $_POST['mode'] : 'volume';
    $threshold = max(0, min(1000, intval($_POST['threshold'] ?? 300)));
    $spacing   = max(0.1, min(50.0, floatval($_POST['spacing']   ?? 7.0)));

    $scriptPath = __DIR__ . '/reconstruct_3d.py';
    $outDir     = realpath($uploadDir);
    
    $cmd = pythonCmd($scriptPath, [
        '--instance_id' => $instanceId,
        '--mode'        => $mode,
        '--threshold'   => (string)$threshold,
        '--spacing'     => (string)$spacing,
        '--output_dir'  => $outDir,
    ]);

    $raw = shell_exec($cmd);
    if ($raw !== null) {
        $lines = array_filter(array_map('trim', explode("\n", $raw)));
        foreach (array_reverse(array_values($lines)) as $line) {
            if (str_starts_with($line, '{')) {
                $result = json_decode($line, true);
                if ($result && ($result['success'] ?? false)) {
                    $infoFile = $result['info_file'] ?? null;
                    if ($infoFile && file_exists($infoFile)) {
                        $volumeInfo = json_decode(file_get_contents($infoFile), true);
                    }
                } else {
                    $errorMsg = $result['error'] ?? 'Reconstruction failed';
                }
                break;
            }
        }
    }
    if (!$volumeInfo) {
        $errorMsg = $errorMsg ?: 'No volume data returned from Python script';
    }
}

$volJson = $volumeInfo ? json_encode($volumeInfo, JSON_UNESCAPED_SLASHES) : 'null';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>3D Volume Viewer</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Segoe UI, sans-serif; background: #1a1a1a; color: #e0; overflow: hidden; height: 100vh; }
        
        .container {
            display: grid;
            grid-template-columns: 280px 1fr 300px;
            height: 100vh;
        }
        
        .sidebar { background: #2a2a2a; padding: 20px; border-right: 2px solid #764ba2; overflow-y: auto; }
        .sidebar h2 { color: #764ba2; font-size: 1em; margin-bottom: 20px; }
        .group { margin-bottom: 16px; }
        .group label { display: block; color: #aaa; font-size: 0.8em; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.05em; }
        .group input, .group select { width: 100%; padding: 8px; background: #333; color: #fff; border: 1px solid #555; border-radius: 4px; font-size: 0.85em; }
        .group input:focus, .group select:focus { border-color: #764ba2; }
        .btn { width: 100%; padding: 10px; background: #764ba2; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-size: 0.85em; margin-top: 12px; transition: 0.2s; }
        .btn:hover { background: #663d91; }
        .btn:disabled { background: #444; opacity: 0.5; cursor: not-allowed; }
        .alert { padding: 10px; border-radius: 4px; margin-top: 12px; font-size: 0.85em; }
        .alert-err { background: #3d1a1a; border-left: 3px solid #e74c3c; color: #f5a5a5; }
        .alert-ok { background: #1a3d1a; border-left: 3px solid #5cb85c; color: #a5f5a5; }
        
        .main { background: #000; position: relative; }
        canvas { display: block; width: 100%; height: 100%; }
        .hint { position: absolute; top: 20px; left: 20px; color: #666; font-size: 0.9em; pointer-events: none; }
        
        .sidebar-r { background: #2a2a2a; padding: 20px; border-left: 2px solid #764ba2; overflow-y: auto; }
        .sidebar-r h3 { color: #764ba2; font-size: 0.95em; margin-bottom: 16px; }
        .info { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; background: #333; padding: 12px; border-radius: 4px; font-size: 0.8em; }
        .item { display: flex; flex-direction: column; gap: 4px; }
        .label { color: #888; font-size: 0.7em; text-transform: uppercase; }
        .value { color: #764ba2; font-weight: bold; }
        .slider { margin-top: 12px; background: #333; padding: 12px; border-radius: 4px; }
        .slider input { width: 100%; }
        .slider-info { color: #aaa; font-size: 0.8em; text-align: center; margin-top: 8px; }
        
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #1a1a1a; }
        ::-webkit-scrollbar-thumb { background: #555; border-radius: 4px; }
    </style>
</head>
<body>

<div class="container">
    <div class="sidebar">
        <h2>🧊 3D Volume</h2>
        
        <form id="form" method="POST">
            <div class="group">
                <label>Rendering Mode</label>
                <select name="mode">
                    <option value="mip">MIP (Max Intensity)</option>
                    <option value="surface" selected>Surface</option>
                    <option value="volume">Multi-planar</option>
                </select>
            </div>
            
            <div class="group">
                <label>Threshold</label>
                <input type="range" name="threshold" min="0" max="1000" step="10" value="300">
            </div>
            
            <div class="group">
                <label>Voxel Spacing (mm)</label>
                <input type="number" name="spacing" min="0.1" max="50" step="0.1" value="7.0">
            </div>
            
            <button type="submit" class="btn" <?php echo $instanceId ? '' : 'disabled'; ?>>
                🔄 Regenerate Volume
            </button>
            
            <?php if ($errorMsg): ?>
                <div class="alert alert-err"><?php echo htmlspecialchars($errorMsg); ?></div>
            <?php elseif ($volumeInfo): ?>
                <div class="alert alert-ok">✅ Volume loaded</div>
            <?php endif; ?>
            
            <div style="margin-top: auto; padding-top: 12px; border-top: 1px solid #444;">
                <a href="orthanc_viewer.php" style="display: block; padding: 8px; background: #555; color: #fff; text-decoration: none; text-align: center; border-radius: 4px; margin-top: 12px;">← Back to 2D</a>
            </div>
        </form>
    </div>
    
    <div class="main">
        <canvas id="canvas"></canvas>
        <div class="hint" id="hint">Drag to rotate • Scroll to zoom</div>
    </div>
    
    <div class="sidebar-r">
        <h3>📊 Volume Information</h3>
        <div class="info">
            <div class="item"><div class="label">Shape</div><div class="value" id="info-shape">—</div></div>
            <div class="item"><div class="label">Frames</div><div class="value" id="info-frames">—</div></div>
            <div class="item"><div class="label">Min</div><div class="value" id="info-min">—</div></div>
            <div class="item"><div class="label">Max</div><div class="value" id="info-max">—</div></div>
            <div class="item"><div class="label">Spacing</div><div class="value" id="info-spacing">—</div></div>
            <div class="item"><div class="label">Mode</div><div class="value" id="info-mode">—</div></div>
        </div>
        
        <div class="slider">
            <label style="color: #aaa; font-size: 0.8em; display: block; margin-bottom: 8px;">📍 Slice Navigator</label>
            <input type="range" id="sliceSlider" min="0" max="100" value="50">
            <div class="slider-info" id="sliceInfo">Slice 50 / 100</div>
        </div>
    </div>
</div>

<script>
const volumeData = <?php echo $volJson; ?>;
const canvas = document.getElementById('canvas');
const ctx = canvas.getContext('2d');

let zoom = 1, panX = 0, panY = 0;
let isDragging = false, lastX, lastY;
let currentImg = null;

function resizeCanvas() {
    canvas.width = canvas.clientWidth;
    canvas.height = canvas.clientHeight;
    render();
}

function render() {
    ctx.fillStyle = '#000';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    
    if (!volumeData || !volumeData.voxel_data_b64) {
        ctx.fillStyle = '#666';
        ctx.font = '16px sans-serif';
        ctx.fillText('📝 Click "Regenerate Volume" to load data', 40, 100);
        return;
    }
    
    if (!currentImg) {
        ctx.fillStyle = '#555';
        ctx.font = '14px sans-serif';
        ctx.fillText('⏳ Rendering...', 40, 100);
        return;
    }
    
    ctx.save();
    ctx.translate(canvas.width / 2 + panX, canvas.height / 2 + panY);
    ctx.scale(zoom, zoom);
    ctx.translate(-currentImg.width / 2, -currentImg.height / 2);
    ctx.drawImage(currentImg, 0, 0);
    ctx.restore();
}

async function loadVoxels() {
    if (!volumeData) return;
    
    const frames = volumeData.shape[0];
    const sliceIdx = parseInt(document.getElementById('sliceSlider').value);
    
    // Fetch frame image directly from Orthanc
    const instanceId = '<?php echo htmlspecialchars($instanceId); ?>';
    const frameUrl = `/orthanc/instances/${instanceId}/frames/${sliceIdx}/rendered`;
    
    try {
        document.getElementById('hint').textContent = '⏳ Loading frame...';
        
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => {
            currentImg = img;
            document.getElementById('hint').textContent = '🖱️ Drag to rotate • Scroll to zoom';
            render();
        };
        img.onerror = () => {
            document.getElementById('hint').textContent = '❌ Failed to load frame from Orthanc';
        };
        img.src = frameUrl;
    } catch (e) {
        document.getElementById('hint').textContent = '❌ Error: ' + e.message;
    }
}

// Event listeners
window.addEventListener('resize', resizeCanvas);
canvas.addEventListener('mousedown', (e) => { isDragging = true; lastX = e.clientX; lastY = e.clientY; });
canvas.addEventListener('mousemove', (e) => {
    if (isDragging) {
        panX += e.clientX - lastX;
        panY += e.clientY - lastY;
        lastX = e.clientX;
        lastY = e.clientY;
        render();
    }
});
canvas.addEventListener('mouseup', () => isDragging = false);
canvas.addEventListener('wheel', (e) => {
    e.preventDefault();
    zoom *= (e.deltaY > 0 ? 0.9 : 1.1);
    render();
});

document.getElementById('sliceSlider').addEventListener('input', (e) => {
    const idx = parseInt(e.target.value);
    if (volumeData && volumeData.shape) {
        const frames = volumeData.shape[0];
        document.getElementById('sliceInfo').textContent = `Slice ${idx + 1} / ${frames}`;
    }
    loadVoxels();
});

window.addEventListener('load', () => {
    resizeCanvas();
    
    if (volumeData) {
        const [frames, height, width] = volumeData.shape;
        document.getElementById('info-shape').textContent = `${frames}×${height}×${width}`;
        document.getElementById('info-frames').textContent = frames;
        document.getElementById('info-min').textContent = (volumeData.min_value || 0).toFixed(1);
        document.getElementById('info-max').textContent = (volumeData.max_value || 255).toFixed(1);
        document.getElementById('info-spacing').textContent = (volumeData.spacing || 7.0).toFixed(1) + ' mm';
        document.getElementById('info-mode').textContent = (volumeData.mode || 'MPR').toUpperCase();
        
        document.getElementById('sliceSlider').max = frames - 1;
        document.getElementById('sliceSlider').value = Math.floor((frames - 1) / 2);
        
        loadVoxels();
    }
});
</script>

</body>
</html>
<?php
/**
 * viewer_3d_interactive.php – Interactive 3D Volume Viewer with Three.js
 * Features: OrbitControls, slice navigation, threshold adjustment, real-time rotation/zoom
 */

// Increase execution timeout for Python reconstruction (10 minutes)
set_time_limit(600);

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
$volumeInfo = null;
$errorMsg   = null;

// Process reconstruction ONLY on explicit POST submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mode']) && $instanceId !== '') {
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
        $infoFile   = $result['info_file']   ?? null;
        if ($infoFile && file_exists($infoFile)) {
            $volumeInfo = json_decode(file_get_contents($infoFile), true);
        }
    } else {
        $errorMsg = $result['error'] ?? 'Unknown error. Check that Python and dependencies are installed.';
        if ($raw && !$result) {
            $errorMsg .= ' Raw output: ' . htmlspecialchars(substr($raw, 0, 500));
        }
    }
}

// Convert volumeInfo to JSON for JavaScript
$volumeInfoJson = $volumeInfo ? json_encode($volumeInfo, JSON_UNESCAPED_SLASHES) : 'null';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>3D Volume Viewer – Interactive</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #1a1a1a;
            color: #e0e0e0;
            overscroll-behavior: none;
            overflow: hidden;
        }

        /* ── Layout ── */
        .page-wrapper {
            display: grid;
            grid-template-columns: 280px 1fr 300px;
            height: 100vh;
        }

        /* ── Sidebar Left ── */
        .sidebar-left {
            background: #2a2a2a;
            padding: 20px 16px;
            border-right: 2px solid #764ba2;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .sidebar-left h2 {
            color: #764ba2;
            font-size: 1em;
            margin-bottom: 8px;
        }

        .form-group {
            margin-bottom: 14px;
        }

        .form-group label {
            display: block;
            color: #aaa;
            font-size: 0.8em;
            margin-bottom: 4px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .form-group select,
        .form-group input[type="number"],
        .form-group input[type="text"],
        .form-group input[type="range"] {
            width: 100%;
            padding: 8px;
            background: #333;
            color: white;
            border: 1px solid #555;
            border-radius: 4px;
            font-size: 0.85em;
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
            gap: 8px;
        }

        .slider-row input[type="range"] {
            flex: 1;
        }

        .slider-val {
            color: #764ba2;
            font-weight: bold;
            font-size: 0.85em;
            min-width: 40px;
            text-align: right;
        }

        .btn {
            display: inline-block;
            padding: 8px 12px;
            background: #764ba2;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.85em;
            transition: background 0.2s;
            width: 100%;
            text-align: center;
        }

        .btn:hover { background: #663d91; }
        .btn-secondary { background: #555; }
        .btn-secondary:hover { background: #666; }
        .btn:disabled { background: #444; cursor: not-allowed; opacity: 0.5; }

        .instance-badge {
            background: #333;
            border-radius: 4px;
            padding: 8px;
            margin-bottom: 12px;
            font-size: 0.8em;
        }

        .instance-badge .label {
            color: #888;
            font-size: 0.7em;
            text-transform: uppercase;
        }

        .instance-badge .val {
            color: #ccc;
            word-break: break-all;
            margin-top: 4px;
            font-family: monospace;
        }

        /* ── Main Canvas Area ── */
        .main-canvas {
            position: relative;
            background: #000;
            overflow: hidden;
        }

        #canvas3d {
            display: block;
            width: 100%;
            height: 100%;
        }

        .canvas-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            pointer-events: none;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 16px;
        }

        .controls-hint {
            color: #666;
            font-size: 0.75em;
            text-align: center;
        }

        .status-message {
            background: rgba(0,0,0,0.7);
            padding: 12px 16px;
            border-radius: 4px;
            text-align: center;
            color: #ccc;
        }

        .status-message.loading { color: #764ba2; }
        .status-message.error { color: #e74c3c; }
        .status-message.success { color: #5cb85c; }

        /* ── Sidebar Right (Slice Navigation) ── */
        .sidebar-right {
            background: #2a2a2a;
            padding: 20px 16px;
            border-left: 2px solid #764ba2;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .sidebar-right h3 {
            color: #764ba2;
            font-size: 0.95em;
            margin-bottom: 8px;
        }

        .slice-controls {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .slice-view {
            display: flex;
            gap: 8px;
            margin-bottom: 8px;
        }

        .slice-view button {
            flex: 1;
            padding: 8px;
            background: #333;
            color: #ccc;
            border: 1px solid #555;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.75em;
            text-transform: uppercase;
            transition: all 0.2s;
        }

        .slice-view button:hover { background: #444; }
        .slice-view button.active { background: #764ba2; color: white; }

        .slice-slider {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .slice-info {
            background: #333;
            padding: 8px;
            border-radius: 4px;
            font-size: 0.8em;
            color: #aaa;
        }

        .volume-info {
            background: #333;
            padding: 12px;
            border-radius: 4px;
            font-size: 0.8em;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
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
        }

        .info-item .val {
            color: #764ba2;
            font-weight: bold;
        }

        /* ── Alerts ── */
        .alert {
            padding: 12px;
            border-radius: 4px;
            margin: 8px 0;
            font-size: 0.85em;
            line-height: 1.5;
        }

        .alert-error {
            background: #3d1a1a;
            border-left: 3px solid #e74c3c;
            color: #f5a5a5;
        }

        .alert-success {
            background: #1a3d1a;
            border-left: 3px solid #5cb85c;
            color: #a5f5a5;
        }

        /* ── Scrollbars ── */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: #1a1a1a;
        }

        ::-webkit-scrollbar-thumb {
            background: #555;
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #764ba2;
        }
    </style>
</head>
<body>
<div class="page-wrapper">
    <!-- ── Left Sidebar: Controls ── -->
    <div class="sidebar-left">
        <h2>🧊 Volume</h2>

        <?php if ($instanceId): ?>
        <div class="instance-badge">
            <div class="label">Instance ID</div>
            <div class="val"><?php echo htmlspecialchars(substr($instanceId, 0, 16)); ?>...</div>
        </div>
        <?php endif; ?>

        <form id="controlsForm" method="POST" action="?instance_id=<?php echo urlencode($instanceId); ?>&study_id=<?php echo urlencode($studyId); ?>">
            <!-- Note: instance_id and study_id come from query params, not form -->>

            <div class="form-group">
                <label for="mode">Mode</label>
                <select name="mode" id="mode">
                    <option value="mip">MIP</option>
                    <option value="surface" selected>Surface</option>
                    <option value="volume">Volume</option>
                </select>
            </div>

            <div class="form-group">
                <label>Threshold</label>
                <div class="slider-row">
                    <input type="range" name="threshold" id="thresholdSlider" min="0" max="1000" step="10" value="300">
                    <span class="slider-val" id="thresholdVal">300</span>
                </div>
            </div>

            <div class="form-group">
                <label for="spacing">Voxel Spacing (mm)</label>
                <input type="number" name="spacing" id="spacing" min="0.1" max="50" step="0.1" value="7.0">
            </div>

            <button type="submit" class="btn" <?php echo $instanceId ? '' : 'disabled'; ?>>
                🔄 Regenerate
            </button>
        </form>

        <?php if ($errorMsg): ?>
        <div class="alert alert-error">
            <strong>Error:</strong> <?php echo htmlspecialchars($errorMsg); ?>
        </div>
        <?php elseif ($volumeInfo): ?>
        <div class="alert alert-success">
            ✅ Volume loaded successfully
        </div>
        <?php endif; ?>

        <div style="margin-top: auto; padding-top: 12px; border-top: 1px solid #444;">
            <a href="orthanc_viewer.php<?php echo $studyId ? '?study=' . urlencode($studyId) : ''; ?>"
               class="btn btn-secondary">← Back to 2D</a>
        </div>
    </div>

    <!-- ── Canvas Area ── -->
    <div class="main-canvas">
        <canvas id="canvas3d"></canvas>
        <div class="canvas-overlay">
            <div class="controls-hint" id="statusMsg" style="text-align: left; color: #888; font-size: 0.75em;">
                <div style="margin-bottom: 20px;">
                    <strong>Controls:</strong><br>
                    🖱️ Drag to rotate<br>
                    Scroll to zoom<br>
                    Right click to pan
                </div>
            </div>
            <div id="loadingMsg" class="status-message loading" style="display:none;">
                ⏳ Loading volume data...
            </div>
        </div>
    </div>

    <!-- ── Right Sidebar: Slice Navigation ── -->
    <div class="sidebar-right">
        <h3>📊 Slice Navigator</h3>

        <div class="slice-view" id="sliceViewButtons">
            <button class="slice-view-btn active" data-plane="axial">Axial</button>
            <button class="slice-view-btn" data-plane="coronal">Coronal</button>
            <button class="slice-view-btn" data-plane="sagittal">Sagittal</button>
        </div>

        <div class="slice-controls">
            <label style="color: #aaa; font-size: 0.8em;">Current Slice</label>
            <div class="slider-row">
                <input type="range" id="sliceSlider" min="0" max="100" value="50" style="flex:1;">
                <span class="slider-val" id="sliceLabel">50/100</span>
            </div>
            <div class="slice-info" id="sliceInfo">Slice 50 of 100</div>
        </div>

        <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #444;">
            <h3 style="margin-bottom: 8px;">📈 Volume Info</h3>
            <div class="volume-info" id="volumeInfoPanel">
                <div class="info-item">
                    <span class="label">Shape</span>
                    <span class="val" id="infoShape">—</span>
                </div>
                <div class="info-item">
                    <span class="label">Frames</span>
                    <span class="val" id="infoFrames">—</span>
                </div>
                <div class="info-item">
                    <span class="label">Min Value</span>
                    <span class="val" id="infoMin">—</span>
                </div>
                <div class="info-item">
                    <span class="label">Max Value</span>
                    <span class="val" id="infoMax">—</span>
                </div>
                <div class="info-item">
                    <span class="label">Spacing</span>
                    <span class="val" id="infoSpacing">—</span>
                </div>
                <div class="info-item">
                    <span class="label">Mode</span>
                    <span class="val" id="infoMode">—</span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// ── Global state ────────────────────────────────────────────────────────
const volumeData = <?php echo $volumeInfoJson; ?>;

let scene, camera, renderer, controls;
let volumeMesh = null;
let currentPlane = 'axial';
let currentSliceIndex = 0;

// ── Initialize Three.js scene ──────────────────────────────────────────
function initThreeJS() {
    const canvas = document.getElementById('canvas3d');
    
    scene = new THREE.Scene();
    scene.background = new THREE.Color(0x000000);

    camera = new THREE.PerspectiveCamera(
        75,
        canvas.clientWidth / canvas.clientHeight,
        0.1,
        10000
    );
    camera.position.set(0, 0, 150);

    renderer = new THREE.WebGLRenderer({ canvas, antialias: true });
    renderer.setSize(canvas.clientWidth, canvas.clientHeight);
    renderer.setPixelRatio(window.devicePixelRatio);

    // ── Orbit Controls ──
    controls = new THREE.OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.05;
    controls.autoRotate = false;

    // ── Lighting ──
    const light1 = new THREE.DirectionalLight(0xffffff, 0.8);
    light1.position.set(100, 100, 100);
    scene.add(light1);

    const light2 = new THREE.DirectionalLight(0xffffff, 0.4);
    light2.position.set(-100, -100, -50);
    scene.add(light2);

    const ambientLight = new THREE.AmbientLight(0xffffff, 0.4);
    scene.add(ambientLight);

    // ── Event listeners ──
    window.addEventListener('resize', onWindowResize);
    
    // ── Render loop ──
    animate();
}

function animate() {
    requestAnimationFrame(animate);
    controls.update();
    renderer.render(scene, camera);
}

function onWindowResize() {
    const canvas = document.getElementById('canvas3d');
    const width = canvas.clientWidth;
    const height = canvas.clientHeight;
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
    renderer.setSize(width, height);
}

// ── Load and visualize volume ────────────────────────────────────────
function loadVolume() {
    if (!volumeData || !volumeData.voxel_data_b64) {
        const msg = document.getElementById('statusMsg');
        msg.textContent = 'Volume data too large or unavailable. Showing reconstruction image.';
        msg.style.color = '#e74c3c';
        return;
    }

    document.getElementById('loadingMsg').style.display = 'block';

    // Decode Base64 voxel data
    const binaryString = atob(volumeData.voxel_data_b64);
    const bytes = new ArrayBuffer(binaryString.length);
    const view = new Uint8Array(bytes);
    for (let i = 0; i < binaryString.length; i++) {
        view[i] = binaryString.charCodeAt(i);
    }
    const voxels = view;
    const [frames, height, width] = volumeData.shape;

    // ── Update UI info ──
    document.getElementById('infoShape').textContent = `${frames}×${height}×${width}`;
    document.getElementById('infoFrames').textContent = frames;
    document.getElementById('infoMin').textContent = volumeData.min_value.toFixed(1);
    document.getElementById('infoMax').textContent = volumeData.max_value.toFixed(1);
    document.getElementById('infoSpacing').textContent = (volumeData.spacing || 7.0).toFixed(1) + ' mm';
    document.getElementById('infoMode').textContent = (volumeData.mode || 'MPR').toUpperCase();

    // ── Update slice slider ──
    document.getElementById('sliceSlider').max = frames - 1;
    document.getElementById('sliceSlider').value = Math.floor((frames - 1) / 2);
    currentSliceIndex = Math.floor((frames - 1) / 2);

    // ── Create 2D slice texture and display ──
    const sliceData = extractSlice(voxels, currentSliceIndex, currentPlane, frames, height, width);
    createVolumeVisualization(sliceData, width, height, frames);

    document.getElementById('loadingMsg').style.display = 'none';
    document.getElementById('statusMsg').textContent = '✅ Volume ready. Use mouse to interact.';
    document.getElementById('statusMsg').style.color = '#5cb85c';

    updateSliceLabel(frames);
}

// ── Extract a 2D slice from 3D volume ──────────────────────────────────
function extractSlice(voxels, sliceIdx, plane, frames, height, width) {
    let sliceData = [];
    
    if (plane === 'axial') {
        // Horizontal slice at frame sliceIdx
        const offset = sliceIdx * height * width;
        for (let y = 0; y < height; y++) {
            sliceData[y] = [];
            for (let x = 0; x < width; x++) {
                sliceData[y][x] = voxels[offset + y * width + x] || 0;
            }
        }
    } else if (plane === 'coronal') {
        // Vertical slice along height at row sliceIdx
        for (let f = 0; f < frames; f++) {
            sliceData[f] = [];
            const frameOffset = f * height * width;
            for (let x = 0; x < width; x++) {
                sliceData[f][x] = voxels[frameOffset + sliceIdx * width + x] || 0;
            }
        }
    } else if (plane === 'sagittal') {
        // Vertical slice along width at column sliceIdx
        for (let f = 0; f < frames; f++) {
            sliceData[f] = [];
            const frameOffset = f * height * width;
            for (let y = 0; y < height; y++) {
                sliceData[f][y] = voxels[frameOffset + y * width + sliceIdx] || 0;
            }
        }
    }
    
    return sliceData;
}

// ── Create plane geometry with slice texture ──────────────────────────
function createVolumeVisualization(sliceData, width, height, frames) {
    // Remove old mesh
    if (volumeMesh) {
        scene.remove(volumeMesh);
        volumeMesh.geometry.dispose();
        volumeMesh.material.dispose();
    }

    // Convert slice data to canvas texture
    const canvas = document.createElement('canvas');
    canvas.width = currentPlane === 'axial' ? width : width;
    canvas.height = currentPlane === 'axial' ? height : frames;

    const ctx = canvas.getContext('2d');
    const imageData = ctx.createImageData(canvas.width, canvas.height);
    const data = imageData.data;

    let pixelIdx = 0;
    for (let y = 0; y < canvas.height; y++) {
        for (let x = 0; x < canvas.width; x++) {
            let value = 0;
            
            if (currentPlane === 'axial' && sliceData[y]) {
                value = sliceData[y][x] || 0;
            } else if (currentPlane === 'coronal' && sliceData[y]) {
                value = sliceData[y][x] || 0;
            } else if (currentPlane === 'sagittal' && sliceData[y]) {
                value = sliceData[y][x] || 0;
            }

            data[pixelIdx + 0] = value;  // R
            data[pixelIdx + 1] = value;  // G
            data[pixelIdx + 2] = value;  // B
            data[pixelIdx + 3] = 255;    // A
            pixelIdx += 4;
        }
    }

    ctx.putImageData(imageData, 0, 0);

    // Create texture from canvas
    const texture = new THREE.CanvasTexture(canvas);
    const geometry = new THREE.PlaneGeometry(canvas.width / 2, canvas.height / 2);
    const material = new THREE.MeshBasicMaterial({ map: texture });

    volumeMesh = new THREE.Mesh(geometry, material);
    scene.add(volumeMesh);

    // Fit camera to mesh
    const boundingBox = new THREE.Box3().setFromObject(volumeMesh);
    const size = boundingBox.getSize(new THREE.Vector3());
    const maxDim = Math.max(size.x, size.y, size.z);
    const fov = camera.fov * (Math.PI / 180);
    let cameraZ = maxDim / 2 / Math.tan(fov / 2);

    camera.position.z = cameraZ * 1.5;
    controls.target.copy(boundingBox.getCenter(new THREE.Vector3()));
    controls.update();
}

// ── Update slice label ──
function updateSliceLabel(frames) {
    const idx = parseInt(document.getElementById('sliceSlider').value);
    document.getElementById('sliceLabel').textContent = `${idx + 1}/${frames}`;
    document.getElementById('sliceInfo').textContent = `${currentPlane[0].toUpperCase() + currentPlane.slice(1)} slice ${idx + 1} of ${frames}`;
    currentSliceIndex = idx;
}

// ── Event listeners ──────────────────────────────────────────────────
document.getElementById('thresholdSlider').addEventListener('input', (e) => {
    document.getElementById('thresholdVal').textContent = e.target.value;
});

document.getElementById('sliceSlider').addEventListener('input', (e) => {
    if (volumeData) {
        const frames = volumeData.shape[0];
        updateSliceLabel(frames);
        
        const sliceData = extractSlice(
            volumeData.voxel_data,
            currentSliceIndex,
            currentPlane,
            ...volumeData.shape
        );
        createVolumeVisualization(sliceData, volumeData.shape[2], volumeData.shape[1], frames);
    }
});

document.querySelectorAll('.slice-view-btn').forEach(btn => {
    btn.addEventListener('click', (e) => {
        document.querySelectorAll('.slice-view-btn').forEach(b => b.classList.remove('active'));
        e.target.classList.add('active');
        currentPlane = e.target.dataset.plane;
        
        if (volumeData) {
            const frames = volumeData.shape[0];
            document.getElementById('sliceSlider').value = 0;
            updateSliceLabel(frames);
            
            const sliceData = extractSlice(
                volumeData.voxel_data,
                currentSliceIndex,
                currentPlane,
                ...volumeData.shape
            );
            createVolumeVisualization(sliceData, volumeData.shape[2], volumeData.shape[1], frames);
        }
    });
});

// ── Form submission ──
document.getElementById('controlsForm').addEventListener('submit', (e) => {
    // Allow normal form submission - no preventDefault needed
    document.getElementById('loadingMsg').style.display = 'block';
    document.getElementById('statusMsg').textContent = 'Generating volume... Please wait.';
});

// ── Initialize on load ──
window.addEventListener('load', () => {
    initThreeJS();
    if (volumeData) {
        setTimeout(loadVolume, 100);
    } else {
        document.getElementById('statusMsg').textContent = 'Click "Regenerate" on the left to load a volume.';
        document.getElementById('statusMsg').style.color = '#888';
    }
});
</script>
</body>
</html>
