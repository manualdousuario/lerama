<?php

// Grava status, headers e corpo de cada rota pública.
// Uso: php capture.php http://127.0.0.1:8801 <diretório de saída>

[, $base, $out] = $argv;
@mkdir($out, 0777, true);

$paths = [
    '/', '/page/1', '/page/2', '/page/6', '/page/999', '/page/0', '/page/abc',
    '/?search=confeitaria', '/?search=+confeitaria', '/?search=%20%20', '/?search=inexistentexyz', '/?search=confeitaria&page=2',
    '/page/2?search=confeitaria', '/?feed=1', '/?feed=abc', '/?feed=1&search=confeitaria', '/?latest=1', '/page/2?latest=1',
    '/?category=blogs', '/?category=blogs&search=x', '/?tag=tecnologia&latest=1', '/?category=&tag=', '/?category=&tag=tecnologia',
    '/?category=noticias-politica&tag=tecnologia', '/tag/tecnologia', '/tag/tecnologia/page/2', '/tag/tecnologia/page/99', '/tag/ciencia_x',
    '/tag/inexistente', '/category/blogs', '/category/blogs/page/2', '/category/blogs/page/99', '/category/vazia', '/category/inexistente',
    '/category/blogs?tag=tecnologia', '/category/blogs?search=confeitaria', '/category/com%20espaco',
    '/feeds', '/feeds/page/1', '/feeds/page/2', '/feeds/page/9', '/feeds?category=blogs', '/feeds?tag=tecnologia', '/feeds?category=blogs&tag=tecnologia',
    '/feeds?category=nada', '/feeds?category=&tag=', '/feeds/site1-test', '/feeds/site1-test/page/2', '/feeds/site50-test', '/feeds/site3-test', '/feeds/nao-existe', '/feeds/nao-existe/page/2',
    '/categories', '/tags', '/feed-builder', '/suggest-feed', '/up',
    '/feed', '/feed/rss', '/feed/rss?per_page=3&page=2', '/feed/rss?category=blogs', '/feed/rss?tags=tecnologia,ciencia_x&per_page=5',
    '/feed/json', '/feed/json?per_page=500', '/feed/json?per_page=0', '/feed/json?per_page=3&page=2', '/feed/json?page=-1',
    '/feed/json?category=blogs', '/feed/json?categories=blogs,noticias-politica&per_page=4', '/feed/json?tag=tecnologia', '/feed/json?category=nada', '/feed/json?category=&categories=blogs',
    '/random', '/shuffle', '/shuffle?ajax=1', '/nao-existe', '/admin', '/admin/feeds', '/admin/login',
];

foreach ($paths as $path) {
    $ch = curl_init($base.$path);
    $headers = [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_HEADERFUNCTION => static function ($ch, $line) use (&$headers) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }

            return strlen($line);
        },
    ]);
    $body = (string) curl_exec($ch);
    $keep = array_intersect_key($headers, array_flip([
        'location', 'content-type', 'x-frame-options', 'x-content-type-options', 'x-xss-protection', 'referrer-policy',
        'permissions-policy', 'content-security-policy', 'access-control-allow-origin', 'access-control-allow-methods', 'access-control-allow-headers', 'pragma', 'expires',
    ]));
    ksort($keep);
    if (isset($keep['location'])) {
        $keep['location'] = str_replace($base, '', $keep['location']);
    }
    $record = ['path' => $path, 'status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'headers' => $keep, 'body' => str_replace($base, '{base}', $body)];
    file_put_contents($out.'/'.substr(md5($path), 0, 10).'.json', json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    printf("%d %s%s\n", $record['status'], $path, isset($keep['location']) ? ' -> '.$keep['location'] : '');
}
