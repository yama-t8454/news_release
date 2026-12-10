<?php
declare(strict_types=1);

/** Render a restricted document model; never accept arbitrary HTML. */
function renderContent(array $blocks): string {
    if (count($blocks) > 500) throw new InvalidArgumentException('本文が長すぎます。');
    $html = '';
    foreach ($blocks as $block) {
        if (!is_array($block) || !isset($block['type']) || !is_string($block['type'])) throw new InvalidArgumentException('本文の形式が不正です。');
        if ($block['type'] === 'image') {
            $src = $block['src'] ?? null; $alt = $block['alt'] ?? null;
            if (!is_string($src) || !preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $src) || !is_string($alt) || strlen($alt) > 2000) throw new InvalidArgumentException('画像の指定が不正です。');
            $html .= '<figure><img src="../media/' . h($src) . '" alt="' . h($alt) . '" loading="lazy"></figure>';
            continue;
        }
        if ($block['type'] === 'list') {
            $items = $block['items'] ?? null;
            if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 100) throw new InvalidArgumentException('箇条書きが不正です。');
            $html .= '<ul>';
            foreach ($items as $item) {
                if (!is_string($item) || trim($item) === '' || strlen($item) > 10000) throw new InvalidArgumentException('箇条書きが不正です。');
                $html .= '<li>'.h($item).'</li>';
            }
            $html .= '</ul>'; continue;
        }
        $tag = match ($block['type']) { 'paragraph' => 'p', 'heading' => 'h2', default => throw new InvalidArgumentException('未対応の本文要素です。') };
        $runs = $block['runs'] ?? null;
        if (!is_array($runs) || !array_is_list($runs) || count($runs) > 500) throw new InvalidArgumentException('本文の形式が不正です。');
        $inside = '';
        foreach ($runs as $run) {
            if (!is_array($run) || !isset($run['text']) || !is_string($run['text']) || strlen($run['text']) > 100000) throw new InvalidArgumentException('本文の形式が不正です。');
            $text = nl2br(h($run['text']), false);
            if (($run['bold'] ?? false) === true) $text = '<strong>'.$text.'</strong>';
            if (isset($run['color'])) {
                if (!is_string($run['color']) || !in_array($run['color'], ['red','blue','green','orange'], true)) throw new InvalidArgumentException('文字色が不正です。');
                $text = '<span class="cms-color-'.h($run['color']).'">'.$text.'</span>';
            }
            if (isset($run['href'])) {
                $href = $run['href'];
                if (!is_string($href) || !filter_var($href, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($href, PHP_URL_SCHEME)), ['http','https'], true)) throw new InvalidArgumentException('リンクはhttpまたはhttpsのURLを指定してください。');
                $text = '<a href="'.h($href).'">'.$text.'</a>';
            }
            $inside .= $text;
        }
        $html .= '<'.$tag.'>'.$inside.'</'.$tag.'>';
    }
    return $html;
}
