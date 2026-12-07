<?php
declare(strict_types=1);
require getenv('TEST_ROOT').'/cms-core/publish.php';
$id = str_repeat('a',32); $root = getenv('TEST_PUBLIC');
if ($argv[1] === 'init' || $argv[1] === 'init-first') {
    file_put_contents($root.'/index.html','<h1>固定</h1><!-- CMS:NEWS:START --><!-- CMS:NEWS:END --><!-- CMS:BLOG:START --><!-- CMS:BLOG:END -->');
    storeArticle(['id'=>$id,'title'=>'以前の記事','category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'old']]]]]);
    if ($argv[1] === 'init') publishArticle($id,'https://example.com',$root);
    storeArticle(['id'=>$id,'title'=>'新しい記事','category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'new']]]]]);
} else publishArticle($id,'https://example.com',$root);
