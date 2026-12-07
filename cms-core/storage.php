<?php
declare(strict_types=1);
require_once __DIR__.'/security.php';

function withStorageLock(callable $callback): mixed {
    $file = fopen(dataDir().'/storage.lock', 'c');
    if (!$file || !flock($file, LOCK_EX)) throw new RuntimeException('Cannot lock storage');
    try { return $callback(); } finally { flock($file, LOCK_UN); fclose($file); }
}
function readArticles(): array {
    $path = dataDir().'/articles.json';
    if (!file_exists($path)) return [];
    $data = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data) || !array_is_list($data)) throw new RuntimeException('Invalid article store');
    return $data;
}
function atomicWrite(string $path, string $content): void {
    $tmp = tempnam(dirname($path), '.write-');
    if ($tmp === false) throw new RuntimeException('Cannot create temporary file');
    try {
        if (!chmod($tmp, 0600) || file_put_contents($tmp, $content, LOCK_EX) !== strlen($content) || !rename($tmp, $path)) throw new RuntimeException('Cannot write file');
    } finally { if (file_exists($tmp)) unlink($tmp); }
}
function saveArticles(array $articles): void {
    atomicWrite(dataDir().'/articles.json', json_encode($articles, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
}
/** Accept only verified, decoded raster images; re-encode to discard active content and metadata. */
function storeImage(array $file): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !isset($file['tmp_name'], $file['size']) || !is_uploaded_file($file['tmp_name']) || $file['size'] < 1 || $file['size'] > 5*1024*1024) throw new InvalidArgumentException('画像は5MB以下のJPEG、PNG、WebPを選択してください。');
    if (!extension_loaded('gd')) throw new RuntimeException('PHP GD extension is required');
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] > 6000 || $info[1] > 6000 || $info[0]*$info[1] > 20000000 || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new InvalidArgumentException('画像形式またはサイズが不正です。');
    $image = match($info[2]) { IMAGETYPE_JPEG => @imagecreatefromjpeg($file['tmp_name']), IMAGETYPE_PNG => @imagecreatefrompng($file['tmp_name']), IMAGETYPE_WEBP => @imagecreatefromwebp($file['tmp_name']) };
    if ($image === false) throw new InvalidArgumentException('画像を読み込めませんでした。');
    $dir = dataDir().'/media';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create media directory');
    $name = bin2hex(random_bytes(16)).'.png'; $path = $dir.'/'.$name;
    try { imagesavealpha($image, true); if (!imagepng($image, $path) || !chmod($path, 0600)) throw new RuntimeException('Cannot save image'); } finally { imagedestroy($image); }
    return $name;
}
