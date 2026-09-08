<?php
/**
 * Orthanc Integration Bridge
 * Connects the local web app to Orthanc DICOM server (localhost:8042)
 */

require_once __DIR__ . '/config.php';

/**
 * Generic Orthanc REST call
 */
function orthanc(string $path, string $method = 'GET', $body = null): array {
    $ch = curl_init(ORTHANC_URL . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    if (ORTHANC_USER) curl_setopt($ch, CURLOPT_USERPWD, ORTHANC_USER . ':' . ORTHANC_PASS);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body));
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $resp, 'data' => json_decode($resp, true)];
}

/**
 * Upload a DICOM file to Orthanc
 */
function orthanc_upload(string $filepath): array {
    $ch = curl_init(ORTHANC_URL . '/instances');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => file_get_contents($filepath),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/dicom'],
        CURLOPT_TIMEOUT        => 60,
    ]);
    if (ORTHANC_USER) curl_setopt($ch, CURLOPT_USERPWD, ORTHANC_USER . ':' . ORTHANC_PASS);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'data' => json_decode($resp, true)];
}

/**
 * Sync an Orthanc instance into MySQL
 */
function sync_instance_to_db(string $instanceId, mysqli $conn): bool {
    $r = orthanc("/instances/$instanceId");
    if ($r['code'] !== 200) return false;
    $inst = $r['data'];

    $tags = orthanc("/instances/$instanceId/simplified-tags")['data'] ?? [];

    $patient_name  = $tags['PatientName']        ?? 'Unknown';
    $patient_id    = $tags['PatientID']           ?? $instanceId;
    $study_date    = $tags['StudyDate']           ?? date('Ymd');
    $modality      = $tags['Modality']            ?? 'OT';
    $series_desc   = $tags['SeriesDescription']   ?? ($tags['StudyDescription'] ?? '');
    $series_number = intval($tags['SeriesNumber'] ?? 1);
    $rows          = intval($tags['Rows']         ?? 512);
    $cols          = intval($tags['Columns']      ?? 512);
    $slice_thick   = floatval($tags['SliceThickness']  ?? 0) ?: null;
    $psx           = null; $psy = null;
    if (!empty($tags['PixelSpacing'])) {
        $ps = explode('\\', $tags['PixelSpacing']);
        $psx = floatval($ps[0]); $psy = floatval($ps[1] ?? $ps[0]);
    }
    $wc = floatval($tags['WindowCenter'] ?? 128) ?: 128;
    $ww = floatval($tags['WindowWidth']  ?? 256) ?: 256;
    $file_path = "orthanc://$instanceId";

    // Ensure column exists
    $conn->query("ALTER TABLE dicom_images ADD COLUMN IF NOT EXISTS orthanc_id VARCHAR(64) AFTER file_path");
    $conn->query("ALTER TABLE dicom_images ADD COLUMN IF NOT EXISTS patient_name VARCHAR(100) AFTER patient_id");

    $stmt = $conn->prepare("
        INSERT INTO dicom_images
            (patient_id, patient_name, study_date, modality, series_description, series_number,
             image_width, image_height, slice_thickness, pixel_spacing_x, pixel_spacing_y,
             window_center, window_width, file_path, orthanc_id)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            patient_name=VALUES(patient_name), file_path=VALUES(file_path),
            orthanc_id=VALUES(orthanc_id), import_timestamp=CURRENT_TIMESTAMP
    ");
    $stmt->bind_param("sssssiiidddddss",
        $patient_id, $patient_name, $study_date, $modality, $series_desc, $series_number,
        $cols, $rows, $slice_thick, $psx, $psy, $wc, $ww, $file_path, $instanceId
    );
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}
?>
