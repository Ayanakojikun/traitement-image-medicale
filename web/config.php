<?php
/**
 * Global configuration for the DICOM web application.
 * Edit this file to match your environment.
 */

// ── Python executable ─────────────────────────────────────────────────────
// Full path to the Python installation that has numpy, scipy, pillow, pydicom
define('PYTHON_EXE', 'C:\\Python314\\python.exe');

// Site-packages directory where numpy/scipy/pillow were installed
// (pip installed them here because of the project working directory)
define('PYTHON_SITE_PACKAGES',
    'C:\\Users\\Said\\Desktop\\xamppp\\htdocs\\traitement_d\'image\\Lib\\site-packages');

// ── Orthanc server ────────────────────────────────────────────────────────
define('ORTHANC_URL',  'http://localhost:8042');
define('ORTHANC_USER', '');   // set if authentication is enabled
define('ORTHANC_PASS', '');

// ── MySQL database ────────────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'dicom_medical_images');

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

    // Windows: set PYTHONPATH inline before the command
    $pythonPath = PYTHON_SITE_PACKAGES;
    $python     = PYTHON_EXE;

    return "set PYTHONPATH={$pythonPath} && "
         . escapeshellarg($python)
         . ' ' . escapeshellarg($scriptPath)
         . $argStr
         . ' 2>&1';
}