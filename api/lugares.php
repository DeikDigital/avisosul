<?php
/* Buscador de lugares de todo el mundo para la vista en vivo ("Otro lugar").
   GET ?q=texto&lang=es|pt -> {ok, lugares:[{n, d, la, lo, cc}]}
   1) Nominatim (OpenStreetMap, nombres en español o portugués; máx. 1 pedido por segundo, por eso el cache), 2) si no contesta, Photon (komoot).
   Cada búsqueda se guarda 30 días en datos_privados/geo/ para no repetir pedidos. Datos © colaboradores de OpenStreetMap. */
require __DIR__ . '/_comun.php';
const GEO_DIAS = 30;

$q = trim(mb_substr(preg_replace('/\s+/', ' ', strip_tags((string)($_GET['q'] ?? ''))), 0, 80));
$lang = ($_GET['lang'] ?? '') === 'pt' ? 'pt' : 'es';
if (mb_strlen($q) < 2) salir(['ok' => false, 'error' => 'corto'], 400);

$dir = dir_privado() . '/geo'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
$f = $dir . '/' . substr(hash('sha256', 'v2|' . $lang . '|' . mb_strtolower($q)), 0, 24) . '.json';
if (file_exists($f) && filemtime($f) > time() - GEO_DIAS * 86400) { header('Cache-Control: public, max-age=86400'); echo file_get_contents($f); exit; }

function pedir($u, $seg = 5) {
    $ch = curl_init($u);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $seg, CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'AvisoSul/1.0 (https://avisosul.com)', CURLOPT_HTTPHEADER => ['Accept-Language: ' . ($GLOBALS['lang'] === 'pt' ? 'pt-BR,pt' : 'es,pt') . ';q=0.9,en;q=0.5']]);
    $r = curl_exec($ch); $cod = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $cod === 200 ? json_decode($r, true) : null;
}
/* el detalle que ayuda a elegir: "Córdoba, Argentina" */
function detalle($partes, $n) { return implode(', ', array_values(array_unique(array_filter($partes, fn($x) => $x && $x !== $n)))); }

$out = null;
/* Nominatim primero: devuelve los nombres en el idioma del usuario ("Ciudad Autónoma de Buenos Aires, Argentina"); Photon solo en inglés o local */
$j = pedir('https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=8&accept-language=' . ($lang === 'pt' ? 'pt-BR,pt,es' : 'es,pt') . '&q=' . urlencode($q), 4);
    if (is_array($j)) {
        $out = [];
        foreach ($j as $x) {
            $a = $x['address'] ?? []; $n = $x['name'] ?: explode(',', $x['display_name'] ?? '')[0];
            if ($n === '') continue;
            $out[] = ['n' => $n, 'd' => detalle([$a['city'] ?? ($a['town'] ?? ''), $a['state'] ?? '', $a['country'] ?? ''], $n), 'la' => round((float)$x['lat'], 5), 'lo' => round((float)$x['lon'], 5), 'cc' => strtolower($a['country_code'] ?? '')];
        }
    }
if (!$out) {
    $j = pedir('https://photon.komoot.io/api/?limit=8&q=' . urlencode($q));
    if (is_array($j) && isset($j['features'])) {
        $out = [];
        foreach ($j['features'] as $x) {
            $p = $x['properties'] ?? []; $c = $x['geometry']['coordinates'] ?? null; $n = $p['name'] ?? ($p['city'] ?? '');
            if (!$c || $n === '') continue;
            $out[] = ['n' => $n, 'd' => detalle([$p['city'] ?? '', $p['state'] ?? '', $p['country'] ?? ''], $n), 'la' => round($c[1], 5), 'lo' => round($c[0], 5), 'cc' => strtolower($p['countrycode'] ?? '')];
        }
    }
}
if ($out === null) { header('Cache-Control: no-store'); salir(['ok' => false, 'error' => 'geo']); }
/* sin repetidos: mismo nombre a menos de ~2 km */
$vis = []; $l = [];
foreach ($out as $x) { $k = mb_strtolower($x['n']) . '|' . round($x['la'] * 50) . '|' . round($x['lo'] * 50); if (isset($vis[$k])) continue; $vis[$k] = 1; $l[] = $x; }
$r = json_encode(['ok' => true, 'lugares' => array_slice($l, 0, 8), 'fuente' => '© colaboradores de OpenStreetMap'], JSON_UNESCAPED_UNICODE);
if ($l) file_put_contents($f, $r);
header('Cache-Control: public, max-age=86400');
echo $r;
