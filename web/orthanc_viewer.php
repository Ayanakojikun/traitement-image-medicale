<?php
/**
 * Orthanc DICOM Study Viewer
 * Displays all series/instances for a given study from Orthanc REST API
 */

require_once 'orthanc.php';

$studyId = $_GET['study'] ?? null;

// If no study given, try to load the first available study from Orthanc
if (!$studyId || $studyId === 'null') {
    $ch = curl_init('http://localhost:8042/studies');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    $studies = json_decode(curl_exec($ch), true) ?? [];
    curl_close($ch);
    if (!empty($studies)) {
        $studyId = $studies[0];
        header("Location: orthanc_viewer.php?study=$studyId");
        exit;
    }
    die('<div style="font-family:sans-serif;padding:40px;color:#721c24;background:#f8d7da;border-radius:8px;margin:40px auto;max-width:500px;">
        <h2>No studies found in Orthanc</h2>
        <p>Please upload DICOM files first.</p>
        <a href="index.php" style="color:#667eea;">← Back to Dashboard</a>
    </div>');
}

// Fetch study details
$studyRes = orthanc("/studies/$studyId");
if ($studyRes['code'] !== 200) {
    // Try finding the study by listing all
    $ch = curl_init('http://localhost:8042/studies');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    $studies = json_decode(curl_exec($ch), true) ?? [];
    curl_close($ch);
    if (!empty($studies)) {
        header("Location: orthanc_viewer.php?study=" . $studies[0]);
        exit;
    }
    die('<div style="font-family:sans-serif;padding:40px;color:#721c24;background:#f8d7da;border-radius:8px;margin:40px auto;max-width:500px;">
        <h2>Study not found in Orthanc</h2>
        <p>Study ID: <code>' . htmlspecialchars($studyId) . '</code></p>
        <a href="index.php" style="color:#667eea;">← Back to Dashboard</a>
    </div>');
}
$study = $studyRes['data'];

// Patient / study metadata
$patientMain  = $study['PatientMainDicomTags'] ?? [];
$studyMain    = $study['MainDicomTags'] ?? [];
$patientName  = $patientMain['PatientName']  ?? 'Unknown';
$patientId    = $patientMain['PatientID']    ?? '—';
$studyDate    = $studyMain['StudyDate']      ?? '—';
$studyDesc    = $studyMain['StudyDescription'] ?? '';

// Fetch all series for this study
$seriesIds = $study['Series'] ?? [];
$allSeries = [];
foreach ($seriesIds as $sid) {
    $sr = orthanc("/series/$sid");
    if ($sr['code'] === 200) {
        $s    = $sr['data'];
        $tags = $s['MainDicomTags'] ?? [];
        $instanceIds = $s['Instances'] ?? [];

        // For each instance, fetch its frame count
        $instancesWithFrames = [];
        foreach ($instanceIds as $iid) {
            $itags  = orthanc("/instances/$iid/simplified-tags")['data'] ?? [];
            $frames = intval($itags['NumberOfFrames'] ?? 1);
            $instancesWithFrames[] = [
                'id'     => $iid,
                'frames' => $frames,
            ];
        }

        $allSeries[] = [
            'id'          => $sid,
            'description' => $tags['SeriesDescription'] ?? ('Series ' . ($tags['SeriesNumber'] ?? '?')),
            'modality'    => $tags['Modality'] ?? '?',
            'number'      => intval($tags['SeriesNumber'] ?? 0),
            'instances'   => $instancesWithFrames,
        ];
    }
}
usort($allSeries, fn($a, $b) => $a['number'] - $b['number']);

// Default modality for display
$modality = !empty($allSeries) ? $allSeries[0]['modality'] : '?';

// First instance ID (used for 3D analysis link)
$firstInstanceId = !empty($allSeries[0]['instances'][0]['id']) ? $allSeries[0]['instances'][0]['id'] : '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orthanc Viewer – <?php echo htmlspecialchars($patientName); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #1a1a1a;
            color: white;
            overflow: hidden;
        }

        /* ── Layout ── */
        .viewer-container {
            display: grid;
            grid-template-columns: 280px 1fr 280px;
            height: 100vh;
        }

        .sidebar {
            background: #2a2a2a;
            padding: 20px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 0;
        }

        .sidebar h2 {
            color: #667eea;
            margin-bottom: 20px;
            font-size: 1.1em;
        }

        /* ── Metadata items ── */
        .metadata-item {
            margin-bottom: 12px;
            padding: 10px;
            background: #333;
            border-radius: 5px;
        }

        .metadata-item label {
            display: block;
            color: #999;
            font-size: 0.8em;
            margin-bottom: 4px;
        }

        .metadata-item .value {
            color: white;
            font-weight: 500;
            font-size: 0.95em;
            word-break: break-all;
        }

        /* ── Main viewer ── */
        .viewer-main {
            display: flex;
            flex-direction: column;
            background: #000;
            overflow: hidden;
        }

        .toolbar {
            background: #2a2a2a;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 2px solid #667eea;
            flex-shrink: 0;
        }

        .toolbar h1 {
            color: #667eea;
            font-size: 1.1em;
            flex: 1;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* ── Series selector ── */
        .series-bar {
            background: #222;
            padding: 8px 12px;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            border-bottom: 1px solid #444;
            flex-shrink: 0;
        }

        .series-btn {
            padding: 6px 14px;
            background: #444;
            color: #ccc;
            border: 2px solid transparent;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.82em;
            transition: all 0.2s;
        }

        .series-btn:hover { background: #555; color: white; }

        .series-btn.active {
            background: #667eea;
            color: white;
            border-color: #8899ff;
        }

        /* ── Canvas area ── */
        .canvas-container {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            background: #000;
        }

        #imageCanvas {
            cursor: move;
            image-rendering: pixelated;
            display: block;
        }

        .zoom-indicator {
            position: absolute;
            top: 14px;
            left: 14px;
            background: rgba(0,0,0,0.7);
            padding: 6px 12px;
            border-radius: 5px;
            font-size: 1em;
            font-weight: bold;
            pointer-events: none;
        }

        .slice-info {
            position: absolute;
            top: 14px;
            right: 14px;
            background: rgba(0,0,0,0.7);
            padding: 6px 12px;
            border-radius: 5px;
            font-size: 0.9em;
            pointer-events: none;
        }

        /* ── Slice navigator ── */
        .slice-nav {
            background: #1e1e1e;
            padding: 10px 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-top: 1px solid #444;
            flex-shrink: 0;
        }

        .nav-btn {
            padding: 6px 16px;
            background: #444;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9em;
            transition: background 0.2s;
        }

        .nav-btn:hover { background: #667eea; }
        .nav-btn:disabled { background: #333; color: #666; cursor: default; }

        #sliceSlider {
            flex: 1;
        }

        .slice-label {
            color: #aaa;
            font-size: 0.85em;
            white-space: nowrap;
            min-width: 80px;
            text-align: center;
        }

        /* ── Buttons ── */
        .btn {
            padding: 7px 16px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.85em;
            transition: all 0.2s;
            white-space: nowrap;
        }

        .btn:hover { background: #5568d3; }

        .btn-secondary { background: #555; }
        .btn-secondary:hover { background: #666; }

        /* ── Controls panel ── */
        .control-group {
            margin-bottom: 22px;
        }

        .control-group h3 {
            color: #667eea;
            margin-bottom: 12px;
            font-size: 0.95em;
        }

        .slider-container {
            margin-bottom: 14px;
        }

        .slider-container label {
            display: block;
            margin-bottom: 6px;
            color: #ccc;
            font-size: 0.85em;
        }

        .slider-value {
            float: right;
            color: #667eea;
            font-weight: bold;
        }

        input[type="range"] {
            width: 100%;
            height: 6px;
            border-radius: 3px;
            background: #444;
            outline: none;
            -webkit-appearance: none;
        }

        input[type="range"]::-webkit-slider-thumb {
            -webkit-appearance: none;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #667eea;
            cursor: pointer;
        }

        input[type="range"]::-moz-range-thumb {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #667eea;
            cursor: pointer;
            border: none;
        }

        .zoom-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-top: 8px;
        }

        .zoom-btn {
            padding: 10px;
            background: #444;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1em;
            transition: background 0.2s;
        }

        .zoom-btn:hover { background: #667eea; }

        .info-box {
            background: #333;
            padding: 12px;
            border-radius: 5px;
            margin-top: auto;
        }

        .info-box h4 { color: #667eea; margin-bottom: 8px; font-size: 0.9em; }
        .info-box p  { color: #ccc; font-size: 0.8em; line-height: 1.7; }

        /* Loading overlay */
        #loadingOverlay {
            position: absolute;
            inset: 0;
            background: rgba(0,0,0,0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1em;
            color: #667eea;
            pointer-events: none;
            z-index: 10;
        }

        #loadingOverlay.hidden { display: none; }

        /* Contrast tabs */
        .contrast-tab {
            flex: 1;
            padding: 8px 6px;
            background: #444;
            color: #ccc;
            border: 2px solid transparent;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.78em;
            transition: all 0.25s;
            text-align: center;
        }
        .contrast-tab:hover { background: #555; color: white; }
        .contrast-tab.active {
            background: #667eea;
            color: white;
            border-color: #8899ff;
        }

        /* Contrast description */
        .contrast-desc {
            color: #aaa;
            font-size: 0.8em;
            line-height: 1.5;
            margin-bottom: 14px;
            padding: 10px;
            background: #333;
            border-radius: 6px;
            border-left: 3px solid #667eea;
        }

        /* Active contrast indicator overlay */
        #contrastBadge {
            position: absolute;
            bottom: 20px;
            left: 20px;
            background: rgba(102,126,234,0.85);
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: bold;
            pointer-events: none;
        }

        .preset-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-top: 8px;
        }

        .preset-btn {
            padding: 8px;
            background: #444;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.8em;
            transition: background 0.2s;
        }

        .preset-btn:hover { background: #667eea; }
    </style>
</head>
<body>
<div class="viewer-container">

    <!-- ── Left Sidebar: Patient Metadata ── -->
    <div class="sidebar">
        <h2>📋 Patient Info</h2>

        <div class="metadata-item">
            <label>Patient Name</label>
            <div class="value"><?php echo htmlspecialchars($patientName); ?></div>
        </div>

        <div class="metadata-item">
            <label>Patient ID</label>
            <div class="value"><?php echo htmlspecialchars($patientId); ?></div>
        </div>

        <div class="metadata-item">
            <label>Study Date</label>
            <div class="value"><?php echo htmlspecialchars($studyDate); ?></div>
        </div>

        <div class="metadata-item">
            <label>Modality</label>
            <div class="value" id="modalityDisplay"><?php echo htmlspecialchars($modality); ?></div>
        </div>

        <?php if ($studyDesc): ?>
        <div class="metadata-item">
            <label>Study Description</label>
            <div class="value"><?php echo htmlspecialchars($studyDesc); ?></div>
        </div>
        <?php endif; ?>

        <div class="metadata-item">
            <label>Series Count</label>
            <div class="value"><?php echo count($allSeries); ?></div>
        </div>

        <div class="metadata-item">
            <label>Current Series</label>
            <div class="value" id="currentSeriesDesc">—</div>
        </div>

        <div class="metadata-item">
            <label>Instance Count</label>
            <div class="value" id="instanceCount">—</div>
        </div>

        <div class="info-box" style="margin-top: 16px;">
            <h4>💡 Tips</h4>
            <p>
                • Mouse wheel: zoom<br>
                • Click + drag: pan<br>
                • Prev/Next or slider: scroll slices<br>
                • Brightness/Contrast: CSS filter
            </p>
        </div>
    </div>

    <!-- ── Center: Main Viewer ── -->
    <div class="viewer-main">
        <div class="toolbar">
            <h1>🔬 Orthanc DICOM Viewer</h1>
            <button class="btn btn-secondary" onclick="resetView()">Reset View</button>
            <?php if ($firstInstanceId): ?>
            <a href="viewer_3d.php?instance_id=<?php echo urlencode($firstInstanceId); ?>&study_id=<?php echo urlencode($studyId); ?>"
               class="btn" style="background:#764ba2;" id="btn3dvol">🧊 3D Volume</a>
            <a href="analysis_3d.php?instance_id=<?php echo urlencode($firstInstanceId); ?>&study_id=<?php echo urlencode($studyId); ?>"
               class="btn" style="background:#28a745;" id="btn3d">📊 3D Analysis</a>
            <?php endif; ?>
            <a href="orthanc_sync.php" class="btn btn-secondary">← Back</a>
        </div>

        <!-- Series selector -->
        <div class="series-bar" id="seriesBar">
            <?php foreach ($allSeries as $i => $s): ?>
            <button
                class="series-btn<?php echo $i === 0 ? ' active' : ''; ?>"
                data-series-index="<?php echo $i; ?>"
                onclick="selectSeries(<?php echo $i; ?>)"
            >
                <?php echo htmlspecialchars($s['modality'] . ' – ' . $s['description']); ?>
            </button>
            <?php endforeach; ?>
        </div>

        <!-- Canvas -->
        <div class="canvas-container" id="canvasContainer">
            <div id="loadingOverlay">Loading…</div>
            <div class="zoom-indicator" id="zoomIndicator">100%</div>
            <div class="slice-info" id="sliceInfo">—</div>
            <div id="contrastBadge" style="position:absolute;bottom:20px;left:20px;background:rgba(102,126,234,0.85);padding:8px 14px;border-radius:20px;font-size:0.85em;font-weight:bold;pointer-events:none;">🔬 Contraste Tissulaire</div>
            <canvas id="imageCanvas"></canvas>
        </div>

        <!-- Slice navigator -->
        <div class="slice-nav">
            <button class="nav-btn" id="btnPrev" onclick="prevSlice()">◀ Prev</button>
            <input type="range" id="sliceSlider" min="0" max="0" value="0" oninput="goToSlice(parseInt(this.value))">
            <button class="nav-btn" id="btnNext" onclick="nextSlice()">Next ▶</button>
            <span class="slice-label" id="sliceLabel">0 / 0</span>
        </div>
    </div>

    <!-- ── Right Sidebar: Controls ── -->
    <div class="sidebar">
        <h2>🎛️ Image Controls</h2>

        <!-- Zoom -->
        <div class="control-group">
            <h3>🔍 Zoom</h3>
            <div class="slider-container">
                <label>
                    Zoom Level
                    <span class="slider-value" id="zoomValue">100%</span>
                </label>
                <input type="range" id="zoomSlider" min="10" max="500" value="100" step="10"
                       oninput="setZoom(this.value / 100)">
            </div>
            <div class="zoom-buttons">
                <button class="zoom-btn" onclick="zoomIn()">➕ Zoom In</button>
                <button class="zoom-btn" onclick="zoomOut()">➖ Zoom Out</button>
                <button class="zoom-btn" onclick="fitToScreen()">📐 Fit Screen</button>
                <button class="zoom-btn" onclick="actualSize()">1️⃣:1️⃣ Actual Size</button>
            </div>
        </div>

        <!-- Brightness & Contrast -->
        <div class="control-group">
            <h3>🌓 Brightness & Contrast</h3>
            <div class="slider-container">
                <label>
                    Brightness
                    <span class="slider-value" id="brightnessValue">0</span>
                </label>
                <input type="range" id="brightnessSlider" min="-100" max="100" value="0" step="1"
                       oninput="updateFilter()">
            </div>
            <div class="slider-container">
                <label>
                    Contrast
                    <span class="slider-value" id="contrastValue">100%</span>
                </label>
                <input type="range" id="contrastSlider" min="0" max="300" value="100" step="5"
                       oninput="updateFilter()">
            </div>
            <div class="slider-container">
                <label>
                    Window Center
                    <span class="slider-value" id="windowCenterValue">128</span>
                </label>
                <input type="range" id="windowCenterSlider" min="0" max="500" value="128" step="1"
                       oninput="updateFilter()">
            </div>
            <div class="slider-container">
                <label>
                    Window Width
                    <span class="slider-value" id="windowWidthValue">256</span>
                </label>
                <input type="range" id="windowWidthSlider" min="1" max="2000" value="256" step="10"
                       oninput="updateFilter()">
            </div>
        </div>

        <!-- Contrast Type Selector -->
        <div class="control-group">
            <h3>🎨 Type de Contraste</h3>

            <!-- Tab buttons -->
            <div style="display:flex; gap:6px; margin-bottom:12px; flex-wrap:wrap;">
                <button class="contrast-tab active" id="tab-intrinsic" onclick="switchContrastTab('intrinsic')">🔬 Tissulaire</button>
                <button class="contrast-tab" id="tab-exo-iode"  onclick="switchContrastTab('exo-iode')">💉 PCI (Iodé)</button>
                <button class="contrast-tab" id="tab-exo-gado"  onclick="switchContrastTab('exo-gado')">🧲 PCG (Gadolinium)</button>
            </div>

            <!-- ── INTRINSIC / TISSULAIRE ── -->
            <div id="panel-intrinsic" class="contrast-panel">
                <p class="contrast-desc">Contraste naturel basé sur les propriétés physiques des tissus (densité, T1/T2 en IRM, absorption X en TDM).</p>

                <div class="slider-container">
                    <label>Pondération IRM <span class="slider-value" id="mriWeightingValue">T1</span></label>
                    <select id="mriWeightingSelect" onchange="applyMRIWeighting(this.value)"
                        style="width:100%;padding:8px;background:#333;color:white;border:1px solid #555;border-radius:5px;margin-top:4px;">
                        <option value="T1">T1 – Tissu graisseux brillant</option>
                        <option value="T2">T2 – Liquides brillants</option>
                        <option value="DP">Densité de Protons (DP/Rho)</option>
                    </select>
                </div>

                <div class="slider-container">
                    <label>Densité tissulaire (TDM) <span class="slider-value" id="tissueDensityValue">0 UH</span></label>
                    <input type="range" id="tissueDensitySlider" min="-1000" max="3000" value="0" step="10"
                           oninput="applyTissueDensity(this.value)">
                </div>

                <div class="slider-container">
                    <label>Différentiation tissu/os <span class="slider-value" id="tissueBoneValue">50%</span></label>
                    <input type="range" id="tissueBoneSlider" min="0" max="100" value="50" step="1"
                           oninput="applyTissueBone(this.value)">
                </div>

                <p style="color:#888;font-size:0.8em;margin-top:8px;">Presets anatomiques :</p>
                <div class="preset-buttons">
                    <button class="preset-btn" onclick="applyPreset('brain')">🧠 Cerveau</button>
                    <button class="preset-btn" onclick="applyPreset('bone')">🦴 Os</button>
                    <button class="preset-btn" onclick="applyPreset('lung')">🫁 Poumon</button>
                    <button class="preset-btn" onclick="applyPreset('soft')">💪 Tissu mou</button>
                    <button class="preset-btn" onclick="applyPreset('liver')">🫀 Foie</button>
                    <button class="preset-btn" onclick="applyPreset('mediastin')">🫁 Médiastin</button>
                </div>
            </div>

            <!-- ── EXOGÈNE IODÉ (PCI) ── -->
            <div id="panel-exo-iode" class="contrast-panel" style="display:none;">
                <p class="contrast-desc">Produit de contraste iodé (PCI) — utilisé en TDM/radiologie pour opacifier les vaisseaux et organes.</p>

                <div class="slider-container">
                    <label>Phase d'injection <span class="slider-value" id="injectionPhaseValue">Artérielle</span></label>
                    <select id="injectionPhaseSelect" onchange="applyInjectionPhase(this.value)"
                        style="width:100%;padding:8px;background:#333;color:white;border:1px solid #555;border-radius:5px;margin-top:4px;">
                        <option value="arterial">Artérielle (25–35 s)</option>
                        <option value="portal">Portale (60–70 s)</option>
                        <option value="late">Tardive (3–5 min)</option>
                        <option value="none">Sans injection</option>
                    </select>
                </div>

                <div class="slider-container">
                    <label>Concentration iode (mg/mL) <span class="slider-value" id="iodineConcentrationValue">300</span></label>
                    <input type="range" id="iodineConcentrationSlider" min="100" max="400" value="300" step="10"
                           oninput="applyIodineConcentration(this.value)">
                </div>

                <div class="slider-container">
                    <label>Rehaussement vasculaire <span class="slider-value" id="vascularEnhancementValue">50%</span></label>
                    <input type="range" id="vascularEnhancementSlider" min="0" max="100" value="50" step="1"
                           oninput="applyVascularEnhancement(this.value)">
                </div>

                <div class="slider-container">
                    <label>Opacification organes <span class="slider-value" id="organOpacificationValue">50%</span></label>
                    <input type="range" id="organOpacificationSlider" min="0" max="100" value="50" step="1"
                           oninput="applyOrganOpacification(this.value)">
                </div>

                <p style="color:#888;font-size:0.8em;margin-top:8px;">Presets PCI :</p>
                <div class="preset-buttons">
                    <button class="preset-btn" onclick="applyPreset('angio')">🩸 Angio CT</button>
                    <button class="preset-btn" onclick="applyPreset('portal')">🫀 Phase portale</button>
                    <button class="preset-btn" onclick="applyPreset('urography')">🫘 Urographie</button>
                    <button class="preset-btn" onclick="applyPreset('none_iode')">🚫 Sans PCI</button>
                </div>
            </div>

            <!-- ── EXOGÈNE GADOLINIUM (PCG) ── -->
            <div id="panel-exo-gado" class="contrast-panel" style="display:none;">
                <p class="contrast-desc">Produit de contraste gadoliné (PCG) — utilisé en IRM pour rehausser le signal des lésions et vaisseaux.</p>

                <div class="slider-container">
                    <label>Séquence IRM <span class="slider-value" id="mriSequenceValue">T1 Gado</span></label>
                    <select id="mriSequenceSelect" onchange="applyMRISequence(this.value)"
                        style="width:100%;padding:8px;background:#333;color:white;border:1px solid #555;border-radius:5px;margin-top:4px;">
                        <option value="T1_gado">T1 post-gadolinium</option>
                        <option value="T1_fat_sat">T1 Fat-Sat + Gado</option>
                        <option value="FLAIR_gado">FLAIR + Gado</option>
                        <option value="DWI">Diffusion (DWI)</option>
                    </select>
                </div>

                <div class="slider-container">
                    <label>Dose gadolinium (mmol/kg) <span class="slider-value" id="gadoliniumDoseValue">0.1</span></label>
                    <input type="range" id="gadoliniumDoseSlider" min="0.05" max="0.3" value="0.1" step="0.01"
                           oninput="applyGadoliniumDose(this.value)">
                </div>

                <div class="slider-container">
                    <label>Rehaussement lésionnel <span class="slider-value" id="lesionEnhancementValue">50%</span></label>
                    <input type="range" id="lesionEnhancementSlider" min="0" max="100" value="50" step="1"
                           oninput="applyLesionEnhancement(this.value)">
                </div>

                <div class="slider-container">
                    <label>Suppression graisse <span class="slider-value" id="fatSuppressionValue">0%</span></label>
                    <input type="range" id="fatSuppressionSlider" min="0" max="100" value="0" step="1"
                           oninput="applyFatSuppression(this.value)">
                </div>

                <p style="color:#888;font-size:0.8em;margin-top:8px;">Presets PCG :</p>
                <div class="preset-buttons">
                    <button class="preset-btn" onclick="applyPreset('brain_gado')">🧠 Cerveau Gado</button>
                    <button class="preset-btn" onclick="applyPreset('spine_gado')">🦴 Rachis Gado</button>
                    <button class="preset-btn" onclick="applyPreset('liver_gado')">🫀 Foie Gado</button>
                    <button class="preset-btn" onclick="applyPreset('angio_mri')">🩸 Angio IRM</button>
                </div>
            </div>
        </div>

        <div class="info-box">
            <h4>💡 Conseils</h4>
            <p>
                • Molette souris : zoom<br>
                • Clic + glisser : déplacer<br>
                • ← / → : tranche préc./suiv.<br>
                • Shift+← / → : sauter 10 trames<br>
                • Tissulaire : contraste naturel des tissus<br>
                • PCI : opacification vasculaire (TDM)<br>
                • PCG : rehaussement lésionnel (IRM)
            </p>
        </div>
    </div>
</div>

<script>
// ── Series data from PHP ──────────────────────────────────────────────────
const allSeries = <?php echo json_encode(array_values($allSeries)); ?>;

// ── State ─────────────────────────────────────────────────────────────────
let currentSeriesIndex = 0;

// Flat frame list: [{instanceId, frame}]
let flatFrames = [];
let currentFrameIndex = 0;

let zoom       = 1.0;
let panX       = 0;
let panY       = 0;
let isDragging = false;
let lastX      = 0;
let lastY      = 0;
let isLoading  = false;

const canvas    = document.getElementById('imageCanvas');
const ctx       = canvas.getContext('2d');
const container = document.getElementById('canvasContainer');
const overlay   = document.getElementById('loadingOverlay');

// ── Build flat frame list from a series ──────────────────────────────────
// Each instance may have N frames → expand into [{instanceId, frame}]
function buildFrameList(series) {
    const frames = [];
    for (const inst of series.instances) {
        const n = inst.frames || 1;
        for (let f = 0; f < n; f++) {
            frames.push({ instanceId: inst.id, frame: f, totalFrames: n });
        }
    }
    return frames;
}

// ── Series selection ──────────────────────────────────────────────────────
function selectSeries(index) {
    currentSeriesIndex = index;
    currentFrameIndex  = 0;

    const s   = allSeries[index];
    flatFrames = buildFrameList(s);

    // Update metadata sidebar
    document.getElementById('currentSeriesDesc').textContent = s.description;
    document.getElementById('instanceCount').textContent     =
        s.instances.length + ' instance(s) / ' + flatFrames.length + ' frame(s)';
    document.getElementById('modalityDisplay').textContent   = s.modality;

    // Highlight active series button
    document.querySelectorAll('.series-btn').forEach((btn, i) =>
        btn.classList.toggle('active', i === index));

    // Update slider range
    const slider = document.getElementById('sliceSlider');
    slider.min   = 0;
    slider.max   = Math.max(0, flatFrames.length - 1);
    slider.value = 0;

    loadFrame(0);
}

// ── Frame loading ─────────────────────────────────────────────────────────
function loadFrame(index) {
    if (!flatFrames.length || isLoading) return;
    index = Math.max(0, Math.min(flatFrames.length - 1, index));
    currentFrameIndex = index;

    const { instanceId, frame, totalFrames } = flatFrames[index];

    // URL: single-frame → /rendered, multi-frame → /frames/{n}/rendered
    const url = totalFrames > 1
        ? `orthanc_proxy.php?path=/instances/${instanceId}/frames/${frame}/rendered`
        : `orthanc_proxy.php?path=/instances/${instanceId}/rendered`;

    // Update UI
    const total = flatFrames.length;
    document.getElementById('sliceSlider').value          = index;
    document.getElementById('sliceLabel').textContent     = `${index + 1} / ${total}`;
    document.getElementById('sliceInfo').textContent      = `Frame ${index + 1} / ${total}`;
    document.getElementById('btnPrev').disabled           = index === 0;
    document.getElementById('btnNext').disabled           = index === total - 1;

    isLoading = true;
    overlay.classList.remove('hidden');
    overlay.textContent = `Loading frame ${index + 1} / ${total}…`;

    const img = new Image();
    img.onload = () => {
        canvas.width  = img.naturalWidth  || img.width;
        canvas.height = img.naturalHeight || img.height;
        ctx.drawImage(img, 0, 0);
        overlay.classList.add('hidden');
        isLoading = false;
        applyFilter();
        if (index === 0) fitToScreen();
        else render();
    };
    img.onerror = () => {
        overlay.classList.add('hidden');
        isLoading = false;
        ctx.fillStyle = '#111';
        ctx.fillRect(0, 0, canvas.width || 512, canvas.height || 512);
        ctx.fillStyle = '#ff6b6b';
        ctx.font = '14px Segoe UI';
        ctx.textAlign = 'center';
        ctx.fillText(`Frame ${index + 1} unavailable`, (canvas.width||512)/2, (canvas.height||512)/2);
    };
    img.src = url;
}

function prevSlice() { if (currentFrameIndex > 0) loadFrame(currentFrameIndex - 1); }
function nextSlice() { if (currentFrameIndex < flatFrames.length - 1) loadFrame(currentFrameIndex + 1); }
function goToSlice(i) { loadFrame(parseInt(i)); }

// ── Zoom & Pan ────────────────────────────────────────────────────────────
function render() {
    canvas.style.width     = (canvas.width  * zoom) + 'px';
    canvas.style.height    = (canvas.height * zoom) + 'px';
    canvas.style.transform = `translate(${panX}px, ${panY}px)`;
    document.getElementById('zoomIndicator').textContent = Math.round(zoom * 100) + '%';
    document.getElementById('zoomValue').textContent     = Math.round(zoom * 100) + '%';
    document.getElementById('zoomSlider').value          = Math.round(zoom * 100);
}

function setZoom(newZoom) { zoom = Math.max(0.1, Math.min(5, newZoom)); render(); }
function zoomIn()     { setZoom(zoom * 1.2); }
function zoomOut()    { setZoom(zoom / 1.2); }
function actualSize() { zoom = 1; panX = 0; panY = 0; render(); }

function fitToScreen() {
    if (!canvas.width || !canvas.height) return;
    zoom = Math.min(container.clientWidth / canvas.width,
                    container.clientHeight / canvas.height) * 0.95;
    panX = 0; panY = 0;
    render();
}

function resetView() {
    zoom = 1; panX = 0; panY = 0;
    document.getElementById('brightnessSlider').value   = 0;
    document.getElementById('contrastSlider').value     = 100;
    document.getElementById('windowCenterSlider').value = 128;
    document.getElementById('windowWidthSlider').value  = 256;
    updateFilter();
    render();
}

// ── CSS Filter (brightness / contrast) ───────────────────────────────────
function applyFilter() {
    const brightness   = parseInt(document.getElementById('brightnessSlider').value);
    const contrast     = parseInt(document.getElementById('contrastSlider').value);
    const wCenter      = parseInt(document.getElementById('windowCenterSlider').value);
    const wWidth       = parseInt(document.getElementById('windowWidthSlider').value);

    // Map window center/width to brightness offset
    const wBrightness  = ((wCenter - 128) / 128) * 50;
    const wContrast    = Math.max(10, (256 / Math.max(1, wWidth)) * 100);

    const totalBrightness = 1 + (brightness + wBrightness) / 100;
    const totalContrast   = (contrast / 100) * (wContrast / 100);

    canvas.style.filter = `brightness(${totalBrightness}) contrast(${totalContrast})`;

    // Update contrast badge
    const labels = { intrinsic:'🔬 Contraste Tissulaire', 'exo-iode':'💉 PCI – Iodé', 'exo-gado':'🧲 PCG – Gadolinium' };
    const badge = document.getElementById('contrastBadge');
    if (badge) badge.textContent = labels[activeContrastTab] || '';

    // Update labels
    document.getElementById('brightnessValue').textContent   = brightness;
    document.getElementById('contrastValue').textContent     = contrast + '%';
    document.getElementById('windowCenterValue').textContent = wCenter;
    document.getElementById('windowWidthValue').textContent  = wWidth;
}

function updateFilter() { applyFilter(); }

// ── Mouse events ──────────────────────────────────────────────────────────
container.addEventListener('wheel', e => {
    e.preventDefault();
    const delta = e.deltaY > 0 ? 0.9 : 1.1;
    setZoom(zoom * delta);
}, { passive: false });

container.addEventListener('mousedown', e => {
    isDragging = true;
    lastX = e.clientX;
    lastY = e.clientY;
    canvas.style.cursor = 'grabbing';
});

window.addEventListener('mousemove', e => {
    if (!isDragging) return;
    panX += e.clientX - lastX;
    panY += e.clientY - lastY;
    lastX = e.clientX;
    lastY = e.clientY;
    render();
});

window.addEventListener('mouseup', () => {
    isDragging = false;
    canvas.style.cursor = 'move';
});

// ── Contrast system ───────────────────────────────────────────────────────

// Contrast state variables
let activeContrastTab = 'intrinsic';

// Intrinsic params
let mriWeighting   = 'T1';
let tissueDensity  = 0;      // HU
let tissueBone     = 50;     // %

// PCI (iodine) params
let injectionPhase = 'arterial';
let iodineConc     = 300;    // mg/mL
let vascularEnh    = 50;     // %
let organOpac      = 50;     // %

// PCG (gadolinium) params
let mriSequence    = 'T1_gado';
let gadoDose       = 0.1;    // mmol/kg
let lesionEnh      = 50;     // %
let fatSuppression = 0;      // %

function switchContrastTab(tab) {
    activeContrastTab = tab;
    document.querySelectorAll('.contrast-tab').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.contrast-panel').forEach(p => p.style.display = 'none');
    document.getElementById('tab-' + tab).classList.add('active');
    document.getElementById('panel-' + tab).style.display = 'block';
    applyFilter();
}

// Intrinsic handlers
function applyMRIWeighting(val) {
    mriWeighting = val;
    document.getElementById('mriWeightingValue').textContent = val;
    applyFilter();
}
function applyTissueDensity(val) {
    tissueDensity = parseInt(val);
    document.getElementById('tissueDensityValue').textContent = val + ' UH';
    applyFilter();
}
function applyTissueBone(val) {
    tissueBone = parseInt(val);
    document.getElementById('tissueBoneValue').textContent = val + '%';
    applyFilter();
}

// PCI handlers
function applyInjectionPhase(val) {
    injectionPhase = val;
    document.getElementById('injectionPhaseValue').textContent =
        {arterial:'Artérielle', portal:'Portale', late:'Tardive', none:'Sans injection'}[val];
    applyFilter();
}
function applyIodineConcentration(val) {
    iodineConc = parseInt(val);
    document.getElementById('iodineConcentrationValue').textContent = val;
    applyFilter();
}
function applyVascularEnhancement(val) {
    vascularEnh = parseInt(val);
    document.getElementById('vascularEnhancementValue').textContent = val + '%';
    applyFilter();
}
function applyOrganOpacification(val) {
    organOpac = parseInt(val);
    document.getElementById('organOpacificationValue').textContent = val + '%';
    applyFilter();
}

// PCG handlers
function applyMRISequence(val) {
    mriSequence = val;
    document.getElementById('mriSequenceValue').textContent =
        {'T1_gado':'T1 Gado','T1_fat_sat':'T1 Fat-Sat','FLAIR_gado':'FLAIR Gado','DWI':'DWI'}[val];
    applyFilter();
}
function applyGadoliniumDose(val) {
    gadoDose = parseFloat(val);
    document.getElementById('gadoliniumDoseValue').textContent = parseFloat(val).toFixed(2);
    applyFilter();
}
function applyLesionEnhancement(val) {
    lesionEnh = parseInt(val);
    document.getElementById('lesionEnhancementValue').textContent = val + '%';
    applyFilter();
}
function applyFatSuppression(val) {
    fatSuppression = parseInt(val);
    document.getElementById('fatSuppressionValue').textContent = val + '%';
    applyFilter();
}

// applyPreset — full version with all presets
function applyPreset(type) {
    const presets = {
        // Tissulaire
        brain:      { wc:40,   ww:80,   tab:'intrinsic', mriW:'T1',  density:40,  bone:20 },
        bone:       { wc:400,  ww:1800, tab:'intrinsic', mriW:'T1',  density:700, bone:90 },
        lung:       { wc:-600, ww:1500, tab:'intrinsic', mriW:'T1',  density:-600,bone:10 },
        soft:       { wc:50,   ww:350,  tab:'intrinsic', mriW:'T1',  density:50,  bone:30 },
        liver:      { wc:60,   ww:160,  tab:'intrinsic', mriW:'T1',  density:60,  bone:20 },
        mediastin:  { wc:40,   ww:400,  tab:'intrinsic', mriW:'T1',  density:40,  bone:15 },
        // PCI
        angio:      { wc:150,  ww:600,  tab:'exo-iode',  phase:'arterial', iodine:370, vasc:90, organ:30 },
        portal:     { wc:60,   ww:300,  tab:'exo-iode',  phase:'portal',   iodine:300, vasc:50, organ:80 },
        urography:  { wc:200,  ww:800,  tab:'exo-iode',  phase:'late',     iodine:300, vasc:20, organ:60 },
        none_iode:  { wc:40,   ww:400,  tab:'exo-iode',  phase:'none',     iodine:0,   vasc:0,  organ:0  },
        // PCG
        brain_gado: { wc:300,  ww:600,  tab:'exo-gado',  seq:'T1_gado',    dose:0.1,  lesion:80, fat:0  },
        spine_gado: { wc:280,  ww:560,  tab:'exo-gado',  seq:'T1_fat_sat', dose:0.1,  lesion:70, fat:60 },
        liver_gado: { wc:200,  ww:400,  tab:'exo-gado',  seq:'T1_gado',    dose:0.2,  lesion:90, fat:20 },
        angio_mri:  { wc:350,  ww:700,  tab:'exo-gado',  seq:'T1_gado',    dose:0.2,  lesion:60, fat:0  },
    };

    const p = presets[type];
    if (!p) return;

    // Switch tab
    switchContrastTab(p.tab);

    // Window
    document.getElementById('windowCenterSlider').value = p.wc;
    document.getElementById('windowWidthSlider').value  = p.ww;
    document.getElementById('windowCenterValue').textContent = p.wc;
    document.getElementById('windowWidthValue').textContent  = p.ww;

    if (p.tab === 'intrinsic') {
        mriWeighting  = p.mriW;
        tissueDensity = p.density;
        tissueBone    = p.bone;
        document.getElementById('mriWeightingSelect').value       = p.mriW;
        document.getElementById('mriWeightingValue').textContent  = p.mriW;
        document.getElementById('tissueDensitySlider').value      = p.density;
        document.getElementById('tissueDensityValue').textContent = p.density + ' UH';
        document.getElementById('tissueBoneSlider').value         = p.bone;
        document.getElementById('tissueBoneValue').textContent    = p.bone + '%';
    }
    if (p.tab === 'exo-iode') {
        injectionPhase = p.phase;
        iodineConc     = p.iodine;
        vascularEnh    = p.vasc;
        organOpac      = p.organ;
        document.getElementById('injectionPhaseSelect').value           = p.phase;
        document.getElementById('iodineConcentrationSlider').value      = p.iodine;
        document.getElementById('iodineConcentrationValue').textContent = p.iodine;
        document.getElementById('vascularEnhancementSlider').value      = p.vasc;
        document.getElementById('vascularEnhancementValue').textContent = p.vasc + '%';
        document.getElementById('organOpacificationSlider').value       = p.organ;
        document.getElementById('organOpacificationValue').textContent  = p.organ + '%';
    }
    if (p.tab === 'exo-gado') {
        mriSequence    = p.seq;
        gadoDose       = p.dose;
        lesionEnh      = p.lesion;
        fatSuppression = p.fat;
        document.getElementById('mriSequenceSelect').value            = p.seq;
        document.getElementById('gadoliniumDoseSlider').value         = p.dose;
        document.getElementById('gadoliniumDoseValue').textContent    = p.dose.toFixed(2);
        document.getElementById('lesionEnhancementSlider').value      = p.lesion;
        document.getElementById('lesionEnhancementValue').textContent = p.lesion + '%';
        document.getElementById('fatSuppressionSlider').value         = p.fat;
        document.getElementById('fatSuppressionValue').textContent    = p.fat + '%';
    }

    applyFilter();
}

// ── Keyboard navigation ───────────────────────────────────────────────────
document.addEventListener('keydown', e => {
    if (e.key === 'ArrowLeft'  || e.key === 'ArrowUp')    prevSlice();
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown')   nextSlice();
    // Jump 10 frames with Shift+Arrow
    if (e.shiftKey && e.key === 'ArrowLeft')  loadFrame(currentFrameIndex - 10);
    if (e.shiftKey && e.key === 'ArrowRight') loadFrame(currentFrameIndex + 10);
});

// ── Init ──────────────────────────────────────────────────────────────────
if (allSeries.length > 0) {
    selectSeries(0);
} else {
    overlay.textContent = 'No series found for this study.';
}
</script>
</body>
</html>
