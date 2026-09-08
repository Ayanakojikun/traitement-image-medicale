<?php
/**
 * Orthanc Proxy — forwards image/resource requests to Orthanc
 * Avoids CORS issues when embedding Orthanc content in the web app
 */

require_once 'orthanc.php';

$path = $_GET['path'] ?? '';

// Whitelist safe paths only
if (!preg_match('#^/instances/[a-f0-9\-]+/(preview|rendered|file|tags|simplified-tags)$#i', $path)
 && !preg_match('#^/instances/[a-f0-9\-]+/frames/\d+/(preview|rendered)$#i', $path)
 && !preg_match('#^/series/[a-f0-9\-]+/(preview|rendered|instances)$#i', $path)
 && !preg_match('#^/studies/[a-f0-9\-]+$#i', $path)) {
    http_response_code(403);
    exit('Forbidden');
}

$ch = curl_init(ORTHANC_URL . $path);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_HEADER         => true,
]);
if (ORTHANC_USER) curl_setopt($ch, CURLOPT_USERPWD, ORTHANC_USER . ':' . ORTHANC_PASS);

$response  = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
curl_close($ch);

$headers = substr($response, 0, $header_size);
$body    = substr($response, $header_size);

http_response_code($http_code);

// Forward content-type
if (preg_match('/Content-Type:\s*([^\r\n]+)/i', $headers, $m)) {
    header('Content-Type: ' . trim($m[1]));
} else {
    header('Content-Type: image/png');
}

header('Cache-Control: max-age=3600');
echo $body;
