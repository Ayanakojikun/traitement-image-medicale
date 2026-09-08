<?php
/**
 * Add patient_name column and populate with sample names
 */

$conn = new mysqli('localhost', 'root', '', 'dicom_medical_images');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h1>Adding Patient Names</h1>";

// Add patient_name column if it doesn't exist
$sql = "ALTER TABLE dicom_images ADD COLUMN IF NOT EXISTS patient_name VARCHAR(100) AFTER patient_id";
$conn->query($sql);

echo "<p>✓ Added patient_name column</p>";

// Sample patient names
$patientNames = [
    'a1b2c3d4e5f6g7h8' => 'Jean Dupont',
    'b2c3d4e5f6g7h8i9' => 'Marie Martin',
    'c3d4e5f6g7h8i9j0' => 'Pierre Bernard',
    'd4e5f6g7h8i9j0k1' => 'Sophie Dubois',
    'e5f6g7h8i9j0k1l2' => 'Luc Moreau'
];

// Update existing records with patient names
foreach ($patientNames as $patientId => $name) {
    $stmt = $conn->prepare("UPDATE dicom_images SET patient_name = ? WHERE patient_id = ?");
    $stmt->bind_param("ss", $name, $patientId);
    $stmt->execute();
    echo "<p>✓ Updated records for patient: $name</p>";
    $stmt->close();
}

echo "<h2>✅ Complete!</h2>";
echo "<p><a href='index.php' style='background: #667eea; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Back to Dashboard</a></p>";

$conn->close();
?>
