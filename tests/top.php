<?php
declare(strict_types=1);
require __DIR__.'/../cms-core/publish.php';
$root = getenv('TEST_PUBLIC'); $id = str_repeat('a',32);
$original = '<html><h1>変更しない</h1><!-- CMS:NEWS:START -->old<!-- CMS:NEWS:END --><footer>保持</footer><!-- CMS:BLOG:START -->old<!-- CMS:BLOG:END --></html>';
file_put_contents($root.'/index.html', $original); chmod($root.'/index.html', 0644);
storeArticle(['id'=>$id,'title'=>'お知らせ','category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'本文']]]]]);
publishArticle($id, 'https://example.com', $root);
$updated = file_get_contents($root.'/index.html');
if (!str_contains($updated, 'お知らせ') || !str_contains($updated, '<footer>保持</footer>') || (fileperms($root.'/index.html') & 0777) !== 0644) throw new RuntimeException('Top update failed');
if (file_get_contents(dataDir().'/top-backup.html') !== $original) throw new RuntimeException('Backup failed');
publishArticle($id, 'https://example.com', $root, true);
if (str_contains(file_get_contents($root.'/index.html'), 'お知らせ')) throw new RuntimeException('Unpublish did not update top');
$bad = '<html>目印なし</html>'; file_put_contents($root.'/index.html', $bad);
try { publishArticle($id, 'https://example.com', $root); throw new RuntimeException('Bad markers accepted'); } catch (RuntimeException $e) { if ($e->getMessage() === 'Bad markers accepted') throw $e; }
if (file_get_contents($root.'/index.html') !== $bad || file_exists($root.'/news/'.$id.'.html')) throw new RuntimeException('Failed publication changed files');
try { prepareTopHtml('<!-- CMS:NEWS:START --><!-- CMS:BLOG:START --><!-- CMS:NEWS:END --><!-- CMS:BLOG:END -->',['news'=>'x','blog'=>'y']); throw new RuntimeException('Overlapping markers accepted'); } catch (RuntimeException $e) { if ($e->getMessage() === 'Overlapping markers accepted') throw $e; }
echo "top update tests passed\n";
