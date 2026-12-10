<?php
declare(strict_types=1);
require __DIR__.'/../../cms-core/articles.php';
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
try { dataDir(); startSecureSession(); } catch (Throwable $e) { http_response_code(503); exit('設定が完了していません。'); }
if (!isset($_SESSION['authenticated_at']) || time()-(int)$_SESSION['authenticated_at'] > 3600) { http_response_code(401); exit('再度ログインしてください。'); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
verifyCsrf();
try {
    if (!isset($_POST['article']) || !is_string($_POST['article']) || strlen($_POST['article']) > 1000000) throw new InvalidArgumentException('Invalid article');
    $data = json_decode($_POST['article'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new InvalidArgumentException('Invalid article');
    $article = validateArticle($data);
    $body = str_replace('src="../media/', 'src="media.php?name=', renderContent($article['blocks']));
} catch (InvalidArgumentException|JsonException $e) { http_response_code(400); exit('入力内容を確認してください。'); }
catch (Throwable $e) { error_log($e->getMessage()); http_response_code(500); exit('プレビューできませんでした。'); }
?><!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=h($article['title'])?> | プレビュー</title><link rel="stylesheet" href="preview.css"></head><body><div class="notice">プレビュー：この記事はここからは公開されません</div><main><article><h1><?=h($article['title'])?></h1><p><?=h($article['updated'])?></p><?=$body?></article></main></body></html>
