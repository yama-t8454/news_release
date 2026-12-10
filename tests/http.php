<?php
declare(strict_types=1);
$url='http://127.0.0.1:18090/admin/index.php'; $api='http://127.0.0.1:18090/admin/api.php';
function request(string $url, ?array $post = null, string $cookie = ''): array {
    $opts=['ignore_errors'=>true, 'follow_location'=>0, 'header'=>"Cookie: $cookie\r\n"];
    if ($post !== null) { $opts['method']='POST'; $opts['header'].="Content-Type: application/x-www-form-urlencoded\r\n"; $opts['content']=http_build_query($post); }
    $body=@file_get_contents($url,false,stream_context_create(['http'=>$opts]));
    return [$body, $http_response_header ?? []];
}
$html = false;
for ($i=0; $i<50 && $html===false; $i++) { [$html,$headers]=request($url); if ($html===false) usleep(100000); }
if ($html===false || !preg_match('/name="csrf" value="([a-f0-9]+)"/', $html, $matches)) throw new RuntimeException('Login page unavailable');
$cookie=''; foreach ($headers as $line) if (preg_match('/^Set-Cookie:\s*([^;]+)/i', $line, $m)) $cookie=$m[1];
[$body,$headers]=request($url,['csrf'=>$matches[1], 'password'=>'test-password-1234'],$cookie);
if (!str_contains($headers[0] ?? '', '303')) throw new RuntimeException('Login failed');
foreach ($headers as $line) if (preg_match('/^Set-Cookie:\s*([^;]+)/i', $line, $m)) $cookie=$m[1];
[$html,$headers]=request($url,null,$cookie);
if (!str_contains($html, '記事管理') || !preg_match('/data-csrf="([a-f0-9]+)"/', $html, $matches)) throw new RuntimeException('Authenticated page missing');
// Upload a genuine PNG using PHP's multipart upload handling.
$image = imagecreatetruecolor(2, 2); ob_start(); imagepng($image); $png = ob_get_clean(); imagedestroy($image);
$boundary = 'cms-test-boundary'; $parts = '';
foreach (['csrf'=>$matches[1], 'action'=>'upload'] as $name=>$value) $parts .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
$parts .= "--$boundary\r\nContent-Disposition: form-data; name=\"image\"; filename=\"test.png\"\r\nContent-Type: image/png\r\n\r\n".$png."\r\n--$boundary--\r\n";
$ctx=stream_context_create(['http'=>['method'=>'POST','ignore_errors'=>true,'header'=>"Cookie: $cookie\r\nContent-Type: multipart/form-data; boundary=$boundary\r\n",'content'=>$parts]]);
$uploaded=json_decode((string)file_get_contents($api,false,$ctx),true); $imageName=$uploaded['data']['name'] ?? '';
if (!preg_match('/\A[a-f0-9]{32}\.png\z/', $imageName)) throw new RuntimeException('Image upload failed: '.json_encode($uploaded));
[$privateImage,$headers]=request('http://127.0.0.1:18090/admin/media.php?name='.$imageName, null, $cookie);
if (!str_starts_with((string)$privateImage, "\x89PNG")) throw new RuntimeException('Authenticated image preview failed');
[$privateImage,$headers]=request('http://127.0.0.1:18090/admin/media.php?name='.$imageName);
if (!str_contains($headers[0] ?? '', '401')) throw new RuntimeException('Unauthenticated image preview allowed');
$id=str_repeat('a',32); $article=['id'=>$id,'title'=>'HTTP test','category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'hello']]],['type'=>'image','src'=>$imageName,'alt'=>'test image']]];
$previewArticle=$article; $previewArticle['title']='<script>preview</script>'; $previewArticle['blocks'][]=['type'=>'list','items'=>['<unsafe>', '項目']];
[$preview,$previewHeaders]=request('http://127.0.0.1:18090/admin/preview.php',['csrf'=>$matches[1], 'article'=>json_encode($previewArticle)],$cookie);
if (!str_contains($previewHeaders[0] ?? '', '200') || !str_contains($preview, '&lt;script&gt;preview&lt;/script&gt;') || !str_contains($preview, '<li>&lt;unsafe&gt;</li>') || !str_contains($preview,'media.php?name='.$imageName) || str_contains($preview, '<script>preview</script>')) throw new RuntimeException('Preview failed');
if (file_exists($_SERVER['TEST_PUBLIC'].'/news/'.$id.'.html')) throw new RuntimeException('Preview published article');
[$preview,$previewHeaders]=request('http://127.0.0.1:18090/admin/preview.php',['csrf'=>'invalid', 'article'=>json_encode($previewArticle)],$cookie);
if (!str_contains($previewHeaders[0] ?? '', '403')) throw new RuntimeException('Preview CSRF not rejected');
[$body,$headers]=request($api,['csrf'=>$matches[1], 'action'=>'save', 'article'=>json_encode($article)],$cookie);
if (!str_contains($headers[0] ?? '', '200') || !str_contains($body, $id)) throw new RuntimeException('Save failed: '.$body);
[$body,$headers]=request($api,['csrf'=>$matches[1], 'action'=>'publish', 'id'=>$id],$cookie);
if (!str_contains($headers[0] ?? '', '200')) throw new RuntimeException('Publish failed: '.$body);
[$body,$headers]=request('http://127.0.0.1:18090/news/'.$id.'.html');
if (!str_contains($body, 'HTTP test') || !str_contains($body, $imageName)) throw new RuntimeException('Published page missing image');
[$body,$headers]=request('http://127.0.0.1:18090/news/media/'.$imageName);
if (!str_starts_with((string)$body, "\x89PNG")) throw new RuntimeException('Published image missing');
$imagePath = $_SERVER['TEST_PUBLIC'].'/news/media/'.$imageName;
if ((fileperms($imagePath) & 0004) === 0) throw new RuntimeException('Published image is not readable by the web server');
[$body,$headers]=request($api,['csrf'=>'invalid','action'=>'list'],$cookie);
if (!str_contains($headers[0] ?? '', '403')) throw new RuntimeException('CSRF not rejected');
echo "HTTP login, upload, save, publish and CSRF tests passed\n";
