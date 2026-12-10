<?php
declare(strict_types=1);
require __DIR__.'/../../cms-core/publish.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try { dataDir(); startSecureSession(); } catch (Throwable $e) { http_response_code(503); echo '{"error":"設定が完了していません。"}'; exit; }
if (!isset($_SESSION['authenticated_at']) || time() - (int)$_SESSION['authenticated_at'] > 3600) { http_response_code(401); echo '{"error":"再度ログインしてください。"}'; exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"error":"許可されていない操作です。"}'; exit; }
verifyCsrf();
try {
    $action = $_POST['action'] ?? '';
    if ($action === 'list') $result = withStorageLock(fn() => readArticles());
    elseif ($action === 'tags') $result = withStorageLock(fn() => readKnownTags(readArticles()));
    elseif ($action === 'save') {
        if (!isset($_POST['article']) || !is_string($_POST['article']) || strlen($_POST['article']) > 1000000) throw new InvalidArgumentException('記事データが不正です。');
        $article = json_decode($_POST['article'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($article)) throw new InvalidArgumentException('記事データが不正です。');
        $result = storeArticle($article);
    } elseif ($action === 'delete') {
        if (!isset($_POST['id']) || !is_string($_POST['id'])) throw new InvalidArgumentException('記事IDが不正です。');
        deleteArticle($_POST['id']);
        $result = ['deleted'=>true];
    } elseif ($action === 'publish' || $action === 'unpublish') {
        $siteUrl = getenv('CMS_SITE_URL');
        if (!$siteUrl || !isset($_POST['id']) || !is_string($_POST['id'])) throw new InvalidArgumentException('公開設定が不正です。');
        publishArticle($_POST['id'], $siteUrl, __DIR__.'/..', $action === 'unpublish');
        $result = ['published'=>true];
    } elseif ($action === 'upload') {
        $result = ['name'=>storeImage($_FILES['image'] ?? [])];
    } else { http_response_code(400); throw new InvalidArgumentException('操作が不正です。'); }
    echo json_encode(['data'=>$result], JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException|JsonException $e) { http_response_code(400); echo json_encode(['error'=>'入力内容を確認してください。'], JSON_UNESCAPED_UNICODE); }
catch (Throwable $e) { error_log($e->getMessage()); http_response_code(500); $message = file_exists(dataDir().'/publication-pending.json') ? '前回の公開が完了していない可能性があります。管理担当者にご連絡ください。' : '処理に失敗しました。管理担当者にご連絡ください。'; echo json_encode(['error'=>$message], JSON_UNESCAPED_UNICODE); }
