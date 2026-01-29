<?php
// Diagnostic script - delete after use
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<pre>";
echo "PHP Version: " . PHP_VERSION . "\n";
echo "Server: " . ($_SERVER['SERVER_SOFTWARE'] ?? 'Unknown') . "\n\n";

// Check syntax of forgot_password.php
$file = __DIR__ . '/forgot_password.php';
echo "Checking file: $file\n";
echo "File exists: " . (file_exists($file) ? 'YES' : 'NO') . "\n";
echo "File size: " . filesize($file) . " bytes\n";
echo "File lines: " . count(file($file)) . "\n\n";

// Try to parse the file
$output = [];
$returnVar = 0;
exec("php -l " . escapeshellarg($file) . " 2>&1", $output, $returnVar);
echo "Syntax check result:\n";
echo implode("\n", $output) . "\n\n";

// Count braces
$content = file_get_contents($file);
$openBraces = substr_count($content, '{');
$closeBraces = substr_count($content, '}');
echo "Open braces '{': $openBraces\n";
echo "Close braces '}': $closeBraces\n";
echo "Balance: " . ($openBraces - $closeBraces) . "\n\n";

// Check for BOM
$firstBytes = bin2hex(substr($content, 0, 3));
echo "First 3 bytes (hex): $firstBytes\n";
if ($firstBytes === 'efbbbf') {
    echo "WARNING: File has UTF-8 BOM!\n";
}

echo "</pre>";
