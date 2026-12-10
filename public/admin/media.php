<?php
declare(strict_types=1);
require __DIR__.'/../../cms-core/security.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try { dataDir(); startSecureSession(); } catch (Throwable $e) { http_response_code(503); exit; }
if (!isset($_SESSION['authenticated_at']) || time() - (int)$_SESSION['authenticated_at'] > 3600) { http_response_code(401); exit; }
$name = $_GET['name'] ?? '';
if (!is_string($name) || !preg_match('/\A[a-f0-9]{32}\.png\z/', $name)) { http_response_code(404); exit; }
$path = dataDir().'/media/'.$name;
if (is_link($path) || !is_file($path)) { http_response_code(404); exit; }
header('Content-Type: image/png'); readfile($path);
