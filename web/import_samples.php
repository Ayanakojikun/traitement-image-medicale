<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(60);

$conn = new mysqli('localhost', 'root', '', 'dicom_medical_images');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Sample DICOM data
$samples = [
    // Patient 1 - CT Scans
    ['a1b2c3d4e5f6g7h8', '20240115', 'CT', 'Brain without contrast', 1, 512, 512, 2.5, 0.5, 0.5, 40, 80, 'uploads/dicom/ct_brain_001.dcm'],
    ['a1b2c3d4e5f6g7h8', '20240115', 'CT', 'Brain without contrast', 2, 512, 512, 2.5, 0.5, 0.5, 40, 80, 'uploads/dicom/ct_brain_002.dcm'],
    ['a1b2c3d4e5f6g7h8', '20240220', 'CT', 'Chest CT Angio', 1, 512, 512, 1.25, 0.7, 0.7, 50, 350, 'uploads/dicom/ct_chest_001.dcm'],
    ['a1b2c3d4e5f6g7h8', '20240220', 'CT', 'Abdomen/Pelvis with contrast', 2, 512, 512, 3.0, 0.8, 0.8, 60, 400, 'uploads/dicom/ct_abdomen_001.dcm'],
    
    // Patient 2 - MRI Scans
    ['b2c3d4e5f6g7h8i9', '20240305', 'MR', 'Brain MRI T1', 1, 256, 256, 5.0, 1.0, 1.0, 300, 600, 'uploads/dicom/mri_brain_t1_001.dcm'],
    ['b2c3d4e5f6g7h8i9', '20240305', 'MR', 'Brain MRI T2', 2, 256, 256, 5.0, 1.0, 1.0, 350, 700, 'uploads/dicom/mri_brain_t2_001.dcm'],
    ['b2c3d4e5f6g7h8i9', '20240412', 'MR', 'Knee MRI', 1, 256, 256, 3.0, 0.5, 0.5, 250, 500, 'uploads/dicom/mri_knee_001.dcm'],
    ['b2c3d4e5f6g7h8i9', '20240412', 'MR', 'Knee MRI', 2, 256, 256, 3.0, 0.5, 0.5, 250, 500, 'uploads/dicom/mri_knee_002.dcm'],
    
    // Patient 3 - X-Ray
    ['c3d4e5f6g7h8i9j0', '20240518', 'CR', 'Chest PA', 1, 2048, 2048, null, 0.15, 0.15, 200, 2000, 'uploads/dicom/xray_chest_pa_001.dcm'],
    ['c3d4e5f6g7h8i9j0', '20240518', 'CR', 'Chest Lateral', 2, 2048, 2048, null, 0.15, 0.15, 200, 2000, 'uploads/dicom/xray_chest_lat_001.dcm'],
    ['c3d4e5f6g7h8i9j0', '20240625', 'DX', 'Hand AP', 1, 2048, 2048, null, 0.1, 0.1, 150, 1500, 'uploads/dicom/xray_hand_001.dcm'],
    
    // Patient 4 - Ultrasound
    ['d4e5f6g7h8i9j0k1', '20240710', 'US', 'Abdomen Ultrasound', 1, 640, 480, null, 0.2, 0.2, 128, 256, 'uploads/dicom/us_abdomen_001.dcm'],
    ['d4e5f6g7h8i9j0k1', '20240710', 'US', 'Abdomen Ultrasound', 2, 640, 480, null, 0.2, 0.2, 128, 256, 'uploads/dicom/us_abdomen_002.dcm'],
    ['d4e5f6g7h8i9j0k1', '20240815', 'US', 'Thyroid Ultrasound', 1, 640, 480, null, 0.15, 0.15, 128, 256, 'uploads/dicom/us_thyroid_001.dcm'],
    
    // Patient 5 - Mixed
    ['e5f6g7h8i9j0k1l2', '20240920', 'CT', 'Spine CT', 1, 512, 512, 1.5, 0.6, 0.6, 45, 300, 'uploads/dicom/ct_spine_001.dcm'],
    ['e5f6g7h8i9j0k1l2', '20240920', 'CT', 'Spine CT', 2, 512, 512, 1.5, 0.6, 0.6, 45, 300, 'uploads/dicom/ct_spine_002.dcm'],
    ['e5f6g7h8i9j0k1l2', '20241105', 'MR', 'Lumbar Spine MRI', 1, 256, 256, 4.0, 0.9, 0.9, 280, 560, 'uploads/dicom/mri_spine_001.dcm'],
    ['e5f6g7h8i9j0k1l2', '20241105', 'MR', 'Lumbar Spine MRI', 2, 256, 256, 4.0, 0.9, 0.9, 280, 560, 'uploads/dicom/mri_spine_002.dcm'],
    ['e5f6g7h8i9j0k1l2', '20241220', 'PT', 'Whole Body PET/CT', 1, 128, 128, 5.0, 4.0, 4.0, 400, 800, 'uploads/dicom/pet_wholebody_001.dcm'],
    
    // Recent studies
    ['a1b2c3d4e5f6g7h8', '20250110', 'CT', 'Chest CT Angio', 3, 512, 512, 1.0, 0.6, 0.6, 50, 350, 'uploads/dicom/ct_chest_recent_001.dcm'],
    ['b2c3d4e5f6g7h8i9', '20250125', 'MR', 'Brain MRI T1', 3, 256, 256, 5.0, 1.0, 1.0, 300, 600, 'uploads/dicom/mri_brain_recent_001.dcm'],
    ['c3d4e5f6g7h8i9j0', '20250205', 'CR', 'Chest PA', 3, 2048, 2048, null, 0.15, 0.15, 200, 2000, 'uploads/dicom/xray_chest_recent_001.dcm'],
    ['d4e5f6g7h8i9j0k1', '20250215', 'US', 'Cardiac Echo', 3, 640, 480, null, 0.2, 0.2, 128, 256, 'uploads/dicom/us_cardiac_001.dcm'],
    ['e5f6g7h8i9j0k1l2', '20250220', 'NM', 'Bone Scan', 3, 256, 256, null, 2.0, 2.0, 200, 400, 'uploads/dicom/nm_bone_001.dcm'],
];

$inserted = 0;
$errors = 0;

echo "<!DOCTYPE html><html><head><title>Importing DICOM Data</title>";
echo "<style>
body { font-family: Arial; padding: 20px; background: #f5f5f5; }
.container { max-width: 800px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; }
.success { color: green; }
.error { color: red; }
.progress { background: #e0e0e0; height: 30px; border-radius: 5px; margin: 20px 0; }
.progress-bar { background: #4CAF50; height: 100%; border-radius: 5px; transition: width 0.3s; }
.record { padding: 8px; margin: 5px 0; background: #f9f9f9; border-left: 3px solid #4CAF50; }
</style></head><body><div class='container'>";

echo "<h1>🏥 Importing Sample DICOM Data</h1>";
echo "<p>Inserting " . count($samples) . " records...</p>";

$total = count($samples);
$current = 0;

foreach ($samples as $data) {
    $current++;
    $percent = round(($current / $total) * 100);
    
    $sql = "INSERT IGNORE INTO dicom_images 
        (patient_id, study_date, modality, series_description, series_number, 
         image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y,
         window_center, window_width, file_path) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    
    if ($stmt) {
        $stmt->bind_param("ssssiiiddddds", 
            $data[0], $data[1], $data[2], $data[3], $data[4], 
            $data[5], $data[6], $data[7], $data[8], $data[9], 
            $data[10], $data[11], $data[12]);
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $inserted++;
                echo "<div class='record'><span class='success'>✓</span> Inserted: {$data[2]} - {$data[3]} (Patient: " . substr($data[0], 0, 8) . "...)</div>";
            } else {
                echo "<div class='record' style='border-left-color:#aaa'><span style='color:#aaa'>⏭</span> Skipped (already exists): {$data[2]} - {$data[3]}</div>";
            }
        } else {
            $errors++;
            echo "<div class='record'><span class='error'>✗</span> Error: " . $stmt->error . "</div>";
        }
        
        $stmt->close();
    } else {
        $errors++;
        echo "<div class='record'><span class='error'>✗</span> Prepare failed: " . $conn->error . "</div>";
    }
    
    // Show progress
    echo "<div class='progress'><div class='progress-bar' style='width: {$percent}%'></div></div>";
    echo "<p>Progress: {$current}/{$total} ({$percent}%)</p>";
    
    flush();
    ob_flush();
}

echo "<hr>";
echo "<h2 class='success'>✅ Import Complete!</h2>";
echo "<p><strong>Successfully inserted:</strong> $inserted records</p>";
echo "<p><strong>Errors:</strong> $errors</p>";

// Show summary
$result = $conn->query("SELECT COUNT(*) as total FROM dicom_images");
$row = $result->fetch_assoc();
echo "<p><strong>Total records in database:</strong> " . $row['total'] . "</p>";

$result = $conn->query("SELECT COUNT(DISTINCT patient_id) as patients FROM dicom_images");
$row = $result->fetch_assoc();
echo "<p><strong>Total patients:</strong> " . $row['patients'] . "</p>";

$result = $conn->query("SELECT COUNT(DISTINCT modality) as modalities FROM dicom_images");
$row = $result->fetch_assoc();
echo "<p><strong>Total modalities:</strong> " . $row['modalities'] . "</p>";

echo "<p style='margin-top: 30px;'><a href='index.php' style='background: #4CAF50; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Go to Dashboard</a></p>";

echo "</div></body></html>";

$conn->close();
?>
