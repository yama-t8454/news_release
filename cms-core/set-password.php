<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__.'/security.php';
try {
    $dir = dataDir();
    fwrite(STDERR, "Enter a password (at least 14 characters); input will be visible: ");
    $password = rtrim((string) fgets(STDIN), "\r\n");
    if (strlen($password) < 14 || strlen($password) > 1024) throw new RuntimeException('Password must contain 14–1024 bytes');
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $tmp = tempnam($dir, '.password-');
    if ($tmp === false || !chmod($tmp, 0600) || file_put_contents($tmp, $hash . "\n", LOCK_EX) === false || !rename($tmp, $dir . '/password.hash')) throw new RuntimeException('Cannot save password');
    echo "Password updated.\n";
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
