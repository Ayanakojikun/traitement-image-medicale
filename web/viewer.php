<?php
/**
 * DICOM Image Viewer with Contrast and Zoom Controls
 */

$image_id = $_GET['id'] ?? null;

if (!$image_id) {
    header('Location: index.php');
    exit;
}

// Database connection
$conn = new mysqli('localhost', 'root', '', 'dicom_medical_images');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get image metadata
$stmt = $conn->prepare("SELECT * FROM dicom_images WHERE id = ?");
$stmt->bind_param("i", $image_id);
$stmt->execute();
$result = $stmt->get_result();
$image = $result->fetch_assoc();

if (!$image) {
    die("Image not found");
}

$stmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DICOM Viewer - <?php echo $image['series_description']; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #1a1a1a;
            color: white;
            overflow: hidden;
        }
        
        .viewer-container {
            display: grid;
            grid-template-columns: 300px 1fr 300px;
            height: 100vh;
        }
        
        .sidebar {
            background: #2a2a2a;
            padding: 20px;
            overflow-y: auto;
        }
        
        .sidebar h2 {
            color: #667eea;
            margin-bottom: 20px;
            font-size: 1.2em;
        }
        
        .metadata-item {
            margin-bottom: 15px;
            padding: 10px;
            background: #333;
            border-radius: 5px;
        }
        
        .metadata-item label {
            display: block;
            color: #999;
            font-size: 0.85em;
            margin-bottom: 5px;
        }
        
        .metadata-item .value {
            color: white;
            font-weight: 500;
        }
        
        .viewer-main {
            display: flex;
            flex-direction: column;
            background: #000;
        }
        
        .toolbar {
            background: #2a2a2a;
            padding: 15px 20px;
            display: flex;
            align-items: center;
            gap: 20px;
            border-bottom: 2px solid #667eea;
        }
        
        .toolbar h1 {
            color: #667eea;
            font-size: 1.3em;
            flex: 1;
        }
        
        .btn {
            padding: 8px 20px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9em;
            transition: all 0.3s;
        }
        
        .btn:hover {
            background: #5568d3;
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background: #555;
        }
        
        .btn-secondary:hover {
            background: #666;
        }
        
        .canvas-container {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        
        #imageCanvas {
            max-width: 100%;
            max-height: 100%;
            cursor: move;
            image-rendering: pixelated;
        }
        
        .zoom-indicator {
            position: absolute;
            top: 20px;
            left: 20px;
            background: rgba(0,0,0,0.7);
            padding: 10px 15px;
            border-radius: 5px;
            font-size: 1.1em;
            font-weight: bold;
        }
        
        .controls-panel {
            background: #2a2a2a;
            padding: 20px;
        }
        
        .control-group {
            margin-bottom: 25px;
        }
        
        .control-group h3 {
            color: #667eea;
            margin-bottom: 15px;
            font-size: 1em;
        }
        
        .slider-container {
            margin-bottom: 15px;
        }
        
        .slider-container label {
            display: block;
            margin-bottom: 8px;
            color: #ccc;
            font-size: 0.9em;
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
            appearance: none;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #667eea;
            cursor: pointer;
        }
        
        input[type="range"]::-moz-range-thumb {
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #667eea;
            cursor: pointer;
            border: none;
        }
        
        .zoom-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
        }
        
        .zoom-btn {
            padding: 12px;
            background: #444;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1.1em;
            transition: all 0.3s;
        }
        
        .zoom-btn:hover {
            background: #667eea;
        }
        
        .preset-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
        }
        
        .preset-btn {
            padding: 10px;
            background: #444;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.85em;
            transition: all 0.3s;
        }
        
        .preset-btn:hover {
            background: #667eea;
        }
        
        .info-box {
            background: #333;
            padding: 15px;
            border-radius: 5px;
            margin-top: 20px;
        }
        
        .info-box h4 {
            color: #667eea;
            margin-bottom: 10px;
        }
        
        .info-box p {
            color: #ccc;
            font-size: 0.85em;
            line-height: 1.6;
        }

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
    </style>
</head>
<body>
    <div class="viewer-container">
        <!-- Left Sidebar - Metadata -->
        <div class="sidebar">
            <h2>📋 Image Information</h2>
            
            <div class="metadata-item">
                <label>Patient Name</label>
                <div class="value"><?php echo $image['patient_name'] ?? 'Unknown Patient'; ?></div>
            </div>
            
            <div class="metadata-item">
                <label>Patient ID</label>
                <div class="value"><?php echo substr($image['patient_id'], 0, 12) . '...'; ?></div>
            </div>
            
            <div class="metadata-item">
                <label>Study Date</label>
                <div class="value"><?php echo $image['study_date']; ?></div>
            </div>
            
            <div class="metadata-item">
                <label>Modality</label>
                <div class="value"><?php echo $image['modality']; ?></div>
            </div>
            
            <div class="metadata-item">
                <label>Series Description</label>
                <div class="value"><?php echo $image['series_description']; ?></div>
            </div>
            
            <div class="metadata-item">
                <label>Series Number</label>
                <div class="value"><?php echo $image['series_number']; ?></div>
            </div>
            
            <div class="metadata-item">
                <label>Dimensions</label>
                <div class="value"><?php echo $image['image_width'] . ' × ' . $image['image_height']; ?></div>
            </div>
            
            <?php if ($image['slice_thickness']): ?>
            <div class="metadata-item">
                <label>Slice Thickness</label>
                <div class="value"><?php echo $image['slice_thickness']; ?> mm</div>
            </div>
            <?php endif; ?>
            
            <?php if ($image['pixel_spacing_x']): ?>
            <div class="metadata-item">
                <label>Pixel Spacing</label>
                <div class="value"><?php echo $image['pixel_spacing_x'] . ' × ' . $image['pixel_spacing_y']; ?> mm</div>
            </div>
            <?php endif; ?>
            
            <div class="metadata-item">
                <label>Window Center</label>
                <div class="value"><?php echo $image['window_center']; ?></div>
            </div>
            
            <div class="metadata-item">
                <label>Window Width</label>
                <div class="value"><?php echo $image['window_width']; ?></div>
            </div>
            
            <div class="metadata-item">
                <label>Import Date</label>
                <div class="value"><?php echo date('Y-m-d H:i', strtotime($image['import_timestamp'])); ?></div>
            </div>
        </div>
        
        <!-- Main Viewer -->
        <div class="viewer-main">
            <div class="toolbar">
                <h1>🔬 DICOM Image Viewer</h1>
                <button class="btn btn-secondary" onclick="resetView()">Reset View</button>
                <button class="btn" onclick="window.location.href='index.php'">Back to Dashboard</button>
            </div>
            
            <div class="canvas-container">
                <div class="zoom-indicator" id="zoomIndicator">100%</div>
                <div id="contrastBadge">🔬 Contraste Tissulaire</div>
                <canvas id="imageCanvas"></canvas>
            </div>
        </div>
        
        <!-- Right Sidebar - Controls -->
        <div class="sidebar">
            <h2>🎛️ Image Controls</h2>
            
            <!-- Zoom Controls -->
            <div class="control-group">
                <h3>🔍 Zoom</h3>
                <div class="slider-container">
                    <label>
                        Zoom Level
                        <span class="slider-value" id="zoomValue">100%</span>
                    </label>
                    <input type="range" id="zoomSlider" min="10" max="500" value="100" step="10">
                </div>
                <div class="zoom-buttons">
                    <button class="zoom-btn" onclick="zoomIn()">➕ Zoom In</button>
                    <button class="zoom-btn" onclick="zoomOut()">➖ Zoom Out</button>
                    <button class="zoom-btn" onclick="fitToScreen()">📐 Fit Screen</button>
                    <button class="zoom-btn" onclick="actualSize()">1️⃣:1️⃣ Actual Size</button>
                </div>
            </div>
            
            <!-- Contrast Controls -->
            <div class="control-group">
                <h3>🌓 Contrast & Brightness</h3>
                <div class="slider-container">
                    <label>
                        Brightness
                        <span class="slider-value" id="brightnessValue">0</span>
                    </label>
                    <input type="range" id="brightnessSlider" min="-100" max="100" value="0" step="1">
                </div>
                <div class="slider-container">
                    <label>
                        Contrast
                        <span class="slider-value" id="contrastValue">100%</span>
                    </label>
                    <input type="range" id="contrastSlider" min="0" max="300" value="100" step="5">
                </div>
                <div class="slider-container">
                    <label>
                        Window Center
                        <span class="slider-value" id="windowCenterValue"><?php echo $image['window_center']; ?></span>
                    </label>
                    <input type="range" id="windowCenterSlider" min="0" max="500" value="<?php echo $image['window_center']; ?>" step="1">
                </div>
                <div class="slider-container">
                    <label>
                        Window Width
                        <span class="slider-value" id="windowWidthValue"><?php echo $image['window_width']; ?></span>
                    </label>
                    <input type="range" id="windowWidthSlider" min="1" max="2000" value="<?php echo $image['window_width']; ?>" step="10">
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
                <p>• Molette souris : zoom<br>
                • Clic + glisser : déplacer<br>
                • Tissulaire : contraste naturel des tissus<br>
                • PCI : opacification vasculaire (TDM)<br>
                • PCG : rehaussement lésionnel (IRM)</p>
            </div>
        </div>
    </div>
    
    <script>
        // Image data
        const imageData = {
            width: <?php echo $image['image_width']; ?>,
            height: <?php echo $image['image_height']; ?>,
            modality: '<?php echo $image['modality']; ?>',
            windowCenter: <?php echo $image['window_center']; ?>,
            windowWidth: <?php echo $image['window_width']; ?>
        };
        
        // Canvas setup
        const canvas = document.getElementById('imageCanvas');
        const ctx = canvas.getContext('2d');

        // Base state
        let zoom = 1.0;
        let brightness = 0;
        let contrast = 100;
        let windowCenter = imageData.windowCenter;
        let windowWidth  = imageData.windowWidth;
        let panX = 0, panY = 0;
        let isDragging = false;
        let lastX = 0, lastY = 0;
        
        // Generate sample medical image
        function generateSampleImage() {
            canvas.width = imageData.width;
            canvas.height = imageData.height;
            
            const imageDataObj = ctx.createImageData(imageData.width, imageData.height);
            const data = imageDataObj.data;
            
            // Generate realistic medical image pattern based on modality
            for (let y = 0; y < imageData.height; y++) {
                for (let x = 0; x < imageData.width; x++) {
                    const idx = (y * imageData.width + x) * 4;
                    
                    // Create anatomical-like patterns
                    const centerX = imageData.width / 2;
                    const centerY = imageData.height / 2;
                    const distFromCenter = Math.sqrt(Math.pow(x - centerX, 2) + Math.pow(y - centerY, 2));
                    const maxDist = Math.sqrt(centerX * centerX + centerY * centerY);
                    
                    // Base intensity with radial gradient
                    let intensity = 255 * (1 - distFromCenter / maxDist);
                    
                    // Add anatomical structures
                    const angle = Math.atan2(y - centerY, x - centerX);
                    const radius = distFromCenter / maxDist;
                    
                    // Add circular structures (organs)
                    if (radius < 0.3) {
                        intensity = 180 + Math.random() * 30;
                    } else if (radius < 0.5) {
                        intensity = 120 + Math.random() * 40;
                    } else if (radius < 0.7) {
                        intensity = 80 + Math.random() * 30;
                    }
                    
                    // Add some texture
                    intensity += (Math.random() - 0.5) * 20;
                    
                    // Add vessel-like structures
                    const vesselPattern = Math.sin(x * 0.05) * Math.cos(y * 0.05) * 30;
                    intensity += vesselPattern;
                    
                    // Clamp values
                    intensity = Math.max(0, Math.min(255, intensity));
                    
                    data[idx] = intensity;     // R
                    data[idx + 1] = intensity; // G
                    data[idx + 2] = intensity; // B
                    data[idx + 3] = 255;       // A
                }
            }
            
            ctx.putImageData(imageDataObj, 0, 0);
        }
        
        // Apply image adjustments
        function applyAdjustments() {
            // Get original image data
            const imageDataObj = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const data = imageDataObj.data;
            
            // Apply brightness, contrast, and windowing
            for (let i = 0; i < data.length; i += 4) {
                let value = data[i];
                
                // Apply window center/width (DICOM windowing)
                const minValue = windowCenter - windowWidth / 2;
                const maxValue = windowCenter + windowWidth / 2;
                value = ((value - minValue) / (maxValue - minValue)) * 255;
                
                // Apply contrast
                value = ((value - 128) * (contrast / 100)) + 128;
                
                // Apply brightness
                value = value + brightness;
                
                // Clamp
                value = Math.max(0, Math.min(255, value));
                
                data[i] = value;
                data[i + 1] = value;
                data[i + 2] = value;
            }
            
            ctx.putImageData(imageDataObj, 0, 0);
        }
        
        // Render image with current transformations
        function render() {
            const container = canvas.parentElement;
            const displayWidth = canvas.width * zoom;
            const displayHeight = canvas.height * zoom;
            
            canvas.style.width = displayWidth + 'px';
            canvas.style.height = displayHeight + 'px';
            canvas.style.transform = `translate(${panX}px, ${panY}px)`;
            
            document.getElementById('zoomIndicator').textContent = Math.round(zoom * 100) + '%';
        }
        
        // Zoom functions
        function setZoom(newZoom) {
            zoom = Math.max(0.1, Math.min(5, newZoom));
            document.getElementById('zoomSlider').value = zoom * 100;
            document.getElementById('zoomValue').textContent = Math.round(zoom * 100) + '%';
            render();
        }
        
        function zoomIn() {
            setZoom(zoom * 1.2);
        }
        
        function zoomOut() {
            setZoom(zoom / 1.2);
        }
        
        function fitToScreen() {
            const container = canvas.parentElement;
            const scaleX = (container.clientWidth - 40) / canvas.width;
            const scaleY = (container.clientHeight - 40) / canvas.height;
            setZoom(Math.min(scaleX, scaleY));
            panX = 0;
            panY = 0;
            render();
        }
        
        function actualSize() {
            setZoom(1.0);
            panX = 0;
            panY = 0;
            render();
        }
        
        function resetView() {
            zoom = 1.0;
            brightness = 0;
            contrast = 100;
            windowCenter = imageData.windowCenter;
            windowWidth = imageData.windowWidth;
            panX = 0;
            panY = 0;
            
            document.getElementById('zoomSlider').value = 100;
            document.getElementById('brightnessSlider').value = 0;
            document.getElementById('contrastSlider').value = 100;
            document.getElementById('windowCenterSlider').value = windowCenter;
            document.getElementById('windowWidthSlider').value = windowWidth;
            
            updateValues();
            generateSampleImage();
            render();
        }
        
        // Preset window settings
        function applyPreset(type) {
            switch(type) {
                case 'brain':
                    windowCenter = 40;
                    windowWidth = 80;
                    break;
                case 'bone':
                    windowCenter = 400;
                    windowWidth = 1800;
                    break;
                case 'lung':
                    windowCenter = -600;
                    windowWidth = 1500;
                    break;
                case 'soft':
                    windowCenter = 50;
                    windowWidth = 350;
                    break;
            }
            
            document.getElementById('windowCenterSlider').value = windowCenter;
            document.getElementById('windowWidthSlider').value = windowWidth;
            updateValues();
            generateSampleImage();
            applyAdjustments();
        }
        
        // Update display values
        function updateValues() {
            document.getElementById('zoomValue').textContent = Math.round(zoom * 100) + '%';
            document.getElementById('brightnessValue').textContent = brightness;
            document.getElementById('contrastValue').textContent = contrast + '%';
            document.getElementById('windowCenterValue').textContent = windowCenter;
            document.getElementById('windowWidthValue').textContent = windowWidth;
        }
        
        // Event listeners
        document.getElementById('zoomSlider').addEventListener('input', (e) => {
            setZoom(e.target.value / 100);
        });
        
        document.getElementById('brightnessSlider').addEventListener('input', (e) => {
            brightness = parseInt(e.target.value);
            updateValues();
            generateSampleImage();
            applyAdjustments();
        });
        
        document.getElementById('contrastSlider').addEventListener('input', (e) => {
            contrast = parseInt(e.target.value);
            updateValues();
            generateSampleImage();
            applyAdjustments();
        });
        
        document.getElementById('windowCenterSlider').addEventListener('input', (e) => {
            windowCenter = parseInt(e.target.value);
            updateValues();
            generateSampleImage();
            applyAdjustments();
        });
        
        document.getElementById('windowWidthSlider').addEventListener('input', (e) => {
            windowWidth = parseInt(e.target.value);
            updateValues();
            generateSampleImage();
            applyAdjustments();
        });
        
        // Mouse wheel zoom
        canvas.addEventListener('wheel', (e) => {
            e.preventDefault();
            if (e.deltaY < 0) {
                zoomIn();
            } else {
                zoomOut();
            }
        });
        
        // Pan functionality
        canvas.addEventListener('mousedown', (e) => {
            isDragging = true;
            lastX = e.clientX;
            lastY = e.clientY;
            canvas.style.cursor = 'grabbing';
        });
        
        document.addEventListener('mousemove', (e) => {
            if (isDragging) {
                const deltaX = e.clientX - lastX;
                const deltaY = e.clientY - lastY;
                panX += deltaX;
                panY += deltaY;
                lastX = e.clientX;
                lastY = e.clientY;
                render();
            }
        });
        
        document.addEventListener('mouseup', () => {
            isDragging = false;
            canvas.style.cursor = 'move';
        });
        
        // ─────────────────────────────────────────────
        // CONTRAST STATE
        // ─────────────────────────────────────────────
        let activeContrastTab = 'intrinsic';

        // Intrinsic params
        let mriWeighting      = 'T1';
        let tissueDensity     = 0;      // HU
        let tissueBone        = 50;     // %

        // PCI (iodine) params
        let injectionPhase    = 'arterial';
        let iodineConc        = 300;    // mg/mL
        let vascularEnh       = 50;     // %
        let organOpac         = 50;     // %

        // PCG (gadolinium) params
        let mriSequence       = 'T1_gado';
        let gadoDose          = 0.1;    // mmol/kg
        let lesionEnh         = 50;     // %
        let fatSuppression    = 0;      // %

        // ─────────────────────────────────────────────
        // TAB SWITCHING
        // ─────────────────────────────────────────────
        function switchContrastTab(tab) {
            activeContrastTab = tab;
            document.querySelectorAll('.contrast-tab').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.contrast-panel').forEach(p => p.style.display = 'none');
            document.getElementById('tab-' + tab).classList.add('active');
            document.getElementById('panel-' + tab).style.display = 'block';
            redraw();
        }

        // ─────────────────────────────────────────────
        // INTRINSIC HANDLERS
        // ─────────────────────────────────────────────
        function applyMRIWeighting(val) {
            mriWeighting = val;
            document.getElementById('mriWeightingValue').textContent = val;
            redraw();
        }
        function applyTissueDensity(val) {
            tissueDensity = parseInt(val);
            document.getElementById('tissueDensityValue').textContent = val + ' UH';
            redraw();
        }
        function applyTissueBone(val) {
            tissueBone = parseInt(val);
            document.getElementById('tissueBoneValue').textContent = val + '%';
            redraw();
        }

        // ─────────────────────────────────────────────
        // PCI HANDLERS
        // ─────────────────────────────────────────────
        function applyInjectionPhase(val) {
            injectionPhase = val;
            document.getElementById('injectionPhaseValue').textContent =
                {arterial:'Artérielle', portal:'Portale', late:'Tardive', none:'Sans injection'}[val];
            redraw();
        }
        function applyIodineConcentration(val) {
            iodineConc = parseInt(val);
            document.getElementById('iodineConcentrationValue').textContent = val;
            redraw();
        }
        function applyVascularEnhancement(val) {
            vascularEnh = parseInt(val);
            document.getElementById('vascularEnhancementValue').textContent = val + '%';
            redraw();
        }
        function applyOrganOpacification(val) {
            organOpac = parseInt(val);
            document.getElementById('organOpacificationValue').textContent = val + '%';
            redraw();
        }

        // ─────────────────────────────────────────────
        // PCG HANDLERS
        // ─────────────────────────────────────────────
        function applyMRISequence(val) {
            mriSequence = val;
            document.getElementById('mriSequenceValue').textContent =
                {'T1_gado':'T1 Gado','T1_fat_sat':'T1 Fat-Sat','FLAIR_gado':'FLAIR Gado','DWI':'DWI'}[val];
            redraw();
        }
        function applyGadoliniumDose(val) {
            gadoDose = parseFloat(val);
            document.getElementById('gadoliniumDoseValue').textContent = parseFloat(val).toFixed(2);
            redraw();
        }
        function applyLesionEnhancement(val) {
            lesionEnh = parseInt(val);
            document.getElementById('lesionEnhancementValue').textContent = val + '%';
            redraw();
        }
        function applyFatSuppression(val) {
            fatSuppression = parseInt(val);
            document.getElementById('fatSuppressionValue').textContent = val + '%';
            redraw();
        }

        // ─────────────────────────────────────────────
        // CORE IMAGE GENERATION
        // ─────────────────────────────────────────────
        function generateBasePixels() {
            const W = imageData.width, H = imageData.height;
            const buf = new Uint8ClampedArray(W * H * 4);
            const cx = W / 2, cy = H / 2;
            const maxD = Math.sqrt(cx * cx + cy * cy);

            for (let y = 0; y < H; y++) {
                for (let x = 0; x < W; x++) {
                    const idx = (y * W + x) * 4;
                    const d = Math.sqrt((x-cx)**2 + (y-cy)**2);
                    const r = d / maxD;

                    let v;
                    if (r < 0.08)       v = 240;          // centre (noyau)
                    else if (r < 0.22)  v = 190 + Math.sin(x*0.12)*15;
                    else if (r < 0.38)  v = 140 + Math.cos(y*0.1)*12;
                    else if (r < 0.55)  v = 100 + Math.sin((x+y)*0.07)*10;
                    else if (r < 0.70)  v = 65  + Math.cos(x*0.08)*8;
                    else if (r < 0.85)  v = 35  + Math.sin(y*0.09)*6;
                    else                v = 10;

                    // vessel-like texture
                    v += Math.sin(x*0.05)*Math.cos(y*0.05)*18;
                    // noise
                    v += (Math.random()-0.5)*12;

                    buf[idx] = buf[idx+1] = buf[idx+2] = Math.max(0, Math.min(255, v));
                    buf[idx+3] = 255;
                }
            }
            return buf;
        }

        // ─────────────────────────────────────────────
        // CONTRAST PIPELINES
        // ─────────────────────────────────────────────
        function applyIntrinsicContrast(buf) {
            const W = imageData.width, H = imageData.height;
            const cx = W/2, cy = H/2, maxD = Math.sqrt(cx*cx+cy*cy);

            // MRI weighting LUT
            const weightLUT = {
                T1:  (v) => v,                                    // bright fat, dark fluid
                T2:  (v) => 255 - Math.abs(v - 200) * 1.2,       // bright fluid
                DP:  (v) => 128 + (v - 128) * 0.6                 // intermediate
            };
            const wFn = weightLUT[mriWeighting] || weightLUT.T1;

            // density shift (HU mapping: -1000..3000 → 0..255)
            const densityShift = (tissueDensity + 1000) / (4000 / 255) - 128;

            for (let i = 0; i < buf.length; i += 4) {
                const pixIdx = i / 4;
                const x = pixIdx % W, y = Math.floor(pixIdx / W);
                const r = Math.sqrt((x-cx)**2+(y-cy)**2) / maxD;

                let v = buf[i];

                // MRI weighting
                v = wFn(v);

                // Tissue/bone differentiation: high r = bone-like (bright)
                const boneFactor = (tissueBone / 100);
                if (r < 0.15) v = v * (1 - boneFactor) + 240 * boneFactor;

                // Density shift
                v += densityShift * 0.3;

                buf[i] = buf[i+1] = buf[i+2] = Math.max(0, Math.min(255, v));
            }
            return buf;
        }

        function applyPCIContrast(buf) {
            const W = imageData.width, H = imageData.height;
            const cx = W/2, cy = H/2, maxD = Math.sqrt(cx*cx+cy*cy);

            // Phase multiplier: arterial = vessels bright, portal = parenchyma, late = excretion
            const phaseMap = { arterial: [1.0, 0.3, 0.1], portal: [0.5, 0.9, 0.4], late: [0.2, 0.5, 1.0], none: [0,0,0] };
            const [vFactor, oFactor, eFactor] = phaseMap[injectionPhase] || phaseMap.arterial;

            const iodineBoost = (iodineConc / 300);   // normalised to 300 mg/mL
            const vBoost = (vascularEnh / 100) * iodineBoost * vFactor * 120;
            const oBoost = (organOpac   / 100) * iodineBoost * oFactor * 80;

            for (let i = 0; i < buf.length; i += 4) {
                const pixIdx = i / 4;
                const x = pixIdx % W, y = Math.floor(pixIdx / W);
                const r = Math.sqrt((x-cx)**2+(y-cy)**2) / maxD;

                let v = buf[i];

                // Vessels: thin ring structures (r ≈ 0.3–0.5)
                const isVessel = (r > 0.28 && r < 0.52) && (Math.sin(x*0.15)*Math.cos(y*0.15) > 0.3);
                if (isVessel) v += vBoost;

                // Organ parenchyma (r < 0.55)
                if (r < 0.55) v += oBoost * (1 - r/0.55);

                // Excretion (late phase, outer ring)
                if (injectionPhase === 'late' && r > 0.55 && r < 0.75) v += eFactor * 60;

                buf[i] = buf[i+1] = buf[i+2] = Math.max(0, Math.min(255, v));
            }
            return buf;
        }

        function applyPCGContrast(buf) {
            const W = imageData.width, H = imageData.height;
            const cx = W/2, cy = H/2, maxD = Math.sqrt(cx*cx+cy*cy);

            const doseBoost = gadoDose / 0.1;   // normalised to standard dose
            const lBoost = (lesionEnh / 100) * doseBoost * 100;
            const fatSup = fatSuppression / 100;

            // Sequence-specific LUT
            const seqMap = {
                T1_gado:   (v) => v,
                T1_fat_sat:(v) => v * (1 - fatSup * 0.6),
                FLAIR_gado:(v) => v < 80 ? v * 0.2 : v,   // suppress CSF
                DWI:       (v) => 255 - v                  // diffusion inversion
            };
            const seqFn = seqMap[mriSequence] || seqMap.T1_gado;

            for (let i = 0; i < buf.length; i += 4) {
                const pixIdx = i / 4;
                const x = pixIdx % W, y = Math.floor(pixIdx / W);
                const r = Math.sqrt((x-cx)**2+(y-cy)**2) / maxD;

                let v = seqFn(buf[i]);

                // Lesion enhancement: small bright foci
                const isLesion = (r > 0.1 && r < 0.35) && (Math.sin(x*0.2)*Math.sin(y*0.2) > 0.5);
                if (isLesion) v += lBoost;

                // Fat suppression darkens peripheral fat ring
                if (r > 0.65) v *= (1 - fatSup * 0.8);

                buf[i] = buf[i+1] = buf[i+2] = Math.max(0, Math.min(255, v));
            }
            return buf;
        }

        // ─────────────────────────────────────────────
        // WINDOWING + BRIGHTNESS/CONTRAST
        // ─────────────────────────────────────────────
        function applyWindowingAndBC(buf) {
            const minV = windowCenter - windowWidth / 2;
            const maxV = windowCenter + windowWidth / 2;
            const range = maxV - minV || 1;

            for (let i = 0; i < buf.length; i += 4) {
                let v = buf[i];
                v = ((v - minV) / range) * 255;
                v = ((v - 128) * (contrast / 100)) + 128;
                v += brightness;
                v = Math.max(0, Math.min(255, v));
                buf[i] = buf[i+1] = buf[i+2] = v;
            }
            return buf;
        }

        // ─────────────────────────────────────────────
        // MAIN REDRAW
        // ─────────────────────────────────────────────
        function redraw() {
            canvas.width  = imageData.width;
            canvas.height = imageData.height;

            let buf = generateBasePixels();

            if (activeContrastTab === 'intrinsic')  buf = applyIntrinsicContrast(buf);
            if (activeContrastTab === 'exo-iode')   buf = applyPCIContrast(buf);
            if (activeContrastTab === 'exo-gado')   buf = applyPCGContrast(buf);

            buf = applyWindowingAndBC(buf);

            const imgData = new ImageData(buf, imageData.width, imageData.height);
            ctx.putImageData(imgData, 0, 0);

            // Update badge
            const labels = {
                intrinsic: '🔬 Contraste Tissulaire',
                'exo-iode': '💉 PCI – Contraste Iodé',
                'exo-gado': '🧲 PCG – Gadolinium'
            };
            document.getElementById('contrastBadge').textContent = labels[activeContrastTab];
        }

        // ─────────────────────────────────────────────
        // PRESETS (all tabs)
        // ─────────────────────────────────────────────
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
            windowCenter = p.wc;
            windowWidth  = p.ww;
            document.getElementById('windowCenterSlider').value = p.wc;
            document.getElementById('windowWidthSlider').value  = p.ww;
            document.getElementById('windowCenterValue').textContent = p.wc;
            document.getElementById('windowWidthValue').textContent  = p.ww;

            if (p.tab === 'intrinsic') {
                mriWeighting  = p.mriW;
                tissueDensity = p.density;
                tissueBone    = p.bone;
                document.getElementById('mriWeightingSelect').value    = p.mriW;
                document.getElementById('mriWeightingValue').textContent = p.mriW;
                document.getElementById('tissueDensitySlider').value   = p.density;
                document.getElementById('tissueDensityValue').textContent = p.density + ' UH';
                document.getElementById('tissueBoneSlider').value      = p.bone;
                document.getElementById('tissueBoneValue').textContent = p.bone + '%';
            }
            if (p.tab === 'exo-iode') {
                injectionPhase = p.phase;
                iodineConc     = p.iodine;
                vascularEnh    = p.vasc;
                organOpac      = p.organ;
                document.getElementById('injectionPhaseSelect').value  = p.phase;
                document.getElementById('iodineConcentrationSlider').value = p.iodine;
                document.getElementById('iodineConcentrationValue').textContent = p.iodine;
                document.getElementById('vascularEnhancementSlider').value = p.vasc;
                document.getElementById('vascularEnhancementValue').textContent = p.vasc + '%';
                document.getElementById('organOpacificationSlider').value = p.organ;
                document.getElementById('organOpacificationValue').textContent = p.organ + '%';
            }
            if (p.tab === 'exo-gado') {
                mriSequence   = p.seq;
                gadoDose      = p.dose;
                lesionEnh     = p.lesion;
                fatSuppression = p.fat;
                document.getElementById('mriSequenceSelect').value     = p.seq;
                document.getElementById('gadoliniumDoseSlider').value  = p.dose;
                document.getElementById('gadoliniumDoseValue').textContent = p.dose.toFixed(2);
                document.getElementById('lesionEnhancementSlider').value = p.lesion;
                document.getElementById('lesionEnhancementValue').textContent = p.lesion + '%';
                document.getElementById('fatSuppressionSlider').value  = p.fat;
                document.getElementById('fatSuppressionValue').textContent = p.fat + '%';
            }

            redraw();
        }

        // ─────────────────────────────────────────────
        // ZOOM & PAN
        // ─────────────────────────────────────────────
        function render() {
            canvas.style.width     = (canvas.width  * zoom) + 'px';
            canvas.style.height    = (canvas.height * zoom) + 'px';
            canvas.style.transform = `translate(${panX}px, ${panY}px)`;
            document.getElementById('zoomIndicator').textContent = Math.round(zoom * 100) + '%';
        }

        function setZoom(z) {
            zoom = Math.max(0.1, Math.min(5, z));
            document.getElementById('zoomSlider').value = zoom * 100;
            document.getElementById('zoomValue').textContent = Math.round(zoom * 100) + '%';
            render();
        }
        function zoomIn()  { setZoom(zoom * 1.2); }
        function zoomOut() { setZoom(zoom / 1.2); }

        function fitToScreen() {
            const c = canvas.parentElement;
            setZoom(Math.min((c.clientWidth-40)/canvas.width, (c.clientHeight-40)/canvas.height));
            panX = panY = 0; render();
        }
        function actualSize() { setZoom(1); panX = panY = 0; render(); }

        function resetView() {
            zoom = 1; brightness = 0; contrast = 100;
            windowCenter = imageData.windowCenter;
            windowWidth  = imageData.windowWidth;
            panX = panY = 0;
            document.getElementById('zoomSlider').value       = 100;
            document.getElementById('brightnessSlider').value = 0;
            document.getElementById('contrastSlider').value   = 100;
            document.getElementById('windowCenterSlider').value = windowCenter;
            document.getElementById('windowWidthSlider').value  = windowWidth;
            document.getElementById('zoomValue').textContent       = '100%';
            document.getElementById('brightnessValue').textContent = '0';
            document.getElementById('contrastValue').textContent   = '100%';
            document.getElementById('windowCenterValue').textContent = windowCenter;
            document.getElementById('windowWidthValue').textContent  = windowWidth;
            redraw(); render();
        }

        // Sliders
        document.getElementById('zoomSlider').addEventListener('input', e => setZoom(e.target.value/100));
        document.getElementById('brightnessSlider').addEventListener('input', e => {
            brightness = parseInt(e.target.value);
            document.getElementById('brightnessValue').textContent = brightness;
            redraw();
        });
        document.getElementById('contrastSlider').addEventListener('input', e => {
            contrast = parseInt(e.target.value);
            document.getElementById('contrastValue').textContent = contrast + '%';
            redraw();
        });
        document.getElementById('windowCenterSlider').addEventListener('input', e => {
            windowCenter = parseInt(e.target.value);
            document.getElementById('windowCenterValue').textContent = windowCenter;
            redraw();
        });
        document.getElementById('windowWidthSlider').addEventListener('input', e => {
            windowWidth = parseInt(e.target.value);
            document.getElementById('windowWidthValue').textContent = windowWidth;
            redraw();
        });

        // Mouse wheel zoom
        canvas.addEventListener('wheel', e => { e.preventDefault(); e.deltaY < 0 ? zoomIn() : zoomOut(); });

        // Pan
        canvas.addEventListener('mousedown', e => { isDragging=true; lastX=e.clientX; lastY=e.clientY; canvas.style.cursor='grabbing'; });
        document.addEventListener('mousemove', e => {
            if (!isDragging) return;
            panX += e.clientX - lastX; panY += e.clientY - lastY;
            lastX = e.clientX; lastY = e.clientY;
            render();
        });
        document.addEventListener('mouseup', () => { isDragging=false; canvas.style.cursor='move'; });

        // Init
        redraw();
        fitToScreen();
    </script>
</body>
</html>
