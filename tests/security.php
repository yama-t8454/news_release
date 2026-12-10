<?php
declare(strict_types=1);
require __DIR__.'/../cms-core/security.php';
$outside = getenv('CMS_DATA_DIR');
$_SERVER['DOCUMENT_ROOT'] = $outside;
try { dataDir(); throw new RuntimeException('Data directory inside document root was accepted'); } catch (RuntimeException $e) { if ($e->getMessage() !== 'CMS_DATA_DIR must be outside the document root') throw $e; }
$_SERVER['DOCUMENT_ROOT'] = '/nonexistent';
if (dataDir() !== realpath($outside)) throw new RuntimeException('Outside data directory rejected');
echo "security tests passed\n";
