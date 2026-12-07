<?php
declare(strict_types=1);
require __DIR__.'/../cms-core/publish.php';
$root = getenv('TEST_PUBLIC'); $id = str_repeat('f', 32);
storeArticle(['id'=>$id,'title'=>'確認','category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'本文']]]]]);
publishArticle($id, 'https://example.com', $root);
$journal = dataDir().'/publication-pending.json';
if (file_exists($journal)) throw new RuntimeException('Completed publication left journal');
$original = file_get_contents($root.'/news/index.html');
file_put_contents($journal, '{"version":1}');
try { publishArticle($id, 'https://example.com', $root); throw new RuntimeException('Pending publication accepted'); }
catch (RuntimeException $e) { if ($e->getMessage() === 'Pending publication accepted') throw $e; }
if (file_get_contents($root.'/news/index.html') !== $original || !file_exists($journal)) throw new RuntimeException('Pending operation modified files');
echo "publication journal tests passed\n";
