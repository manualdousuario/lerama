<?php

// Conjunto fixo de dados para comparar a versão Laravel com a Symfony.
// Uso: php seed.php "mysql:host=127.0.0.1;port=33306;dbname=lerama_golden" root ""

[, $dsn, $user, $pass] = $argv + [3 => ''];
$db = new PDO($dsn.';charset=utf8mb4', $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$db->exec('SET FOREIGN_KEY_CHECKS=0');
foreach (['feed_categories', 'feed_tags', 'feed_items', 'feeds', 'categories', 'tags', 'users'] as $table) {
    $db->exec("TRUNCATE TABLE $table");
}
$db->exec('SET FOREIGN_KEY_CHECKS=1');

$insert = static function (string $table, array $row) use ($db): void {
    $cols = implode(',', array_keys($row));
    $marks = implode(',', array_fill(0, count($row), '?'));
    $db->prepare("INSERT INTO $table ($cols) VALUES ($marks)")->execute(array_values($row));
};

$stamp = '2026-01-02 03:04:05';

foreach ([['Blogs', 'blogs'], ['Notícias & Política', 'noticias-politica'], ['Vazia', 'vazia']] as $i => [$name, $slug]) {
    $insert('categories', ['id' => $i + 1, 'name' => $name, 'slug' => $slug, 'created_at' => $stamp, 'updated_at' => $stamp]);
}
foreach ([['Tecnologia', 'tecnologia'], ['Ciência <b>', 'ciencia_x'], ['Órfã', 'orfa']] as $i => [$name, $slug]) {
    $insert('tags', ['id' => $i + 1, 'name' => $name, 'slug' => $slug, 'created_at' => $stamp, 'updated_at' => $stamp]);
}

$statuses = ['online', 'online', 'online', 'offline', 'paused', 'pending', 'rejected'];
$types = ['rss2', 'atom', 'json', 'csv', 'xml', 'rdf', 'rss1'];

for ($f = 1; $f <= 60; ++$f) {
    $insert('feeds', [
        'id' => $f,
        'title' => sprintf('Feed %02d %s', $f, ['Ação', '"aspas" & cia', '<i>tag</i>'][$f % 3]),
        'feed_url' => "https://site$f.test/feed.xml",
        'site_url' => "https://site$f.test/".(0 === $f % 4 ? '?a=1&b=2' : ''),
        'slug' => "site$f-test",
        'feed_type' => $types[$f % 7],
        'status' => $statuses[$f % 7],
        'language' => ['pt_BR', 'en', 'es', null][$f % 4],
        'last_checked' => $f % 5 ? '2026-11-0'.(1 + $f % 9).' 10:20:30' : null,
        'last_updated' => $f % 6 ? '2026-11-0'.(1 + $f % 9).' 11:22:33' : null,
        'next_fetch_at' => 1700000000 + $f,
        'shuffle' => $f % 2,
        'created_at' => $stamp,
        'updated_at' => $stamp,
    ]);
    if ($f % 2) {
        $insert('feed_categories', ['feed_id' => $f, 'category_id' => 1, 'created_at' => $stamp]);
    }
    if (0 === $f % 3) {
        $insert('feed_categories', ['feed_id' => $f, 'category_id' => 2, 'created_at' => $stamp]);
        $insert('feed_tags', ['feed_id' => $f, 'tag_id' => 1, 'created_at' => $stamp]);
    }
    if (0 === $f % 5) {
        $insert('feed_tags', ['feed_id' => $f, 'tag_id' => 2, 'created_at' => $stamp]);
    }
}

$bodies = [
    '<p>Conteúdo do artigo sobre confeitaria, com <strong>acentuação</strong> e mais de trinta caracteres.</p>',
    '<script>alert(1)</script><p onclick="x()">Texto &amp; mais <a href="javascript:alert(1)">link</a> perigoso ]]> fim</p>',
    'curto',
    null,
    '<style>p{}</style><p>'.str_repeat('Lorem ipsum dolor sit amet, ', 30).'</p><img src="data:image/png;base64,AAA">',
];
$start = new DateTimeImmutable('2026-12-12 12:00:00');

for ($i = 1; $i <= 130; ++$i) {
    $body = $bodies[$i % 5];
    $excerpt = null === $body ? null : mb_substr(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, 320);
    $insert('feed_items', [
        'id' => $i,
        'feed_id' => 1 + $i % 40,
        'title' => sprintf('Artigo %03d %s', $i, ['é ótimo', '<b>negrito</b> & "aspas"', "com 'simples'"][$i % 3]),
        'author' => [null, 'Maria', 'João & Zé', ''][$i % 4],
        'content' => $body,
        'excerpt' => $excerpt,
        'url' => "https://site.test/post/$i".($i % 3 ? '' : '?x=1&y=2'),
        'image_url' => 0 === $i % 4 ? "http://127.0.0.1:1/img$i.jpg" : null,
        'image_fetched_at' => $i % 2 ? $stamp : null,
        'guid' => "guid-$i",
        'published_at' => $start->modify("-{$i} hours")->format('Y-m-d H:i:s'),
        'is_visible' => 0 === $i % 9 ? 0 : 1,
        'created_at' => $stamp,
        'updated_at' => $stamp,
    ]);
}

$db->exec('UPDATE feeds f SET item_count=(SELECT COUNT(*) FROM feed_items WHERE feed_id=f.id), visible_item_count=(SELECT COUNT(*) FROM feed_items WHERE feed_id=f.id AND is_visible=1), last_feed_item_id=(SELECT MIN(id) FROM feed_items WHERE feed_id=f.id AND is_visible=1)');
$db->exec('UPDATE categories c SET item_count=(SELECT COUNT(DISTINCT fi.id) FROM feed_items fi JOIN feed_categories fc ON fc.feed_id=fi.feed_id WHERE fc.category_id=c.id AND fi.is_visible=1)');
$db->exec('UPDATE tags t SET item_count=(SELECT COUNT(DISTINCT fi.id) FROM feed_items fi JOIN feed_tags ft ON ft.feed_id=fi.feed_id WHERE ft.tag_id=t.id AND fi.is_visible=1)');
// Mantém updated_at determinístico (ON UPDATE CURRENT_TIMESTAMP).
foreach (['feeds', 'categories', 'tags'] as $table) {
    $db->exec("UPDATE $table SET updated_at='$stamp'");
}

echo "ok\n";
