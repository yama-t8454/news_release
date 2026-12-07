<?php
declare(strict_types=1);
require __DIR__.'/../cms-core/publish.php';
$root = getenv('TEST_PUBLIC');
$id = str_repeat('a', 32);
storeArticle(['id'=>$id,'title'=>'公開テスト','category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'<script>']]]]]);
publishArticle($id, 'https://example.com', $root);
$html = file_get_contents($root.'/news/'.$id.'.html');
if (!str_contains($html, '&lt;script&gt;') || str_contains($html, '<script>')) throw new RuntimeException('Escaping failed');
if (!str_contains(file_get_contents($root.'/news/index.html'), '公開テスト')) throw new RuntimeException('Listing failed');
file_put_contents($root.'/news/custom.txt', 'test');
try { publishArticle($id, 'javascript:bad', $root); throw new RuntimeException('Invalid URL accepted'); } catch (RuntimeException $e) { if ($e->getMessage() === 'Invalid URL accepted') throw $e; }
if (!file_exists($root.'/news/custom.txt')) throw new RuntimeException('Existing site lost');
echo "publish tests passed\n";
