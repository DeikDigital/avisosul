<?php
/* Dónde guardar el auto: techos cerca (estaciones de servicio, shoppings y cocheras cubiertas) con datos de OpenStreetMap.
   GET ?lat=&lon=  -> lugares a menos de ~6 km, ordenados por distancia.
   Se pide a Overpass desde el servidor (el celular no espera a una API lenta) y se guarda por celda de ~2 km durante 30 días.
   php api/techos.php --precalcular  -> deja listas las celdas de las ciudades de ciudades.json (unas pocas por vuelta).
   Datos © colaboradores de OpenStreetMap (ODbL). */
require __DIR__ . '/_comun.php';
header('Cache-Control: public, max-age=3600');
const DIAS = 30;
const OVERPASS = ['https://overpass-api.de/api/interpreter', 'https://overpass.kumi.systems/api/interpreter', 'https://maps.mail.ru/osm/tools/overpass/api/interpreter'];

function km($a1, $o1, $a2, $o2) {
    $p = M_PI / 180;
    return 6371 * hypot(($o2 - $o1) * $p * cos(($a1 + $a2) / 2 * $p), ($a2 - $a1) * $p);
}
function celda($lat, $lon) { return [round($lat * 50) / 50, round($lon * 50) / 50]; }   // 0,02° ≈ 2 km
function archivo($c) { $d = dir_privado() . '/techos'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d . '/' . sprintf('%.2f_%.2f', $c[0], $c[1]) . '.json'; }

function overpass($lat, $lon, $seg = 12) {
    $q = "[out:json][timeout:15];(nwr[\"amenity\"=\"fuel\"](around:5000,$lat,$lon);nwr[\"shop\"=\"mall\"](around:7000,$lat,$lon);"
       . "nwr[\"amenity\"=\"parking\"][\"parking\"~\"multi-storey|underground\"](around:6000,$lat,$lon);nwr[\"amenity\"=\"parking\"][\"covered\"=\"yes\"](around:6000,$lat,$lon););out center tags 150;";
    foreach (OVERPASS as $u) {
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => 'data=' . urlencode($q), CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $seg, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_USERAGENT => 'AvisoSul/1.0 (avisosul.com)']);
        $r = curl_exec($ch); $cod = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $j = $cod === 200 ? json_decode($r, true) : null;
        if (is_array($j) && isset($j['elements'])) return $j['elements'];
    }
    return null;
}
function limpiar($el) {
    $out = [];
    foreach ($el as $e) {
        $t = $e['tags'] ?? []; $la = $e['lat'] ?? ($e['center']['lat'] ?? null); $lo = $e['lon'] ?? ($e['center']['lon'] ?? null);
        if ($la === null) continue;
        $tipo = ($t['shop'] ?? '') === 'mall' ? 'mall' : (($t['amenity'] ?? '') === 'fuel' ? 'fuel' : 'park');
        $out[] = ['t' => $tipo, 'n' => mb_substr((string)($t['name'] ?? ($t['brand'] ?? '')), 0, 60), 'la' => round($la, 5), 'lo' => round($lo, 5)];
    }
    return $out;
}
/* lugares de la celda: del archivo si es reciente; si no, de Overpass (y si Overpass falla, el archivo viejo) */
function lugares($c, $seg = 4) {
    $f = archivo($c);
    if (file_exists($f) && filemtime($f) > time() - DIAS * 86400) return json_decode(file_get_contents($f), true);
    $el = overpass($c[0], $c[1], $seg);
    if ($el === null) return file_exists($f) ? json_decode(file_get_contents($f), true) : null;
    $l = limpiar($el); file_put_contents($f, json_encode($l, JSON_UNESCAPED_UNICODE)); return $l;
}

if (PHP_SAPI === 'cli') {
    if (!in_array('--precalcular', $argv)) exit;
    $hechas = 0;
    foreach (json_decode(file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) as $ci) {
        if (!in_array($ci['pais'] ?? '', ['ar', 'br', 'uy', 'py', 'bo'])) continue;
        $c = celda($ci['lat'], $ci['lon']); $f = archivo($c);
        if (file_exists($f) && filemtime($f) > time() - (DIAS - 2) * 86400) continue;
        $l = lugares([$c[0], $c[1]], 20); if (file_exists($f)) touch($f);
        echo $ci['slug'] . ': ' . ($l === null ? 'sin respuesta' : count($l) . ' lugares') . "\n";
        if ($l === null || ++$hechas >= 6) break;   // Overpass no contesta: se sigue en la próxima vuelta
        sleep(2);
    }
    if (!$hechas) echo "techos al día\n";
    exit;
}

$lat = is_numeric($_GET['lat'] ?? null) ? (float)$_GET['lat'] : null; $lon = is_numeric($_GET['lon'] ?? null) ? (float)$_GET['lon'] : null;
if ($lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180) salir(['ok' => false, 'error' => 'coordenadas'], 400);
$l = lugares(celda($lat, $lon));
if ($l === null) { header('Cache-Control: no-store'); salir(['ok' => false, 'error' => 'osm']); }
foreach ($l as &$x) $x['km'] = round(km($lat, $lon, $x['la'], $x['lo']), 2);
unset($x);
usort($l, fn($a, $b) => $a['km'] <=> $b['km']);
salir(['ok' => true, 'lugares' => array_slice($l, 0, 40), 'fuente' => '© colaboradores de OpenStreetMap']);
