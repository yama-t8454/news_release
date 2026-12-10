<?php
declare(strict_types=1);
require_once __DIR__.'/storage.php';
require_once __DIR__.'/../core/content.php';
function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function validateArticle(array $article): array {
    $id = $article['id'] ?? '';
    if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/', $id)) throw new InvalidArgumentException('記事IDが不正です。');
    $title = $article['title'] ?? '';
    if (!is_string($title) || trim($title) === '' || strlen($title) > 600) throw new InvalidArgumentException('タイトルを入力してください。');
    $category = $article['category'] ?? '';
    if (!in_array($category, ['news','blog'], true)) throw new InvalidArgumentException('カテゴリーが不正です。');
    $blocks = $article['blocks'] ?? null;
    if (!is_array($blocks) || !array_is_list($blocks) || !$blocks) throw new InvalidArgumentException('本文を入力してください。');
    renderContent($blocks);
    foreach ($blocks as $block) if ($block['type'] === 'image' && !is_file(dataDir().'/media/'.$block['src'])) throw new InvalidArgumentException('画像が見つかりません。');
    $tags = $article['tags'] ?? [];
    if (!is_array($tags) || !array_is_list($tags) || count($tags) > 10) throw new InvalidArgumentException('タグは10個までです。');
    $clean = []; foreach ($tags as $tag) {
        if (!is_string($tag) || !preg_match('/\A[\p{L}\p{N}_-]{1,30}\z/u', $tag)) throw new InvalidArgumentException('タグは文字・数字・ハイフン・アンダースコアで入力してください。');
        if (!in_array($tag, $clean, true)) $clean[] = $tag;
    }
    return ['tags'=>$clean, 'id'=>$id, 'title'=>trim($title), 'category'=>$category, 'blocks'=>$blocks, 'updated'=>date('Y-m-d')];
}
/** Retain a reusable tag catalog even when the last article is deleted. */
function readKnownTags(array $articles): array {
    $path = dataDir().'/tags.json';
    $stored = file_exists($path) ? json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
    if (!is_array($stored) || !array_is_list($stored)) throw new RuntimeException('タグデータが不正です。');
    $all = $stored;
    foreach ($articles as $article) foreach (($article['tags'] ?? []) as $tag) $all[] = $tag;
    $tags = [];
    foreach ($all as $tag) {
        if (!is_string($tag) || !preg_match('/\A[\p{L}\p{N}_-]{1,30}\z/u', $tag)) throw new RuntimeException('タグデータが不正です。');
        if (!in_array($tag, $tags, true)) $tags[] = $tag;
    }
    return $tags;
}
function rememberTags(array $articles, array $additional = []): void {
    $tags = readKnownTags($articles);
    foreach ($additional as $tag) if (!in_array($tag, $tags, true)) $tags[] = $tag;
    atomicWrite(dataDir().'/tags.json', json_encode($tags, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
}
function storeArticle(array $article): array {
    return withStorageLock(function () use ($article): array {
        $item = validateArticle($article); $articles = readArticles(); $found = false;
        rememberTags($articles, $item['tags']);
        foreach ($articles as &$existing) if (($existing['id'] ?? null) === $item['id']) { $existing = $item; $found = true; break; }
        unset($existing);
        if (!$found) $articles[] = $item;
        saveArticles($articles);
        return $item;
    });
}

function deleteArticle(string $id): void {
    if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) throw new InvalidArgumentException('記事IDが不正です。');
    withStorageLock(function () use ($id): void {
        $path = dataDir().'/published.json';
        $published = file_exists($path) ? json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
        if (!is_array($published)) throw new RuntimeException('公開データが不正です。');
        if (isset($published[$id])) throw new InvalidArgumentException('先に記事を非公開にしてください。');
        $articles = readArticles();
        $filtered = array_values(array_filter($articles, fn($item) => ($item['id'] ?? null) !== $id));
        if (count($filtered) === count($articles)) throw new InvalidArgumentException('記事が見つかりません。');
        rememberTags($articles);
        saveArticles($filtered);
    });
}
