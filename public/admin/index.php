<?php
declare(strict_types=1);
require __DIR__ . '/../../cms-core/security.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; connect-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
try { dataDir(); startSecureSession(); } catch (Throwable $e) { http_response_code(503); exit('CMS setup is incomplete.'); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (isset($_POST['logout'])) { $_SESSION = []; session_destroy(); header('Location: ./', true, 303); exit; }
    if (isset($_POST['password']) && is_string($_POST['password']) && strlen($_POST['password']) <= 1024) {
        try { if (attemptLogin($_POST['password'])) { header('Location: ./', true, 303); exit; } } catch (Throwable $e) { error_log($e->getMessage()); }
        $error = 'ログインできませんでした。時間をおいて再度お試しください。';
    }
}
if (isset($_SESSION['authenticated_at']) && time() - (int)$_SESSION['authenticated_at'] > 3600) unset($_SESSION['authenticated_at']);
?><!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CMS 管理画面</title><link rel="stylesheet" href="editor.css"></head><body><main><h1>CMS 管理画面</h1><?php if (!isset($_SESSION['authenticated_at'])): ?><p>管理パスワードを入力してください。</p><?php if ($error): ?><p role="alert"><?=e($error)?></p><?php endif ?><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><label>パスワード <input type="password" name="password" required autocomplete="current-password"></label><button>ログイン</button></form><?php else: ?><section id="cms" data-csrf="<?=e($_SESSION['csrf'])?>"><h2>記事管理（試作）</h2><p id="message" role="status"></p><div id="list-view"><div class="list-heading"><h3>記事一覧</h3><button type="button" id="new">＋ 新規作成</button></div><p id="list-empty" hidden>記事はまだありません。</p><ul id="article-list" class="article-list"></ul></div><div id="editor-view" hidden><button type="button" id="back">← 記事一覧に戻る</button><h3 id="form-heading">新しい記事</h3><div class="article-fields"><label>タイトル <input id="title" maxlength="200"></label><label>カテゴリー <select id="category"><option value="news">新着情報</option><option value="blog">ブログ</option></select></label></div><div class="tag-field"><label for="tags">ハッシュタグ（カンマ区切りで新規入力もできます）</label><input id="tags" placeholder="お知らせ, イベント"><p class="tag-caption">これまでに使ったタグをタップして選択</p><div id="tag-suggestions" class="tag-suggestions" aria-label="これまでに使ったハッシュタグ"></div><p id="tag-empty" class="tag-caption" hidden>まだタグはありません。</p></div><p>本文は改行して続けて入力できます。文字を選択すると太字・リンク・文字色を設定できます。画像は本文の挿入したい位置をタップしてから追加してください。</p><div id="blocks"></div><button type="button" id="add-paragraph">文章を追加</button><button type="button" id="add-heading">見出しを追加</button><button type="button" id="add-list">箇条書きを追加</button><p><label>画像 <input type="file" id="image" accept="image/jpeg,image/png,image/webp"></label> <label>画像の説明 <input id="alt"></label> <button type="button" id="upload">画像を追加</button></p><button type="button" id="preview">プレビュー</button><button type="button" id="save">下書きを保存</button><button type="button" id="publish">保存済みの記事を公開</button><button type="button" id="unpublish">非公開にする</button><button type="button" id="delete">下書きを削除</button></div></section><script src="editor.js" defer></script><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><button name="logout" value="1">ログアウト</button></form><?php endif ?></main></body></html>
