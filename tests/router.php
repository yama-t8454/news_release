<?php
// Test-only router simulates a server-provided HTTPS flag behind local transport.
$_SERVER['HTTPS'] = 'on';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = $_SERVER['DOCUMENT_ROOT'].$path;
if (is_file($file) && pathinfo($file, PATHINFO_EXTENSION) === 'php') { require $file; return true; }
return false;
