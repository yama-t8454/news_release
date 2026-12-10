<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/publish.php';
/** Restore the state from before an interrupted publication; refuse ambiguous changes. */
function recoverPublication(string $publicRoot): void {
    $root = realpath($publicRoot);
    if ($root === false || !is_dir($root)) throw new RuntimeException('公開ディレクトリが不正です。');
    withStorageLock(function () use ($root): void {
        $journal = dataDir().'/publication-pending.json';
        if (!is_file($journal) || is_link($journal)) throw new RuntimeException('復旧記録がありません。');
        $j = json_decode((string)file_get_contents($journal), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($j) || ($j['version'] ?? null) !== 2 || ($j['public_root'] ?? null) !== $root || !is_bool($j['had_old'] ?? null) || !is_bool($j['top_enabled'] ?? null)) throw new RuntimeException('復旧記録を確認できません。手動で確認してください。');
        $stage = $j['stage'] ?? ''; $backup = $j['backup'] ?? ''; $target = $root.'/news';
        if (!is_string($stage) || !is_string($backup) || !preg_match('/\A'.preg_quote($root, '/').'\/\.news-stage-[a-f0-9]{16}\z/', $stage) || !preg_match('/\A'.preg_quote(dataDir(), '/').'\/\.news-backup-[a-f0-9]{16}\z/', $backup)) throw new RuntimeException('復旧先が不正です。');
        foreach ([$stage, $backup, $target] as $path) if (is_link($path) || (file_exists($path) && !is_dir($path))) throw new RuntimeException('復旧対象が不正です。');
        foreach ([$stage, $backup, $target] as $path) if (is_dir($path) && !is_file($path.'/.cms-owned')) throw new RuntimeException('CMSの公開ディレクトリを確認できません。');
        $oldSnapshot = $j['old_snapshot'] ?? null;
        if ($oldSnapshot !== null && (!is_string($oldSnapshot) || ($oldSnapshot = base64_decode($oldSnapshot, true)) === false)) throw new RuntimeException('公開記録を復元できません。');
        $snapPath = dataDir().'/published.json';
        $current = file_exists($snapPath) ? file_get_contents($snapPath) : null;
        if ($current === false || is_link($snapPath) || ($current !== $oldSnapshot && ($current === null || !hash_equals((string)($j['new_snapshot_hash'] ?? ''), hash('sha256', $current))))) throw new RuntimeException('公開記録が予期せず変更されています。');
        $topPath = $root.'/index.html'; $oldTop = null;
        if ($j['top_enabled']) {
            if (is_link($topPath) || !is_file($topPath) || !is_int($j['top_mode'] ?? null)) throw new RuntimeException('トップページを確認できません。');
            $oldTop = file_get_contents(dataDir().'/top-backup.html'); $currentTop = file_get_contents($topPath);
            if ($oldTop === false || $currentTop === false || !hash_equals((string)($j['old_top_hash'] ?? ''), hash('sha256', $oldTop)) || (!hash_equals((string)$j['old_top_hash'], hash('sha256', $currentTop)) && !hash_equals((string)($j['new_top_hash'] ?? ''), hash('sha256', $currentTop)))) throw new RuntimeException('トップページが予期せず変更されています。');
        }
        if ($j['had_old'] && !is_dir($backup) && (!is_dir($stage) || !is_dir($target))) throw new RuntimeException('以前の公開ページの場所を特定できません。手動で確認してください。');
        if (is_dir($backup) && is_dir($target) && is_dir($stage)) throw new RuntimeException('公開ページの状態が不明です。');
        // Keep the journal until all rollback steps complete; repeating is safe after partial recovery.
        if ($oldTop !== null) replaceTopFile($topPath, $oldTop, $j['top_mode']);
        if ($oldSnapshot === null) { if (file_exists($snapPath) && !unlink($snapPath)) throw new RuntimeException('公開記録を復旧できません。'); }
        else atomicWrite($snapPath, $oldSnapshot);
        if (is_dir($backup)) {
            if (is_dir($target) && !rename($target, $stage)) throw new RuntimeException('新しい公開ページを退避できません。');
            if (!rename($backup, $target)) throw new RuntimeException('以前の公開ページを復旧できません。');
        } elseif (!$j['had_old'] && is_dir($target)) {
            if (is_dir($stage) || !rename($target, $stage)) throw new RuntimeException('新しい公開ページを退避できません。');
        }
        if (!unlink($journal)) throw new RuntimeException('復旧記録を消去できません。');
        if (is_dir($stage)) removePublishTree($stage);
    });
}
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try { if ($argc !== 2) throw new RuntimeException('使い方: php cms-core/recover.php /公開ディレクトリ'); recoverPublication($argv[1]); echo "公開前の状態に戻しました。\n"; }
    catch (Throwable $e) { fwrite(STDERR, $e->getMessage()."\n"); exit(1); }
}
