<?php
declare(strict_types=1);
require __DIR__.'/../cms-core/publish.php';
$root = getenv('TEST_PUBLIC');
$id = str_repeat('a', 32);
storeArticle(['id'=>$id,'title'=>'公開テスト','tags'=>['イベント'],'category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'<script>']]]]]);
publishArticle($id, 'https://example.com', $root);
$html = file_get_contents($root.'/news/'.$id.'.html');
if (!str_contains($html, '&lt;script&gt;') || str_contains($html, '<script>')) throw new RuntimeException('Escaping failed');
if (!str_contains(file_get_contents($root.'/news/index.html'), '公開テスト')) throw new RuntimeException('Listing failed');
file_put_contents($root.'/news/custom.txt', 'test');
try { publishArticle($id, 'javascript:bad', $root); throw new RuntimeException('Invalid URL accepted'); } catch (RuntimeException $e) { if ($e->getMessage() === 'Invalid URL accepted') throw $e; }
if (!file_exists($root.'/news/custom.txt')) throw new RuntimeException('Existing site lost');
if (!str_contains(file_get_contents($root.'/news/embed-news.html'), '公開テスト') || str_contains(file_get_contents($root.'/news/embed-blog.html'), '公開テスト')) throw new RuntimeException('Category fragments failed');
$tagFile = $root.'/news/tag-'.substr(hash('sha256', 'イベント'), 0, 32).'.html';
if (!file_exists($tagFile) || !str_contains(file_get_contents($tagFile), '公開テスト')) throw new RuntimeException('Tag page missing');
if (!str_contains(file_get_contents($root.'/news/'.$id.'.html'), basename($tagFile))) throw new RuntimeException('Tag link missing');
$old = file_get_contents($root.'/news/'.$id.'.html');
storeArticle(['id'=>$id,'title'=>'下書き変更','category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'編集後']]]]]);
if (file_get_contents($root.'/news/'.$id.'.html') !== $old) throw new RuntimeException('Draft changed published page');
try { deleteArticle($id); throw new RuntimeException('Published article deleted'); } catch (InvalidArgumentException $e) {}
publishArticle($id, 'https://example.com', $root, true);
if (file_exists($tagFile)) throw new RuntimeException('Stale tag page remains');
if (file_exists($root.'/news/'.$id.'.html') || str_contains(file_get_contents($root.'/news/index.html'), '公開テスト')) throw new RuntimeException('Unpublish failed');
if (count(readArticles()) !== 1) throw new RuntimeException('Unpublish removed draft');
deleteArticle($id);
if (count(readArticles()) !== 0) throw new RuntimeException('Delete failed');
echo "publish tests passed\n";
