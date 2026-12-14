<?php

// Feeds fixos para comparar o processador de duas versões do app.
// Uso: php -S 127.0.0.1:8803 tests/Golden/feeds.php

$path = parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH);
$page = (int) ($_GET['page'] ?? 1);
$base = 'http://127.0.0.1:8803';
$send = static function (string $type, string $body, int $status = 200, array $headers = []): void {
    http_response_code($status);
    header("Content-Type: $type");
    array_map(header(...), $headers);
    echo $body;
};

$rssItem = static fn (int $n, string $body = '', string $title = ''): string => sprintf(
    '<item><title>%s</title><link>%s/post/%d</link><guid isPermaLink="false">rss-%d</guid><dc:creator>Zé &amp; Cia</dc:creator><pubDate>Tue, %02d Nov 2026 10:00:00 -0300</pubDate><description><![CDATA[%s]]></description></item>',
    '' === $title ? "Título &amp; &lt;b&gt;nº $n&lt;/b&gt;" : $title, $base, $n, $n, 1 + $n % 28, '' === $body ? "<p>Corpo <strong>do</strong> artigo $n, com acentuação e mais de trinta letras.</p>" : $body,
);
$rss = static fn (string $items, string $extra = ''): string => '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:atom="http://www.w3.org/2005/Atom"><channel><title>Canal de teste</title><link>http://127.0.0.1:8803/</link><description>d</description>'.$extra.$items.'</channel></rss>';

match (true) {
    '/rss' === $path => $send('application/rss+xml', $rss(
        $rssItem(1).$rssItem(2, '<form action="/wp-login.php?action=postpass">x</form>').$rssItem(3, '<p>Assine para continuar lendo</p>').$rssItem(4, title: ' ').$rssItem(5, '<script>alert(1)</script>curto'),
    )),
    '/rss-paged' === $path => $send('application/rss+xml', $rss(
        $rssItem(100 + $page * 2).$rssItem(101 + $page * 2),
        $page < 3 ? '<atom:link rel="next" href="/rss-paged?page='.($page + 1).'"/>' : '',
    )),
    '/atom' === $path => $send('application/atom+xml', '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><title>Atom</title><id>urn:a</id><updated>2026-11-01T00:00:00Z</updated><entry><id>urn:a:1</id><title type="html">Entrada &lt;i&gt;um&lt;/i&gt;</title><link href="'.$base.'/post/201"/><author><name>Ana</name></author><published>2026-11-05T12:00:00+02:00</published><updated>2026-11-05T12:00:00Z</updated><content type="html">&lt;p&gt;Conteúdo em Atom&lt;/p&gt;</content></entry></feed>'),
    '/rdf' === $path => $send('application/rdf+xml', '<?xml version="1.0"?><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns="http://purl.org/rss/1.0/" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel rdf:about="'.$base.'"><title>RDF</title><link>'.$base.'</link><description>d</description></channel><item rdf:about="'.$base.'/post/301"><title>RDF um</title><link>'.$base.'/post/301</link><description>texto rdf</description><dc:date>2026-11-02T01:02:03Z</dc:date></item></rdf:RDF>'),
    '/json' === $path => $send('application/json', json_encode([
        'items' => [
            ['id' => "j-$page-1", 'title' => 'JSON <b>um</b>', 'url' => "$base/post/40$page", 'content_html' => '<p>olá</p>', 'author' => ['name' => 'Bia'], 'date_published' => '2026-11-03 08:00:00'],
            ['id' => "j-$page-2", 'title' => '', 'url' => "$base/post/41$page", 'summary' => 'resumo', 'date' => '2026-11-03 09:00:00'],
            ['title' => 'sem id'],
        ],
        'next' => $page < 2 ? "$base/json?page=2" : null,
    ])),
    '/csv' === $path => $send('text/csv', 1 === $page
        ? "title,author,content,url,guid,date\n\"CSV, um\",Léo,\"<p>corpo</p>\",$base/post/501,c-1,2026-11-04 10:00:00\nCSV dois,,,$base/post/502,c-2,2026-11-04 11:00:00\nlinha,curta\n"
        : "title,author,content,url,guid,date\n"),
    '/xml' === $path => $send('application/xml', '<?xml version="1.0"?><dados><link rel="next" href="'.($page < 2 ? "$base/xml?page=2" : '').'"/><item><guid>x-'.$page.'</guid><title>XML '.$page.'</title><author>Rui</author><link>'.$base.'/post/60'.$page.'</link><description>texto &lt;em&gt;xml&lt;/em&gt;</description><pubDate>2026-11-0'.$page.' 10:00:00</pubDate></item></dados>'),
    '/304' === $path => '"v1"' === ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') ? http_response_code(304) : $send('application/rss+xml', $rss($rssItem(700)), headers: ['ETag: "v2"', 'Last-Modified: Sun, 01 Nov 2026 00:00:00 GMT']),
    '/500' === $path => $send('text/html', 'erro', 500),
    '/html' === $path => $send('text/html', '<html><body>não é feed</body></html>'),
    str_starts_with($path, '/post/') => $send('text/html', match ((int) substr($path, 6) % 5) {
        0 => '<meta property="og:image" content="https://img.example/a.jpg?x=1&amp;y=2">',
        1 => "<meta content='/rel/b.png' property='og:image'>",
        2 => '<meta property="og:image" content="http://192.168.0.1/c.jpg">',
        3 => '<p>sem imagem</p>',
        4 => '<meta property="og:image" content="//cdn.example/d.webp">',
    }),
    default => $send('text/plain', 'não encontrado', 404),
};
