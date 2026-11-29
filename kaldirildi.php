<?php
// Alan adının eski sahibinden kalan adresler için 410 (kalıcı olarak yok). .htaccess bu adresleri buraya yönlendirir.
// Sunucu (LiteSpeed) RewriteRule [G] işaretini kendi İngilizce 404 sayfasına çevirdiği için 410'u PHP gönderir.
// Görünüm 404.html ile aynı; sayaç betiği (assets/oyunlar.js) çıkarılır, bu adresler panel istatistiğine girmez.
declare(strict_types=1);
http_response_code(410);
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: public, max-age=86400');
$h = (string)@file_get_contents(__DIR__ . '/404.html');
echo preg_replace('~<script[^>]*/assets/oyunlar\.js[^>]*></script>~', '', $h);
