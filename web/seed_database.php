<?php
/**
 * Seed Database with Sample DICOM Data
 * This script populates the database with realistic sample DICOM metadata
 */

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'dicom_medical_images');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Sample data arrays
$modalities = ['CT', 'MR', 'CR', 'DX', 'US', 'PT', 'NM'];
$series_descriptions = [
    'CT' => ['Brain without contrast', 'Chest CT Angio', 'Abdomen/Pelvis with contrast', 'Spine CT'],
    'MR' => ['Brain MRI T1', 'Brain MRI T2', 'Knee MRI', 'Lumbar Spine MRI'],
    'CR' => ['Chest PA', 'Chest Lateral', 'Abdomen AP'],
    'DX' => ['Hand AP', 'Foot Lateral', 'Pelvis AP'],
    'US' => ['Abdomen Ultrasound', 'Thyroid Ultrasound', 'Cardiac Echo'],
    'PT' => ['Whole Body PET/CT', 'Brain PET'],
    'NM' => ['Bone Scan', 'Cardiac Perfusion']
];

$patient_names = ['PATIENT_001', 'PATIENT_002', 'PATIENT_003', 'PATIENT_004', 'PATIENT_005'];

$inserted = 0;
$errors = 0;

echo "<!DOCTYPE html>
<html>
<head>
    <title>Database Seeding</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px;
            margin: 0;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            padding: 40px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        h1 {
            color: #667eea;
            margin-bottom: 30px;
        }
        .progress {
            background: #f0f0f0;
            border-radius: 10px;
            padding: 20px;
            margin: 20px 0;
        }
        .success {
            color: #28a745;
            font-weight: bold;
        }
        .error {
            color: #dc3545;
            font-weight: bold;
        }
        .btn {
            display: inline-block;
            padding: 12px 30px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            margin-top: 20px;
        }
        .btn:hover {
            background: #5568d3;
        }
        .record {
            padding: 10px;
            margin: 5px 0;
            background: #f8f9fa;
            border-radius: 5px;
            border-left: 4px solid #667eea;
        }
    </style>
</head>
<body>
    <div class='container'>
        <h1>🏥 Seeding DICOM Database</h1>
        <div class='progress'>";

// Generate sample data
for ($patient_idx = 0; $patient_idx < 5; $patient_idx++) {
    $patient_id = hash('sha256', $patient_names[$patient_idx]);
    $patient_id = substr($patient_id, 0, 16);
    
    // Generate 3-5 studies per patient
    $num_studies = rand(3, 5);
    
    for ($study_idx = 0; $study_idx < $num_studies; $study_idx++) {
        // Random study date in the last 2 years
        $days_ago = rand(1, 730);
        $study_date = date('Ymd', strtotime("-$days_ago days"));
        
        // Random modality
        $modality = $modalities[array_rand($modalities)];
        
        // Get appropriate series descriptions for this modality
        $descriptions = $series_descriptions[$modality];
        
        // Generate 2-4 series per study
        $num_series = rand(2, 4);
        
        for ($series_idx = 1; $series_idx <= $num_series; $series_idx++) {
            $series_description = $descriptions[array_rand($descriptions)];
            
            // Random image dimensions based on modality
            $dimensions = [
                'CT' => [512, 512],
                'MR' => [256, 256],
                'CR' => [2048, 2048],
                'DX' => [2048, 2048],
                'US' => [640, 480],
                'PT' => [128, 128],
                'NM' => [256, 256]
            ];
            
            list($width, $height) = $dimensions[$modality];
            
            // Random slice thickness and pixel spacing
            $slice_thickness = round(rand(10, 50) / 10, 1); // 1.0 to 5.0 mm
            $pixel_spacing_x = round(rand(5, 20) / 10, 2); // 0.5 to 2.0 mm
            $pixel_spacing_y = $pixel_spacing_x;
            
            // Random window settings
            $window_center = rand(40, 400);
            $window_width = rand(200, 2000);
            
            // File path (simulated)
            $file_path = "uploads/dicom/sample_{$patient_idx}_{$study_idx}_{$series_idx}.dcm";
            
            // Insert into database
            $stmt = $conn->prepare("INSERT INTO dicom_images 
                (patient_id, study_date, modality, series_description, series_number, 
                 image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y,
                 window_center, window_width, file_path) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                file_path = VALUES(file_path), 
                import_timestamp = CURRENT_TIMESTAMP");
            
            $stmt->bind_param("ssssiiiddddds", 
                $patient_id, $study_date, $modality, $series_description, 
                $series_idx, $width, $height, $slice_thickness,
                $pixel_spacing_x, $pixel_spacing_y, $window_center, $window_width, $file_path);
            
            if ($stmt->execute()) {
                $inserted++;
                echo "<div class='record'>
                    <span class='success'>✓</span> Inserted: Patient " . substr($patient_id, 0, 8) . 
                    " | Date: $study_date | Modality: $modality | Series: $series_description
                </div>";
            } else {
                $errors++;
                echo "<div class='record'>
                    <span class='error'>✗</span> Error: " . $stmt->error . "
                </div>";
            }
            
            $stmt->close();
            
            // Flush output to show progress
            if ($inserted % 5 == 0) {
                flush();
                ob_flush();
            }
        }
    }
}

echo "</div>
        <div style='margin-top: 30px; padding: 20px; background: #d4edda; border-radius: 10px; color: #155724;'>
            <h2>✅ Seeding Complete!</h2>
            <p><strong>Successfully inserted:</strong> $inserted records</p>
            <p><strong>Errors:</strong> $errors</p>
        </div>
        
        <div style='margin-top: 20px;'>
            <h3>Sample Data Summary:</h3>
            <ul>
                <li>5 Patients</li>
                <li>Multiple studies per patient (spanning 2 years)</li>
                <li>Various modalities: CT, MR, CR, DX, US, PT, NM</li>
                <li>Realistic metadata (dimensions, spacing, window settings)</li>
            </ul>
        </div>
        
        <a href='index.php' class='btn'>View Dashboard</a>
    </div>
</body>
</html>";

$conn->close();
?>
