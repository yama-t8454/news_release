<?php
declare(strict_types=1);
require_once __DIR__.'/articles.php';
require_once __DIR__.'/top.php';

/** Publish a complete snapshot under public/news, retaining old files if rendering fails. */
function publishArticle(string $id, string $baseUrl, string $publicRoot, bool $unpublish = false): void {
    if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) throw new InvalidArgumentException('Invalid ID');
    if (!filter_var($baseUrl, FILTER_VALIDATE_URL) || parse_url($baseUrl, PHP_URL_SCHEME) !== 'https' || parse_url($baseUrl, PHP_URL_QUERY) !== null || parse_url($baseUrl, PHP_URL_FRAGMENT) !== null) throw new RuntimeException('公開URLの設定を確認してください。');
    $root = realpath($publicRoot);
    if ($root === false || !is_dir($root) || !is_writable($root)) throw new RuntimeException('公開先が書き込みできません。');
    withStorageLock(function () use ($id, $baseUrl, $root, $unpublish): void {
        if (file_exists(dataDir().'/publication-pending.json')) throw new RuntimeException('前回の公開が中断されました。復旧が必要です。');
        $articles = readArticles(); $chosen = null;
        foreach ($articles as $a) if (($a['id'] ?? '') === $id) { $chosen = $a; break; }
        if (!$unpublish && $chosen === null) throw new InvalidArgumentException('記事が見つかりません。');
        $snapshotFile = dataDir().'/published.json';
        $previousSnapshot = file_exists($snapshotFile) ? file_get_contents($snapshotFile) : null;
        if ($previousSnapshot === false) throw new RuntimeException('公開データを読み取れません。');
        $snapshots = $previousSnapshot !== null ? json_decode($previousSnapshot, true, 512, JSON_THROW_ON_ERROR) : [];
        if (!is_array($snapshots)) throw new RuntimeException('公開データが不正です。');
        if ($unpublish) {
            if (!isset($snapshots[$id])) throw new InvalidArgumentException('公開中の記事が見つかりません。');
            unset($snapshots[$id]);
        } else { $snapshots[$id] = $chosen; }
        $stage = $root.'/.news-stage-'.bin2hex(random_bytes(8));
        if (!mkdir($stage, 0755) || !mkdir($stage.'/media', 0755)) throw new RuntimeException('公開準備に失敗しました。');
        $target = $root.'/news'; $backup = dataDir().'/.news-backup-'.bin2hex(random_bytes(8)); $movedOld = false; $committed = false; $topChanged = false; $oldTop = null; $newTop = null; $topPath = $root.'/index.html'; $topMode = 0;
        try {
            $list = ''; $tagRows = []; $categoryRows = ['news'=>[], 'blog'=>[]]; $base = rtrim($baseUrl, '/');
            uasort($snapshots, fn($a, $b) => strcmp($b['updated'] ?? '', $a['updated'] ?? '') ?: strcmp($a['id'] ?? '', $b['id'] ?? ''));
            foreach ($snapshots as $key => $a) {
                if (!is_array($a) || $key !== ($a['id'] ?? null)) throw new RuntimeException('公開データが不正です。');
                $validated = validateArticle($a); $a['tags'] = $validated['tags'];
                $url = $base.'/news/'.$key.'.html';
                $body = str_replace('src="../media/', 'src="media/', renderContent($a['blocks']));
                foreach ($a['blocks'] as $block) if ($block['type'] === 'image') {
                    $dest = $stage.'/media/'.$block['src'];
                    if (!file_exists($dest) && (!copy(dataDir().'/media/'.$block['src'], $dest) || !chmod($dest, 0644))) throw new RuntimeException('画像を公開できません。');
                }
                $desc = ''; foreach ($a['blocks'] as $block) foreach (($block['runs'] ?? []) as $run) $desc .= $run['text'].' ';
                $desc = preg_replace('/\s+/u', ' ', trim($desc));
                preg_match('/\A.{0,120}/us', $desc, $m); $desc = $m[0] ?? '';
                if (!is_file($stage.'/style.css') && !copy(__DIR__.'/article.css', $stage.'/style.css')) throw new RuntimeException('スタイルを作成できません。');
                $head = '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="style.css"><title>'.h($a['title']).'</title><meta name="description" content="'.h($desc).'"><link rel="canonical" href="'.h($url).'"></head><body>';
                $tagLinks = ''; foreach ($a['tags'] as $tag) { $tagId = substr(hash('sha256', $tag), 0, 32); $tagLinks .= '<a href="tag-'.$tagId.'.html">#'.h($tag).'</a> '; $tagRows[$tag][] = '<li><a href="'.h($key).'.html">'.h($a['title']).'</a></li>'; }
                $html = $head.'<main><p><a href="./">一覧へ</a></p><article><h1>'.h($a['title']).'</h1><time datetime="'.h($a['updated']).'">'.h($a['updated']).'</time><p>'.$tagLinks.'</p>'.$body.'</article></main></body></html>';
                if (file_put_contents($stage.'/'.$key.'.html', $html) === false) throw new RuntimeException('ページを作成できません。');
                $categoryRows[$a['category']][] = '<li><time datetime="'.h($a['updated']).'">'.h($a['updated']).'</time> <a href="'.h($url).'">'.h($a['title']).'</a></li>';
                $list .= '<li><time datetime="'.h($a['updated']).'">'.h($a['updated']).'</time> <a href="'.h($key).'.html">'.h($a['title']).'</a></li>';
            }
            foreach ($tagRows as $tag => $rows) {
                $tagId = substr(hash('sha256', (string)$tag), 0, 32);
                $tagUrl = $base.'/news/tag-'.$tagId.'.html';
                $html = '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>#'.h((string)$tag).'</title><link rel="canonical" href="'.h($tagUrl).'"></head><body><main><h1>#'.h((string)$tag).'</h1><ul>'.implode('', $rows).'</ul><a href="./">記事一覧へ</a></main></body></html>';
                if (file_put_contents($stage.'/tag-'.$tagId.'.html', $html) === false) throw new RuntimeException('タグ一覧を作成できません。');
            }
            if (file_put_contents($stage.'/index.html','<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>新着情報・ブログ</title><link rel="canonical" href="'.h($base.'/news/').'"></head><body><main><h1>新着情報・ブログ</h1><ul>'.$list.'</ul></main></body></html>') === false) throw new RuntimeException('一覧を作成できません。');
            foreach (['news'=>'新着情報', 'blog'=>'ブログ'] as $category => $label) {
                $fragment = '<section class="storia-'.h($category).'"><h2>'.h($label).'</h2><ul>'.implode('', array_slice($categoryRows[$category], 0, 5)).'</ul><a href="'.h($base.'/news/').'">一覧を見る →</a></section>';
                if (file_put_contents($stage.'/embed-'.$category.'.html', $fragment."\n") === false) throw new RuntimeException('埋め込み用HTMLを作成できません。');
            }
            if (getenv('CMS_UPDATE_TOP') === '1') {
                if (is_link($topPath) || !is_file($topPath) || !is_writable($topPath)) throw new RuntimeException('トップページを確認できません。');
                $oldTop = file_get_contents($topPath);
                if ($oldTop === false) throw new RuntimeException('トップページを読み取れません。');
                $topMode = fileperms($topPath);
                if ($topMode === false) throw new RuntimeException('トップページの権限を確認できません。');
                $newTop = prepareTopHtml($oldTop, ['news'=>trim((string)file_get_contents($stage.'/embed-news.html')), 'blog'=>trim((string)file_get_contents($stage.'/embed-blog.html'))]);
                atomicWrite(dataDir().'/top-backup.html', $oldTop);
            }
            if (is_dir($target) && !is_file($target.'/.cms-owned')) throw new RuntimeException('既存の公開先はCMSの管理対象ではありません。');
            if (file_put_contents($stage.'/.cms-owned', 'storia') === false) throw new RuntimeException('公開準備に失敗しました。');
            if (is_link($target)) throw new RuntimeException('公開先が不正です。');
            $journal = dataDir().'/publication-pending.json';
            $newSnapshot = json_encode($snapshots, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            $record = ['version'=>2, 'public_root'=>$root, 'stage'=>$stage, 'backup'=>$backup, 'had_old'=>file_exists($target), 'top_enabled'=>$newTop !== null, 'top_mode'=>$topMode, 'old_top_hash'=>$oldTop === null ? null : hash('sha256', $oldTop), 'new_top_hash'=>$newTop === null ? null : hash('sha256', $newTop), 'old_snapshot'=>$previousSnapshot === null ? null : base64_encode($previousSnapshot), 'new_snapshot_hash'=>hash('sha256', $newSnapshot)];
            atomicWrite($journal, json_encode($record, JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            if (file_exists($target)) { if (!rename($target, $backup)) throw new RuntimeException('公開先を更新できません。'); $movedOld = true; }
            if (!rename($stage, $target)) { if ($movedOld && !rename($backup, $target)) throw new RuntimeException('公開先を復旧できません。バックアップ: '.$backup); throw new RuntimeException('公開先を更新できません。'); }
            try {
                if ($newTop !== null) {
                    if (is_link($topPath) || file_get_contents($topPath) !== $oldTop) throw new RuntimeException('トップページが別の操作で変更されました。');
                    replaceTopFile($topPath, $newTop, $topMode); $topChanged = true;
                }
                atomicWrite($snapshotFile, $newSnapshot);
            } catch (Throwable $e) {
                $recovery = [];
                if ($topChanged) { try { replaceTopFile($topPath, $oldTop, $topMode); $topChanged = false; } catch (Throwable $restore) { $recovery[] = 'トップページ: '.dataDir().'/top-backup.html'; } }
                if (!rename($target, $stage)) $recovery[] = '公開ページ: '.$backup;
                elseif ($movedOld && !rename($backup, $target)) $recovery[] = '公開ページ: '.$backup;
                if ($recovery) throw new RuntimeException('復旧が必要です。'.implode(' ', $recovery), 0, $e);
                throw $e;
            }
            $committed = true;
        } finally {
            // Preserve both staging and backup if recovery is still required.
            $safe = !isset($journal) || !is_file($journal) || $committed || (!is_dir($backup) && (!$movedOld || is_dir($target)) && !$topChanged);
            if ($safe && isset($journal) && is_file($journal) && !unlink($journal)) throw new RuntimeException('公開記録を消去できません。');
            if ($safe && is_dir($stage)) removePublishTree($stage);
            if ($committed && is_dir($backup)) removePublishTree($backup);
        }
    });
}
function removePublishTree(string $dir): void {
    foreach (new DirectoryIterator($dir) as $item) { if ($item->isDot()) continue; $p=$item->getPathname(); if ($item->isDir() && !$item->isLink()) removePublishTree($p); else unlink($p); }
    rmdir($dir);
}
