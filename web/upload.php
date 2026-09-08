<?php
/**
 * DICOM File Upload Handler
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

$upload_dir = '../uploads/dicom/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

$success_count = 0;
$error_count = 0;
$messages = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['dicom_files'])) {
    $files = $_FILES['dicom_files'];
    $patient_id_input = $_POST['patient_id'] ?? '';
    
    for ($i = 0; $i < count($files['name']); $i++) {
        if ($files['error'][$i] === UPLOAD_ERR_OK) {
            $tmp_name = $files['tmp_name'][$i];
            $name = basename($files['name'][$i]);
            $target_file = $upload_dir . uniqid() . '_' . $name;
            
            if (move_uploaded_file($tmp_name, $target_file)) {
                // Extract basic metadata (simplified version)
                $patient_id = !empty($patient_id_input) ? hash('sha256', $patient_id_input) : hash('sha256', uniqid());
                $patient_id = substr($patient_id, 0, 16);
                
                $study_date = date('Ymd');
                $modality = 'CT'; // Default, would be extracted from DICOM in full implementation
                $series_description = 'Imported via web interface';
                $series_number = $i + 1;
                
                // Insert into database
                $stmt = $conn->prepare("INSERT INTO dicom_images 
                    (patient_id, study_date, modality, series_description, series_number, 
                     image_width, image_height, file_path) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    file_path = VALUES(file_path), 
                    import_timestamp = CURRENT_TIMESTAMP");
                
                $width = 512;
                $height = 512;
                
                $stmt->bind_param("ssssiiss", 
                    $patient_id, $study_date, $modality, $series_description, 
                    $series_number, $width, $height, $target_file);
                
                if ($stmt->execute()) {
                    $success_count++;
                    $messages[] = "✓ Successfully imported: $name";
                } else {
                    $error_count++;
                    $messages[] = "✗ Database error for: $name";
                }
                
                $stmt->close();
            } else {
                $error_count++;
                $messages[] = "✗ Failed to upload: $name";
            }
        } else {
            $error_count++;
            $messages[] = "✗ Upload error for file $i";
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Results - DICOM Processing</title>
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
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .container {
            max-width: 800px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            padding: 40px;
        }
        
        h1 {
            color: #667eea;
            margin-bottom: 30px;
            text-align: center;
        }
        
        .summary {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-box {
            padding: 20px;
            border-radius: 10px;
            text-align: center;
        }
        
        .stat-box.success {
            background: #d4edda;
            color: #155724;
        }
        
        .stat-box.error {
            background: #f8d7da;
            color: #721c24;
        }
        
        .stat-box h2 {
            font-size: 3em;
            margin-bottom: 10px;
        }
        
        .messages {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            max-height: 400px;
            overflow-y: auto;
        }
        
        .message {
            padding: 10px;
            margin-bottom: 10px;
            border-radius: 5px;
            background: white;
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
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .btn:hover {
            background: #5568d3;
            transform: translateY(-2px);
        }
        
        .btn-center {
            text-align: center;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Upload Results</h1>
        
        <div class="summary">
            <div class="stat-box success">
                <h2><?php echo $success_count; ?></h2>
                <p>Files Imported Successfully</p>
            </div>
            <div class="stat-box error">
                <h2><?php echo $error_count; ?></h2>
                <p>Files Failed</p>
            </div>
        </div>
        
        <?php if (!empty($messages)): ?>
        <div class="messages">
            <?php foreach ($messages as $message): ?>
                <div class="message"><?php echo htmlspecialchars($message); ?></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        
        <div class="btn-center">
            <a href="index.php" class="btn">Back to Dashboard</a>
        </div>
    </div>
</body>
</html>
