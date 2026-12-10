<?php
declare(strict_types=1);
require __DIR__.'/../cms-core/recover.php';
$root = realpath(getenv('TEST_PUBLIC')); $id = str_repeat('b', 32);
$top = '<!-- CMS:NEWS:START --><!-- CMS:NEWS:END --><!-- CMS:BLOG:START --><!-- CMS:BLOG:END -->';
file_put_contents($root.'/index.html', $top);
storeArticle(['id'=>$id,'title'=>'元の記事','category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'本文']]]]]);
publishArticle($id, 'https://example.com', $root);
$oldTop = file_get_contents($root.'/index.html'); $oldSnap = file_get_contents(dataDir().'/published.json');
$oldPage = file_get_contents($root.'/news/'.$id.'.html');
$backup = dataDir().'/.news-backup-'.str_repeat('a',16); $stage = $root.'/.news-stage-'.str_repeat('b',16);
rename($root.'/news', $backup); mkdir($root.'/news'); file_put_contents($root.'/news/.cms-owned','storia'); file_put_contents($root.'/news/index.html','new');
$newTop = 'updated top'; file_put_contents(dataDir().'/top-backup.html', $oldTop); file_put_contents($root.'/index.html', $newTop);
$newSnap = '{"new":true}'; file_put_contents(dataDir().'/published.json', $newSnap);
$j=['version'=>2,'public_root'=>$root,'stage'=>$stage,'backup'=>$backup,'had_old'=>true,'top_enabled'=>true,'top_mode'=>0644,'old_top_hash'=>hash('sha256',$oldTop),'new_top_hash'=>hash('sha256',$newTop),'old_snapshot'=>base64_encode($oldSnap),'new_snapshot_hash'=>hash('sha256',$newSnap)];
file_put_contents(dataDir().'/publication-pending.json', json_encode($j));
// Never overwrite a top page edited outside the CMS after the interruption.
file_put_contents($root.'/index.html','external edit');
try { recoverPublication($root); throw new RuntimeException('Unexpected edit accepted'); } catch (RuntimeException $e) { if ($e->getMessage()==='Unexpected edit accepted') throw $e; }
if (file_get_contents($root.'/index.html') !== 'external edit' || !is_dir($backup)) throw new RuntimeException('Refusal modified files');
file_put_contents($root.'/index.html',$newTop); recoverPublication($root);
if (file_get_contents($root.'/index.html') !== $oldTop || file_get_contents($root.'/news/'.$id.'.html') !== $oldPage || file_get_contents(dataDir().'/published.json') !== $oldSnap || file_exists(dataDir().'/publication-pending.json')) throw new RuntimeException('Rollback failed');
echo "recovery tests passed\n";
