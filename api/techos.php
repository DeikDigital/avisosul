<?php
/* Dónde guardar el auto: techos cerca (estaciones de servicio, shoppings y cocheras cubiertas) con datos de OpenStreetMap.
   GET ?lat=&lon=  -> lugares a menos de ~6 km, ordenados por distancia (también los techos que marcaron los vecinos).
   POST {acao:'marcar', lat, lon, tipo, n} -> un vecino suma un techo que no está en el mapa (refugios.json, en datos_privados).
   Se pide a Overpass desde el servidor y se guarda por celda de ~2 km durante 30 días. Si Overpass está saturado
   (13/12/2026: todos los espejos en 502/504), se usa Photon (komoot), que responde en ~0,3 s; eso se guarda solo 1 día.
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
/* Photon (buscador de OpenStreetMap de komoot): búsqueda por cercanía con filtro de etiqueta. No distingue cocheras
   cubiertas de playas al aire libre, así que de los estacionamientos solo quedan los que por el nombre son techados. */
const PHOTON = 'https://photon.komoot.io/reverse';
const TECHADO = '/cochera|garage|garaje|subsuelo|subterr|cubiert|coberto|techad|edificio|torre|shopping/i';
function photon($lat, $lon, $seg = 5) {
    $pide = ['fuel' => ['amenity:fuel', 5], 'mall' => ['shop:mall', 7], 'park' => ['amenity:parking', 6]];
    $mh = curl_multi_init(); $hs = [];
    foreach ($pide as $t => [$tag, $r]) {
        $ch = curl_init(PHOTON . "?lat=$lat&lon=$lon&radius=$r&limit=50&osm_tag=$tag");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $seg, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_USERAGENT => 'AvisoSul/1.0 (avisosul.com)']);
        curl_multi_add_handle($mh, $ch); $hs[$t] = $ch;
    }
    do { $st = curl_multi_exec($mh, $vivos); if ($vivos) curl_multi_select($mh, 1); } while ($vivos && $st === CURLM_OK);
    $out = []; $alguno = false;
    foreach ($hs as $t => $ch) {
        $j = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 ? json_decode(curl_multi_getcontent($ch), true) : null;
        curl_multi_remove_handle($mh, $ch); curl_close($ch);
        if (!is_array($j) || !isset($j['features'])) continue;
        $alguno = true;
        foreach ($j['features'] as $f) {
            $n = (string)($f['properties']['name'] ?? ''); $c = $f['geometry']['coordinates'] ?? null;
            if (!$c || ($t === 'park' && !preg_match(TECHADO, $n))) continue;
            $out[] = ['t' => $t, 'n' => mb_substr($n, 0, 60), 'la' => round($c[1], 5), 'lo' => round($c[0], 5)];
        }
    }
    curl_multi_close($mh);
    return $alguno ? $out : null;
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
/* lugares de la celda: del archivo si es reciente. Si no: el precálculo (CLI) pide a Overpass, que trae las cocheras cubiertas;
   el celular, a Photon primero (rápido), después el archivo viejo y por último Overpass con poco tiempo. */
function guardar($f, $l, $fresco) { file_put_contents($f, json_encode($l, JSON_UNESCAPED_UNICODE)); if (!$fresco) touch($f, time() - (DIAS - 1) * 86400); return $l; }
function lugares($c, $seg = 3) {
    $f = archivo($c); $cli = PHP_SAPI === 'cli';
    if (file_exists($f) && filemtime($f) > time() - DIAS * 86400) return json_decode(file_get_contents($f), true);
    if ($cli) { $el = overpass($c[0], $c[1], $seg); if ($el !== null) return guardar($f, limpiar($el), true); return file_exists($f) ? json_decode(file_get_contents($f), true) : null; }
    $p = photon($c[0], $c[1]);
    if ($p !== null && ($p || !file_exists($f))) return guardar($f, $p, false);   // "viejo" a propósito: sirve 1 día y el precálculo lo cambia por Overpass
    if (file_exists($f)) return json_decode(file_get_contents($f), true);
    if (!$cli) { $el = overpass($c[0], $c[1], $seg); if ($el !== null) return guardar($f, limpiar($el), true); }
    return $p;
}
/* techos que marcaron los vecinos */
function refugios() { $f = dir_privado() . '/refugios.json'; $d = file_exists($f) ? json_decode(file_get_contents($f), true) : null; return is_array($d) ? ($d['l'] ?? []) : []; }
const TIPOS = ['park', 'fuel', 'mall', 'otro'];

if (PHP_SAPI === 'cli') {
    if (!in_array('--precalcular', $argv)) exit;
    $hechas = 0;
    foreach (json_decode(file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) as $ci) {
        if (!in_array($ci['pais'] ?? '', ['ar', 'br', 'uy', 'py', 'bo', 'cl', 'pe', 'ec', 'mz', 'ao'])) continue;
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Cache-Control: no-store');
    $in = entrada(); $yo = visitante();
    if (($in['acao'] ?? '') !== 'marcar') salir(['ok' => false, 'error' => 'acao'], 400);
    $la = is_numeric($in['lat'] ?? null) ? round((float)$in['lat'], 5) : null; $lo = is_numeric($in['lon'] ?? null) ? round((float)$in['lon'], 5) : null;
    $t = in_array($in['tipo'] ?? '', TIPOS, true) ? $in['tipo'] : 'otro';
    $n = trim(mb_substr(preg_replace('/\s+/', ' ', strip_tags((string)($in['n'] ?? ''))), 0, 50));
    if ($la === null || $lo === null || abs($la) > 90 || abs($lo) > 180) salir(['ok' => false, 'error' => 'coordenadas'], 400);
    $res = con_archivo('refugios.json', function ($d) use ($la, $lo, $t, $n, $yo) {
        $d['l'] = $d['l'] ?? []; $hoy = array_filter($d['l'], fn($x) => ($x['v'] ?? '') === $yo && $x['ts'] > time() - 86400);
        if (count($hoy) >= 5) return [$d, ['ok' => false, 'error' => 'tope']];
        foreach ($d['l'] as &$x) if (km($la, $lo, $x['la'], $x['lo']) < 0.04) {   // ya estaba (a menos de 40 m): suma una confirmación
            if (!in_array($yo, $x['c'] ?? [], true) && ($x['v'] ?? '') !== $yo) $x['c'][] = $yo;
            if ($n !== '' && ($x['n'] ?? '') === '') $x['n'] = $n;
            return [$d, ['ok' => true, 'ya' => true]];
        }
        unset($x);
        $d['l'][] = ['id' => bin2hex(random_bytes(5)), 't' => $t, 'n' => $n, 'la' => $la, 'lo' => $lo, 'ts' => time(), 'v' => $yo, 'c' => []];
        if (count($d['l']) > 20000) $d['l'] = array_slice($d['l'], -20000);
        return [$d, ['ok' => true]];
    });
    salir($res, $res['ok'] ? 200 : 429);
}

$lat = is_numeric($_GET['lat'] ?? null) ? (float)$_GET['lat'] : null; $lon = is_numeric($_GET['lon'] ?? null) ? (float)$_GET['lon'] : null;
if ($lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180) salir(['ok' => false, 'error' => 'coordenadas'], 400);
$l = lugares(celda($lat, $lon));
$vec = [];
foreach (refugios() as $r) if (km($lat, $lon, $r['la'], $r['lo']) < 6) $vec[] = ['t' => $r['t'], 'n' => $r['n'], 'la' => $r['la'], 'lo' => $r['lo'], 'vec' => 1 + count($r['c'] ?? [])];
if ($l === null && !$vec) { header('Cache-Control: no-store'); salir(['ok' => false, 'error' => 'osm']); }
header('Cache-Control: public, max-age=600');
$l_osm = $l !== null; $l = array_merge($vec, $l ?? []);
foreach ($l as &$x) $x['km'] = round(km($lat, $lon, $x['la'], $x['lo']), 2);
unset($x);
usort($l, fn($a, $b) => $a['km'] <=> $b['km']);
salir(['ok' => true, 'lugares' => array_slice($l, 0, 40), 'vecinos' => count($vec), 'osm' => $l_osm, 'fuente' => '© colaboradores de OpenStreetMap']);
