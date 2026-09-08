<?php
require_once 'config.php';

// Test the pythonCmd helper with numpy
$cmd = pythonCmd('', []);
echo "<b>Sample cmd prefix:</b> " . htmlspecialchars(substr($cmd, 0, 100)) . "<br><br>";

// Direct numpy test via pythonCmd approach
$testCmd = 'set PYTHONPATH=' . PYTHON_SITE_PACKAGES . ' && '
         . escapeshellarg(PYTHON_EXE)
         . ' -c "import numpy, scipy, PIL; print(\'OK numpy:\', numpy.__version__, \'scipy:\', scipy.__version__)" 2>&1';

$out = shell_exec($testCmd);
echo "<b>numpy+scipy test:</b> " . htmlspecialchars($out ?? 'NULL') . "<br>";
echo "<b>PYTHON_EXE:</b> " . htmlspecialchars(PYTHON_EXE) . "<br>";
echo "<b>PYTHON_SITE_PACKAGES:</b> " . htmlspecialchars(PYTHON_SITE_PACKAGES) . "<br>";
?>
