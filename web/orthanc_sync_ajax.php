<?php
/**
 * Orthanc Sync AJAX endpoint
 * action=status  → returns Orthanc online status + counts
 * action=sync_all → syncs all Orthanc instances into MySQL, returns patient list
 */

ob_start();

require_once __DIR__ . '/config.php';

function orthanc(string $path): array {
    $ch = curl_init(ORTHANC_URL . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'data' => json_decode($resp, true) ?? []];
}

function send(array $data): void {
    ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

$action = $_GET['action'] ?? 'status';

// ── STATUS ────────────────────────────────────────────────────────────────
if ($action === 'status') {
    $r = orthanc('/statistics');
    if ($r['code'] === 200) {
        send([
            'online'    => true,
            'patients'  => $r['data']['CountPatients']  ?? 0,
            'studies'   => $r['data']['CountStudies']   ?? 0,
            'instances' => $r['data']['CountInstances'] ?? 0,
        ]);
    } else {
        send(['online' => false]);
    }
}

// ── SYNC ALL ──────────────────────────────────────────────────────────────
if ($action === 'sync_all') {
    $conn = new mysqli('localhost', 'root', '', 'dicom_medical_images');
    if ($conn->connect_error) {
        send(['success' => false, 'error' => 'DB connection failed: ' . $conn->connect_error]);
    }

    // Ensure columns exist
    $conn->query("ALTER TABLE dicom_images ADD COLUMN IF NOT EXISTS orthanc_id   VARCHAR(64)  AFTER file_path");
    $conn->query("ALTER TABLE dicom_images ADD COLUMN IF NOT EXISTS patient_name VARCHAR(100) AFTER patient_id");

    $instances = orthanc('/instances')['data'] ?? [];
    $synced    = 0;
    $patients  = [];
    $firstStudy = null;

    foreach ($instances as $instanceId) {
        // Get tags
        $tags = orthanc("/instances/$instanceId/simplified-tags")['data'] ?? [];
        $meta = orthanc("/instances/$instanceId")['data'] ?? [];

        $patientName  = trim($tags['PatientName']       ?? 'Unknown');
        $patientId    = trim($tags['PatientID']         ?? $instanceId);
        $studyDate    = trim($tags['StudyDate']         ?? date('Ymd'));
        $modality     = trim($tags['Modality']          ?? 'OT');
        $seriesDesc   = trim($tags['SeriesDescription'] ?? ($tags['StudyDescription'] ?? ''));
        $seriesNumber = intval($tags['SeriesNumber']    ?? 1);
        $rows         = intval($tags['Rows']            ?? 512);
        $cols         = intval($tags['Columns']         ?? 512);
        $sliceThick   = isset($tags['SliceThickness'])  ? floatval($tags['SliceThickness']) : null;
        $wc           = floatval($tags['WindowCenter']  ?? 128) ?: 128;
        $ww           = floatval($tags['WindowWidth']   ?? 256) ?: 256;
        $psx = $psy   = null;
        if (!empty($tags['PixelSpacing'])) {
            $ps  = preg_split('/[\\\\\/]/', $tags['PixelSpacing']);
            $psx = floatval($ps[0] ?? 0) ?: null;
            $psy = floatval($ps[1] ?? $ps[0] ?? 0) ?: null;
        }

        $studyId  = $meta['ParentStudy'] ?? null;

        // Instance → ParentSeries → ParentStudy
        if (!$studyId && !empty($meta['ParentSeries'])) {
            $seriesMeta = orthanc("/series/" . $meta['ParentSeries'])['data'] ?? [];
            $studyId    = $seriesMeta['ParentStudy'] ?? null;
        }

        $filePath = "orthanc://$instanceId";

        $stmt = $conn->prepare("
            INSERT INTO dicom_images
                (patient_id, patient_name, study_date, modality, series_description,
                 series_number, image_width, image_height, slice_thickness,
                 pixel_spacing_x, pixel_spacing_y, window_center, window_width,
                 file_path, orthanc_id)
            VALUES (?,?,?,?,?, ?,?,?,?, ?,?,?,?, ?,?)
            ON DUPLICATE KEY UPDATE
                patient_name     = VALUES(patient_name),
                file_path        = VALUES(file_path),
                orthanc_id       = VALUES(orthanc_id),
                import_timestamp = CURRENT_TIMESTAMP
        ");

        if ($stmt) {
            $stmt->bind_param(
                "sssssiiidddddss",
                $patientId, $patientName, $studyDate, $modality, $seriesDesc,
                $seriesNumber, $cols, $rows, $sliceThick,
                $psx, $psy, $wc, $ww,
                $filePath, $instanceId
            );
            if ($stmt->execute()) {
                $synced++;
                if (!$firstStudy) $firstStudy = $studyId;

                // Add to patient list (deduplicate by study)
                $key = $studyId ?? $patientId;
                if (!isset($patients[$key])) {
                    $patients[$key] = [
                        'name'      => $patientName,
                        'modality'  => $modality,
                        'study_date'=> $studyDate,
                        'study_id'  => $studyId,
                    ];
                }
            }
            $stmt->close();
        }
    }

    $conn->close();

    send([
        'success'        => true,
        'synced'         => $synced,
        'first_study_id' => $firstStudy,
        'patients'       => array_values($patients),
    ]);
}

send(['success' => false, 'error' => 'Unknown action']);
