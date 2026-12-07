<?php
declare(strict_types=1);
function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
require __DIR__ . '/../core/content.php';
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Test failed'); }
$out = renderContent([['type'=>'heading','runs'=>[['text'=>'<script>']]], ['type'=>'paragraph','runs'=>[['text'=>'Hi', 'bold'=>true, 'color'=>'red', 'href'=>'https://example.com/']]], ['type'=>'image','src'=>str_repeat('a', 32).'.png','alt'=>'<image>']]);
check(str_contains($out, '&lt;script&gt;') && !str_contains($out, '<script>'));
check(str_contains($out, 'class="cms-color-red"') && str_contains($out, '<strong>Hi</strong>') && str_contains($out, 'alt="&lt;image&gt;"'));
foreach ([ [['type'=>'paragraph','runs'=>[['text'=>'x','color'=>'red\" onmouseover=\"alert(1)']]]], [['type'=>'image','src'=>'../../hack.png','alt'=>'']], [['type'=>'paragraph','runs'=>[['text'=>'x','href'=>'javascript:alert(1)']]]] ] as $bad) {
    try { renderContent($bad); throw new RuntimeException('Expected rejection'); } catch (InvalidArgumentException $e) {}
}
echo "content tests passed\n";
