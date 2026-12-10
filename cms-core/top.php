<?php
declare(strict_types=1);
/** Prepare both marker replacements without touching the original document. */
function prepareTopHtml(string $html, array $fragments): string {
    $ranges = [];
    foreach (['news', 'blog'] as $name) {
        $start = '<!-- CMS:'.strtoupper($name).':START -->';
        $end = '<!-- CMS:'.strtoupper($name).':END -->';
        if (substr_count($html, $start) !== 1 || substr_count($html, $end) !== 1 || !isset($fragments[$name])) throw new RuntimeException('トップページのCMS目印が見つからないか重複しています。');
        $from = strpos($html, $start) + strlen($start); $to = strpos($html, $end);
        if ($to < $from) throw new RuntimeException('トップページのCMS目印の順序が不正です。');
        $ranges[] = ['markerStart'=>$from-strlen($start), 'markerEnd'=>$to+strlen($end), 'from'=>$from, 'to'=>$to, 'html'=>"\n".$fragments[$name]."\n"];
    }
    if ($ranges[0]['markerStart'] < $ranges[1]['markerEnd'] && $ranges[1]['markerStart'] < $ranges[0]['markerEnd']) throw new RuntimeException('トップページのCMS目印が重なっています。');
    usort($ranges, fn($a,$b) => $b['from'] <=> $a['from']);
    foreach ($ranges as $range) $html = substr_replace($html, $range['html'], $range['from'], $range['to']-$range['from']);
    return $html;
}
/** Replace atomically in the same directory, retaining the original file mode. */
function replaceTopFile(string $path, string $content, int $mode): void {
    $tmp = tempnam(dirname($path), '.cms-top-');
    if ($tmp === false) throw new RuntimeException('トップページの一時ファイルを作成できません。');
    try {
        if (file_put_contents($tmp, $content, LOCK_EX) !== strlen($content) || !chmod($tmp, $mode & 0777) || !rename($tmp, $path)) throw new RuntimeException('トップページを更新できません。');
    } finally { if (is_file($tmp)) unlink($tmp); }
}
