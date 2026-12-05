<?php
/**
 * Global configuration for the DICOM web application.
 * Edit this file to match your environment.
 */

// ── Python ────────────────────────────────────────────────────────────────
// Interpréteur Python ayant numpy, scipy, pillow et pydicom.
// Réglable par variable d'environnement, sinon "python" (Windows) ou "python3".
define('PYTHON_EXE', getenv('DICOM_PYTHON') ?: (PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3'));

// Dossier site-packages à ajouter au PYTHONPATH (laisser vide si les paquets
// sont installés dans l'environnement Python par défaut).
define('PYTHON_SITE_PACKAGES', getenv('DICOM_PYTHON_SITE_PACKAGES') ?: '');

// ── Orthanc server ────────────────────────────────────────────────────────
define('ORTHANC_URL',  getenv('ORTHANC_URL') ?: 'http://localhost:8042');
define('ORTHANC_USER', getenv('ORTHANC_USER') ?: '');   // si l'authentification est activée
define('ORTHANC_PASS', getenv('ORTHANC_PASS') ?: '');

// ── MySQL database ────────────────────────────────────────────────────────
define('DB_HOST', getenv('DICOM_DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DICOM_DB_USER') ?: 'root');
define('DB_PASS', getenv('DICOM_DB_PASS') !== false ? getenv('DICOM_DB_PASS') : '');
define('DB_NAME', getenv('DICOM_DB_NAME') ?: 'dicom_medical_images');

// ── Upload directories ────────────────────────────────────────────────────
define('UPLOAD_DICOM_DIR', __DIR__ . '/../uploads/dicom/');
define('UPLOAD_3D_DIR',    __DIR__ . '/../uploads/3d/');

/**
 * Build a shell command that runs a Python script with the correct PYTHONPATH.
 * Use this for every shell_exec() call that invokes Python.
 *
 * @param  string $scriptPath  Full path to the .py file
 * @param  array  $args        Associative array of --arg => value pairs
 * @return string              Ready-to-use shell command string
 */
function pythonCmd(string $scriptPath, array $args = []): string {
    $argStr = '';
    foreach ($args as $flag => $value) {
        $argStr .= ' ' . $flag . ' ' . escapeshellarg((string)$value);
    }

    $prefix = '';
    if (PYTHON_SITE_PACKAGES !== '') {
        // Windows et Linux/macOS n'ont pas la même syntaxe pour une variable d'environnement
        $prefix = PHP_OS_FAMILY === 'Windows'
            ? 'set PYTHONPATH=' . PYTHON_SITE_PACKAGES . ' && '
            : 'PYTHONPATH=' . escapeshellarg(PYTHON_SITE_PACKAGES) . ' ';
    }

    return $prefix
         . escapeshellarg(PYTHON_EXE)
         . ' ' . escapeshellarg($scriptPath)
         . $argStr
         . ' 2>&1';
}