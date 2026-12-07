<?php
declare(strict_types=1);

// ビルド処理をWeb経由で実行させない。
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/core/content.php';
// PHP 8.3+: JSONから公開用の静的HTMLを生成する。
$config = require __DIR__ . '/config.php';
$siteUrl = rtrim((string) $config['site_url'], '/');
if (!filter_var($siteUrl, FILTER_VALIDATE_URL) || !in_array(parse_url($siteUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
    throw new RuntimeException('config.php の site_url に公開先の http(s) URL を設定してください。');
}
$data = json_decode(file_get_contents(__DIR__ . '/content/articles.json'), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($data) || !array_is_list($data)) throw new RuntimeException('記事データは配列で指定してください。');
$published = []; $ids = [];
foreach ($data as $item) {
    if (!is_array($item) || !isset($item['id'], $item['title'], $item['body'], $item['category'], $item['status'], $item['updated']) || !is_string($item['id']) || !preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_-]{0,99}\z/', $item['id'])) throw new RuntimeException('記事に必要な項目、またはIDが不正です。');
    if (strtolower($item['id']) === 'index') throw new RuntimeException('記事ID index は一覧ページ用に予約されています。');
    if (isset($ids[strtolower($item['id'])])) throw new RuntimeException('記事IDが重複しています: ' . $item['id']);
    $ids[strtolower($item['id'])] = true;
    if (!is_string($item['title']) || trim($item['title']) === '' || !is_string($item['body']) || trim($item['body']) === '' || !in_array($item['category'], ['news','blog'], true) || !in_array($item['status'], ['published','draft'], true) || !is_string($item['updated']) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $item['updated'])) throw new RuntimeException('記事の内容が不正です: ' . $item['id']);
    if ($item['status'] === 'published') $published[] = $item;
}
usort($published, fn($a,$b) => strcmp($b['updated'], $a['updated']) ?: strcmp($a['id'], $b['id']));
function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function description(string $value): string { $value = trim(preg_replace('/\s+/u', ' ', $value) ?? ''); return function_exists('mb_substr') ? mb_substr($value, 0, 120) : (preg_match('/\A.{0,120}/us', $value, $m) ? $m[0] : ''); }
function page(string $title, string $desc, string $url, string $content, array $config, string $extra = ''): string {
    $site = h((string)$config['site_name']);
    return '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.h($title).' | '.$site.'</title><meta name="description" content="'.h($desc).'"><link rel="canonical" href="'.h($url).'"><meta property="og:title" content="'.h($title).' | '.$site.'"><meta property="og:description" content="'.h($desc).'"><meta property="og:url" content="'.h($url).'"><meta property="og:type" content="'.($extra !== '' ? 'article' : 'website').'"><link rel="stylesheet" href="'.h(rtrim((string)$config['site_url'], '/').'/news/style.css').'">'.$extra.'</head><body><header class="site-header"><a href="'.h(rtrim((string)$config['site_url'], '/')).'/">✳ '.$site.'</a><span>NEWS & STORIES</span></header><main>'.$content.'</main><footer>© '.date('Y').' '.$site.'. Made for your stories.</footer></body></html>';
}
function row(array $a, string $base): string { $label = $a['category'] === 'news' ? '新着情報' : 'ブログ'; return '<li><a href="'.h($base.'/news/'.$a['id'].'.html').'"><time datetime="'.h($a['updated']).'">'.h(str_replace('-', '.', $a['updated'])).'</time><span class="category">'.h($label).'</span><strong>'.h($a['title']).'</strong><span class="arrow">↗</span></a></li>'; }
$dir = __DIR__ . '/dist'; $newsDir = $dir . '/news';
if (!is_dir($newsDir) && !mkdir($newsDir, 0775, true) && !is_dir($newsDir)) throw new RuntimeException('出力先を作成できません。');
// 以前生成した詳細ページを消し、非公開・削除済みの記事を残さない。
foreach (glob($newsDir . '/*.html') ?: [] as $file) { if (!unlink($file)) throw new RuntimeException('古いページを削除できません: '.$file); }
copy(__DIR__.'/templates/news.css', $newsDir.'/style.css');
$rows = implode('', array_map(fn($a) => row($a, $siteUrl), $published));
$list = '<div class="eyebrow">NEWS & STORIES</div><h1>新着情報・ブログ</h1><p class="lead">最新のお知らせや、日々のストーリーをお届けします。</p><ul class="news-list">'.($rows ?: '<li class="empty">現在、公開中の記事はありません。</li>').'</ul>';
file_put_contents($newsDir.'/index.html', page('新着情報・ブログ', (string)$config['description'], $siteUrl.'/news/', $list, $config));
$urls = [[$siteUrl.'/news/', null]];
foreach ($published as $a) {
    $url = $siteUrl.'/news/'.$a['id'].'.html';
    $schema = json_encode(['@context'=>'https://schema.org','@type'=>'Article','headline'=>$a['title'],'dateModified'=>$a['updated'],'mainEntityOfPage'=>$url], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    $renderedBody = isset($a['blocks']) ? renderContent($a['blocks']) : nl2br(h($a['body']), false);
    $body = '<a class="back" href="'.h($siteUrl.'/news/').'">← 一覧に戻る</a><article><div class="eyebrow">'.($a['category']==='news'?'NEWS':'BLOG').'</div><h1>'.h($a['title']).'</h1><div class="article-meta"><time datetime="'.h($a['updated']).'">'.h(str_replace('-', '.', $a['updated'])).'</time><span class="category">'.($a['category']==='news'?'新着情報':'ブログ').'</span></div><div class="article-body">'.$renderedBody.'</div></article>';
    file_put_contents($newsDir.'/'.$a['id'].'.html', page($a['title'], description($a['body']), $url, $body, $config, '<script type="application/ld+json">'.$schema.'</script>'));
    $urls[] = [$url, $a['updated']];
}
$snippet = '<!-- このHTMLを既存ページの表示したい場所に貼り付けてください。 -->' . "\n" . '<section class="storia-news"><h2>新着情報</h2><ul>'.implode('', array_map(fn($a) => row($a, $siteUrl), array_slice(array_values(array_filter($published, fn($a) => $a['category']==='news')), 0, 5))).'</ul><a href="'.h($siteUrl.'/news/').'">一覧を見る →</a></section>' . "\n";
file_put_contents($dir.'/embed.html', $snippet);
foreach (['news'=>'新着情報', 'blog'=>'ブログ'] as $category => $label) {
    $items = array_slice(array_values(array_filter($published, fn($a) => $a['category'] === $category)), 0, 5);
    $fragment = '<section class="storia-'.h($category).'"><h2>'.h($label).'</h2><ul>'.implode('', array_map(fn($a) => row($a, $siteUrl), $items)).'</ul><a href="'.h($siteUrl.'/news/').'">一覧を見る →</a></section>';
    file_put_contents($dir.'/embed-'.$category.'.html', $fragment."\n");
}
$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach ($urls as [$url,$date]) $xml .= '<url><loc>'.h($url).'</loc>'.($date ? '<lastmod>'.h($date).'</lastmod>' : '').'</url>';
file_put_contents($dir.'/sitemap.xml', $xml.'</urlset>' . "\n");
echo count($published)."件の記事を dist/ に生成しました。\n";
