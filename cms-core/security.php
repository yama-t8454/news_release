<?php
declare(strict_types=1);

/** CMS_DATA_DIR must point outside the web server's document root. */
function dataDir(): string {
    $dir = getenv('CMS_DATA_DIR');
    if (!$dir || !str_starts_with($dir, '/') || !is_dir($dir) || !is_writable($dir)) throw new RuntimeException('CMS_DATA_DIR is not configured');
    $real = realpath($dir);
    $root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($real === false || ($root !== false && ($real === $root || $root === DIRECTORY_SEPARATOR || str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)))) throw new RuntimeException('CMS_DATA_DIR must be outside the document root');
    return $real;
}
function startSecureSession(): void {
    if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') { http_response_code(403); exit('HTTPS is required'); }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(['secure'=>true,'httponly'=>true,'samesite'=>'Strict','path'=>'/']);
    session_start();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function verifyCsrf(): void {
    if (!isset($_POST['csrf'], $_SESSION['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) { http_response_code(403); exit('Invalid request'); }
}
function e(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
/** Global lockout prevents distributed guessing and does not trust proxy headers. */
function attemptLogin(string $password): bool {
    $dir = dataDir();
    $file = fopen($dir . '/login-attempts.json', 'c+');
    if (!$file || !flock($file, LOCK_EX)) throw new RuntimeException('Cannot lock login state');
    try {
        rewind($file); $state = json_decode(stream_get_contents($file), true) ?: ['failures'=>0, 'until'=>0];
        if (($state['until'] ?? 0) > time()) return false;
        $hash = @file_get_contents($dir . '/password.hash');
        if ($hash === false || !password_verify($password, trim($hash))) {
            $failures = (int)($state['failures'] ?? 0) + 1;
            $state = ['failures'=>$failures >= 5 ? 0 : $failures, 'until'=>$failures >= 5 ? time()+900 : 0];
            rewind($file); ftruncate($file, 0); fwrite($file, json_encode($state, JSON_THROW_ON_ERROR)); fflush($file);
            return false;
        }
        rewind($file); ftruncate($file, 0); fwrite($file, '{"failures":0,"until":0}'); fflush($file);
        session_regenerate_id(true); $_SESSION['authenticated_at'] = time(); $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return true;
    } finally { flock($file, LOCK_UN); fclose($file); }
}
