<?php
/* /ads.txt para Google AdSense: sale del código de editor guardado en assets/ads.json (se publica solo cuando hay uno). */
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: public, max-age=3600');
$a = json_decode(@file_get_contents(dirname(__DIR__) . '/assets/ads.json') ?: '{}', true) ?: [];
$c = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($a['client'] ?? '')));
$pub = preg_replace('/^ca-/', '', $c);
if ($pub === '' || strpos($pub, 'pub-') !== 0) { http_response_code(404); echo "# sin anuncios por ahora\n"; exit; }
echo "google.com, $pub, DIRECT, f08c47fec0942fa0\n";
