<?php
/* Aviso Sul / Alerta Sur — datos compactos para el widget de la pantalla de inicio de Android.
   GET ?c=slug            -> la ciudad pedida
   GET ?lat=..&lon=..     -> la ciudad de la app más cercana (con su distancia)
   GET ?lista=1           -> todas las ciudades (para elegir en el widget)
   Respuesta: {"ok","slug","nombre","lang","temp","ico","code","desc","max","min","riesgo":{"f","n","txt"},"granizo":0-3,
               "aviso":{"titulo","nivel","hasta"}|null,"rayos":{"n10","km","llega_min"}|null,"t"} */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/rayos.php';
require_once __DIR__ . '/pronostico.php';
header('Cache-Control: public, max-age=300');
header('Access-Control-Allow-Origin: *');

function w_raiz() { $r = dirname(__DIR__); return is_dir("$r/vivo/datos") ? "$r/vivo/datos" : "$r/datos"; }
$ciu = json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [];
if (!empty($_GET['lista'])) salir(['ok' => true, 'ciudades' => array_values(array_map(fn($c) => ['slug' => $c['slug'], 'nombre' => $c['nombre'], 'pais' => $c['pais']], array_filter($ciu, fn($c) => in_array($c['pais'], ['ar', 'br'], true))))]);

$s = preg_replace('/[^a-z0-9]/', '', (string)($_GET['c'] ?? '')); $C = null; $dist = null;
if ($s !== '') foreach ($ciu as $c) if ($c['slug'] === $s) $C = $c;
if (!$C && isset($_GET['lat'], $_GET['lon'])) {
    $la = (float)$_GET['lat']; $lo = (float)$_GET['lon']; $dm = 1e9;
    foreach ($ciu as $c) { $k = cos(deg2rad($la)); $d = hypot(($c['lat'] - $la) * 111, ($c['lon'] - $lo) * 111 * $k); if ($d < $dm) { $dm = $d; $C = $c; } }
    $dist = round($dm);
}
if (!$C) salir(['ok' => false, 'error' => 'ciudad'], 404);
$es = ($_GET['lang'] ?? $C['lang'] ?? 'pt') === 'es';
$slug = $C['slug'];
$t = json_decode(@file_get_contents(w_raiz() . "/{$slug}_tiempo.json") ?: '{}', true) ?: [];
$a = json_decode(@file_get_contents(w_raiz() . "/{$slug}.json") ?: '{}', true) ?: [];
$ahora = time();
$fresco = fn($iso, $min) => ($x = strtotime($iso ?? '')) && $ahora - $x < $min * 60;
$out = ['ok' => true, 'slug' => $slug, 'nombre' => $C['nombre'], 'pais' => $C['pais'], 'lang' => $es ? 'es' : 'pt', 'dist_km' => $dist, 't' => $ahora];
if ($fresco($t['actualizado'] ?? '', 120)) {
    $out['temp'] = $t['temp'] ?? null; $out['ico'] = $t['ahora']['ico'] ?? ''; $out['code'] = $t['ahora']['code'] ?? ''; $out['desc'] = $t['ahora'][$es ? 'es' : 'pt'] ?? '';
    $hoy = (new DateTime('now', new DateTimeZone('America/Argentina/Cordoba')))->format('Y-m-d');
    foreach ($t['dias'] ?? [] as $d) if (($d['f'] ?? '') === $hoy) { $out['max'] = $d['mx'] ?? null; $out['min'] = $d['mn'] ?? null; }
}
// aviso oficial vigente o próximo (12 h), el de mayor nivel
$NV = ['rojo' => 3, 'naranja' => 2, 'amarillo' => 1, '' => 1]; $mejor = null;
foreach ($a['avisos'] ?? [] as $x) {
    $h = strtotime($x['hasta'] ?? '') ?: 0; $d = strtotime($x['desde'] ?? '') ?: 0;
    if ($h && $h <= $ahora) continue; if ($d > $ahora + 12 * 3600) continue;
    if (!$mejor || ($NV[$x['nivel'] ?? ''] ?? 1) > ($NV[$mejor['nivel'] ?? ''] ?? 1)) $mejor = $x;
}
$out['aviso'] = $mejor ? ['titulo' => $es ? ($mejor['titulo_es'] ?? '') : ($mejor['titulo_pt'] ?? ''), 'nivel' => $mejor['nivel'] ?? '',
    'desde' => $mejor['desde'] ?? '', 'hasta' => $mejor['hasta'] ?? ''] : null;
// rayos
$ry = rayos_datos(); $out['rayos'] = null; $gv = null;
if ($ry && $ahora - (int)($ry['ultimo'] ?? 0) < 30 * 60 && !empty($ry['ciudades'][$slug])) {
    $r = $ry['ciudades'][$slug]; $out['rayos'] = ['n10' => $r['n10'] ?? 0, 'km' => $r['km'] ?? null, 'llega_min' => $r['llega']['min'] ?? null];
    $gv = $r['gv']['n'] ?? null;
}
// granizo hoy: pronóstico propio (3 modelos) + en vivo
$g = 0; $p = pronostico_datos();
if ($p && isset($p['ciudades'][$slug])) {
    $fin = (new DateTime('tomorrow', new DateTimeZone('America/Argentina/Cordoba')))->getTimestamp();
    foreach ($p['pasos'] as $i => $ts) if ($ts >= $ahora - 5400 && $ts < $fin) $g = max($g, (int)($p['ciudades'][$slug]['g'][$i] ?? 0));
}
if ($gv) $g = max($g, (int)$gv);
if ($mejor && preg_match('/granizo/iu', ($mejor['titulo_es'] ?? '') . ($mejor['titulo_pt'] ?? ''))) $g = max($g, $NV[$mejor['nivel'] ?? ''] ?? 1);
$out['granizo'] = $g;
// riesgo principal (texto corto)
$NOM = $es ? ['granizo' => 'Granizo', 'tormenta' => 'Tormenta', 'viento' => 'Viento', 'lluvia' => 'Lluvia'] : ['granizo' => 'Granizo', 'tormenta' => 'Tempestade', 'viento' => 'Vento', 'lluvia' => 'Chuva'];
$NIV = $es ? ['Sin riesgo', 'Moderado', 'Alto', 'Extremo'] : ['Sem risco', 'Moderado', 'Alto', 'Extremo'];
$f = null; $n = 0;
if ($mejor) { $tt = mb_strtolower(($mejor['titulo_es'] ?? '') . ' ' . ($mejor['titulo_pt'] ?? ''));
    $f = str_contains($tt, 'granizo') ? 'granizo' : (preg_match('/tormenta|tempestade|raio|rayo/u', $tt) ? 'tormenta' : (preg_match('/vient|vent|vendaval/u', $tt) ? 'viento' : (preg_match('/lluv|chuv/u', $tt) ? 'lluvia' : null)));
    $n = $NV[$mejor['nivel'] ?? ''] ?? 1; }
if ($g > $n) { $f = 'granizo'; $n = $g; }
if (!$f && $out['rayos'] && ($out['rayos']['n10'] ?? 0) >= 5) { $f = 'tormenta'; $n = 1; }
$out['riesgo'] = ['f' => $f, 'n' => $n, 'txt' => $f ? $NOM[$f] . ' · ' . $NIV[$n] : $NIV[0]];
salir($out);
