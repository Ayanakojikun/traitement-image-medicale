<?php
// Quick database seeding - simple version
$conn = new mysqli('localhost', 'root', '', 'dicom_medical_images');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$data = [
    ['a1b2c3d4e5f6g7h8', '20240115', 'CT', 'Brain without contrast', 1, 512, 512, 2.5, 0.5, 0.5, 40, 80],
    ['a1b2c3d4e5f6g7h8', '20240220', 'CT', 'Chest CT Angio', 1, 512, 512, 1.25, 0.7, 0.7, 50, 350],
    ['b2c3d4e5f6g7h8i9', '20240305', 'MR', 'Brain MRI T1', 1, 256, 256, 5.0, 1.0, 1.0, 300, 600],
    ['b2c3d4e5f6g7h8i9', '20240412', 'MR', 'Knee MRI', 1, 256, 256, 3.0, 0.5, 0.5, 250, 500],
    ['c3d4e5f6g7h8i9j0', '20240518', 'CR', 'Chest PA', 1, 2048, 2048, NULL, 0.15, 0.15, 200, 2000],
    ['c3d4e5f6g7h8i9j0', '20240625', 'DX', 'Hand AP', 1, 2048, 2048, NULL, 0.1, 0.1, 150, 1500],
    ['d4e5f6g7h8i9j0k1', '20240710', 'US', 'Abdomen Ultrasound', 1, 640, 480, NULL, 0.2, 0.2, 128, 256],
    ['d4e5f6g7h8i9j0k1', '20240815', 'US', 'Thyroid Ultrasound', 1, 640, 480, NULL, 0.15, 0.15, 128, 256],
    ['e5f6g7h8i9j0k1l2', '20240920', 'CT', 'Spine CT', 1, 512, 512, 1.5, 0.6, 0.6, 45, 300],
    ['e5f6g7h8i9j0k1l2', '20241105', 'MR', 'Lumbar Spine MRI', 1, 256, 256, 4.0, 0.9, 0.9, 280, 560],
    ['e5f6g7h8i9j0k1l2', '20241220', 'PT', 'Whole Body PET/CT', 1, 128, 128, 5.0, 4.0, 4.0, 400, 800],
    ['a1b2c3d4e5f6g7h8', '20250110', 'CT', 'Chest CT Angio', 2, 512, 512, 1.0, 0.6, 0.6, 50, 350],
    ['b2c3d4e5f6g7h8i9', '20250125', 'MR', 'Brain MRI T2', 2, 256, 256, 5.0, 1.0, 1.0, 350, 700],
    ['c3d4e5f6g7h8i9j0', '20250205', 'CR', 'Chest Lateral', 2, 2048, 2048, NULL, 0.15, 0.15, 200, 2000],
    ['d4e5f6g7h8i9j0k1', '20250215', 'US', 'Cardiac Echo', 2, 640, 480, NULL, 0.2, 0.2, 128, 256],
    ['e5f6g7h8i9j0k1l2', '20250220', 'NM', 'Bone Scan', 2, 256, 256, NULL, 2.0, 2.0, 200, 400],
];

$inserted = 0;
foreach ($data as $idx => $row) {
    $file_path = "uploads/dicom/sample_" . $idx . ".dcm";
    $stmt = $conn->prepare("INSERT INTO dicom_images 
        (patient_id, study_date, modality, series_description, series_number, 
         image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y,
         window_center, window_width, file_path) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    $stmt->bind_param("ssssiiiddddds", 
        $row[0], $row[1], $row[2], $row[3], $row[4], $row[5], $row[6], 
        $row[7], $row[8], $row[9], $row[10], $row[11], $file_path);
    
    if ($stmt->execute()) $inserted++;
    $stmt->close();
}

$conn->close();

header('Location: index.php?seeded=' . $inserted);
?>
