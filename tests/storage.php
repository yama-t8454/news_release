<?php
declare(strict_types=1);
require __DIR__.'/../cms-core/storage.php';
withStorageLock(function (): void {
    saveArticles([['id'=>'123','title'=>'安全な保存']]);
    if (readArticles()[0]['title'] !== '安全な保存') throw new RuntimeException('Round trip failed');
    try { storeImage(['error'=>UPLOAD_ERR_OK, 'tmp_name'=>'/tmp/fake', 'size'=>1]); throw new RuntimeException('Accepted untrusted upload'); } catch (InvalidArgumentException $e) {}
});
echo "storage tests passed\n";
