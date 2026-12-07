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
$id=str_repeat('a',32); $article=['id'=>$id,'title'=>'HTTP test','category'=>'news','blocks'=>[['type'=>'paragraph','runs'=>[['text'=>'hello']]]]];
[$body,$headers]=request($api,['csrf'=>$matches[1], 'action'=>'save', 'article'=>json_encode($article)],$cookie);
if (!str_contains($headers[0] ?? '', '200') || !str_contains($body, $id)) throw new RuntimeException('Save failed: '.$body);
[$body,$headers]=request($api,['csrf'=>$matches[1], 'action'=>'publish', 'id'=>$id],$cookie);
if (!str_contains($headers[0] ?? '', '200')) throw new RuntimeException('Publish failed: '.$body);
[$body,$headers]=request('http://127.0.0.1:18090/news/'.$id.'.html');
if (!str_contains($body, 'HTTP test')) throw new RuntimeException('Published page missing');
[$body,$headers]=request($api,['csrf'=>'invalid','action'=>'list'],$cookie);
if (!str_contains($headers[0] ?? '', '403')) throw new RuntimeException('CSRF not rejected');
echo "HTTP login, save, publish and CSRF tests passed\n";
