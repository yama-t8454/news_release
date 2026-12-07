<?php
declare(strict_types=1);
require __DIR__.'/../cms-core/articles.php';
$id = str_repeat('a', 32);
$article = storeArticle(['id'=>$id, 'title'=>'記事', 'tags'=>['お知らせ'], 'category'=>'news', 'blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'本文']]]]]);
if ($article['id'] !== $id || count(readArticles()) !== 1) throw new RuntimeException('Save failed');
$article['title'] = '更新'; storeArticle($article);
if (count(readArticles()) !== 1 || readArticles()[0]['title'] !== '更新') throw new RuntimeException('Update failed');
try { storeArticle(['id'=>'../bad']); throw new RuntimeException('Invalid ID accepted'); } catch (InvalidArgumentException $e) {}
deleteArticle($id);
if (!in_array('お知らせ', readKnownTags(readArticles()), true)) throw new RuntimeException('Tag history lost on deletion');
echo "article tests passed\n";
