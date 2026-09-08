<?php
/**
 * Update database to add patient names
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

$conn = new mysqli('localhost', 'root', '', 'dicom_medical_images');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<!DOCTYPE html><html><head><title>Adding Patient Names</title>";
echo "<style>
body { font-family: Arial; padding: 20px; background: #f5f5f5; }
.container { max-width: 800px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; }
h1 { color: #667eea; }
.success { color: green; }
.btn { display: inline-block; margin-top: 20px; padding: 10px 20px; background: #667eea; color: white; text-decoration: none; border-radius: 5px; }
</style></head><body><div class='container'>";

echo "<h1>🔄 Updating Database with Patient Names</h1>";

// Step 1: Add column if it doesn't exist
echo "<p>Step 1: Adding patient_name column...</p>";
$sql = "SHOW COLUMNS FROM dicom_images LIKE 'patient_name'";
$result = $conn->query($sql);

if ($result->num_rows == 0) {
    $sql = "ALTER TABLE dicom_images ADD COLUMN patient_name VARCHAR(100) AFTER patient_id";
    if ($conn->query($sql)) {
        echo "<p class='success'>✓ Column added successfully</p>";
    } else {
        echo "<p style='color:red'>✗ Error: " . $conn->error . "</p>";
    }
} else {
    echo "<p class='success'>✓ Column already exists</p>";
}

// Step 2: Update existing records with patient names
echo "<p>Step 2: Updating patient names...</p>";

$patientNames = [
    'a1b2c3d4e5f6g7h8' => 'Jean Dupont',
    'b2c3d4e5f6g7h8i9' => 'Marie Martin',
    'c3d4e5f6g7h8i9j0' => 'Pierre Bernard',
    'd4e5f6g7h8i9j0k1' => 'Sophie Dubois',
    'e5f6g7h8i9j0k1l2' => 'Luc Moreau'
];

$updated = 0;
foreach ($patientNames as $patientId => $name) {
    $stmt = $conn->prepare("UPDATE dicom_images SET patient_name = ? WHERE patient_id = ?");
    $stmt->bind_param("ss", $name, $patientId);
    if ($stmt->execute()) {
        $affected = $stmt->affected_rows;
        $updated += $affected;
        echo "<p class='success'>✓ Updated $affected records for: $name</p>";
    }
    $stmt->close();
}

echo "<hr>";
echo "<h2 class='success'>✅ Update Complete!</h2>";
echo "<p>Total records updated: $updated</p>";

// Show summary
$result = $conn->query("SELECT patient_name, COUNT(*) as count FROM dicom_images GROUP BY patient_name");
echo "<h3>Patients in Database:</h3>";
echo "<ul>";
while ($row = $result->fetch_assoc()) {
    $name = $row['patient_name'] ?? 'Unknown';
    echo "<li><strong>$name</strong>: {$row['count']} images</li>";
}
echo "</ul>";

echo "<a href='index.php' class='btn'>Go to Dashboard</a>";
echo "</div></body></html>";

$conn->close();
?>
