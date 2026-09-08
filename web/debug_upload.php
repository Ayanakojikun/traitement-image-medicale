<?php
// Debug endpoint - shows exactly what PHP receives
header('Content-Type: application/json');

$info = [
    'php_version'          => PHP_VERSION,
    'upload_max_filesize'  => ini_get('upload_max_filesize'),
    'post_max_size'        => ini_get('post_max_size'),
    'files_received'       => !empty($_FILES),
    'files_detail'         => [],
    'orthanc_reachable'    => false,
    'orthanc_response'     => null,
];

// Check files
foreach ($_FILES as $key => $f) {
    $info['files_detail'][$key] = [
        'name'  => $f['name'],
        'size'  => $f['size'],
        'error' => $f['error'],
        'tmp'   => $f['tmp_name'],
        'exists'=> file_exists($f['tmp_name']),
    ];
}

// Test Orthanc connection
$ch = curl_init('http://localhost:8042/system');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
$r = curl_exec($ch);
$c = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
$info['orthanc_reachable'] = ($c === 200);
$info['orthanc_version']   = json_decode($r, true)['Version'] ?? 'unknown';

// If file received, try uploading to Orthanc
if (!empty($_FILES['dicom_file']) && $_FILES['dicom_file']['error'] === 0) {
    $bytes = file_get_contents($_FILES['dicom_file']['tmp_name']);
    $info['file_read_ok'] = ($bytes !== false);
    $info['file_bytes']   = strlen($bytes ?? '');

    $ch = curl_init('http://localhost:8042/instances');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $bytes,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/dicom'],
        CURLOPT_TIMEOUT        => 60,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    $info['orthanc_upload_code']     = $code;
    $info['orthanc_upload_response'] = substr($resp, 0, 500);
    $info['orthanc_curl_error']      = $cerr;
}

echo json_encode($info, JSON_PRETTY_PRINT);
