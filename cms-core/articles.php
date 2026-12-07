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
    return ['id'=>$id, 'title'=>trim($title), 'category'=>$category, 'blocks'=>$blocks, 'updated'=>date('Y-m-d')];
}
function storeArticle(array $article): array {
    return withStorageLock(function () use ($article): array {
        $item = validateArticle($article); $articles = readArticles(); $found = false;
        foreach ($articles as &$existing) if (($existing['id'] ?? null) === $item['id']) { $existing = $item; $found = true; break; }
        unset($existing);
        if (!$found) $articles[] = $item;
        saveArticles($articles);
        return $item;
    });
}
