<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>Testing Database Insert</h1>";

$conn = new mysqli('localhost', 'root', '', 'dicom_medical_images');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<p>✓ Connected to database</p>";

// Test insert
$sql = "INSERT INTO dicom_images 
    (patient_id, study_date, modality, series_description, series_number, 
     image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y,
     window_center, window_width, file_path) 
    VALUES 
    ('test123456789ab', '20240115', 'CT', 'Test Brain Scan', 1, 512, 512, 2.5, 0.5, 0.5, 40, 80, 'uploads/dicom/test.dcm')";

if ($conn->query($sql) === TRUE) {
    echo "<p>✓ Successfully inserted test record</p>";
    echo "<p>Record ID: " . $conn->insert_id . "</p>";
} else {
    echo "<p>✗ Error: " . $conn->error . "</p>";
}

// Check total records
$result = $conn->query("SELECT COUNT(*) as total FROM dicom_images");
$row = $result->fetch_assoc();
echo "<p>Total records in database: " . $row['total'] . "</p>";

// Show all records
echo "<h2>All Records:</h2>";
$result = $conn->query("SELECT * FROM dicom_images ORDER BY id DESC LIMIT 10");
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>ID</th><th>Patient ID</th><th>Date</th><th>Modality</th><th>Description</th></tr>";
while ($row = $result->fetch_assoc()) {
    echo "<tr>";
    echo "<td>" . $row['id'] . "</td>";
    echo "<td>" . substr($row['patient_id'], 0, 10) . "...</td>";
    echo "<td>" . $row['study_date'] . "</td>";
    echo "<td>" . $row['modality'] . "</td>";
    echo "<td>" . $row['series_description'] . "</td>";
    echo "</tr>";
}
echo "</table>";

$conn->close();

echo "<p><a href='index.php'>Back to Dashboard</a></p>";
?>
