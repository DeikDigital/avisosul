<?php
/* Aviso Sul / Alerta Sur — historial de tormentas (base del "Historial de la temporada" y del "Informe para el seguro").
   CLI  php api/historial.php         (lo corre agentes.sh cada 10 min) guarda en datos_privados/historial/:
        - rayos_AAAA-MM-DD.json  rayos del satélite GOES-19 por celda de 0,05° (unos 5 km): [cantidad, primero, último]
                                 (cada rayo se cuenta una sola vez: se guarda la hora del último procesado)
        - dias_AAAA-MM.json      por día y ciudad: rayos a menos de 40 km (máximo en 10 min), avisos oficiales y reportes de vecinos
        - vecinos_AAAA-MM.json   copia de los reportes de vecinos (sin texto), para el informe aunque el reporte original ya se haya borrado
   GET  ?c=slug                         -> días con tormenta en esa ciudad desde el 1/12/2026 (temporada)
   GET  ?temporada=1&lat&lon            -> lo mismo para cualquier lugar (Mis lugares, GPS): por día, rayos a menos de 20 km
        (cantidad y el más cercano), avisos de la ciudad de la app más cercana si está a menos de 40 km, vecinos a menos de 15 km
   GET  ?informe=1&lat&lon&fecha=AAAA-MM-DD[&lugar=texto] -> todo lo registrado ese día cerca del punto (rayos a 5, 10 y 20 km,
        avisos, vecinos) y un código para verificar el informe (se guarda una copia en datos_privados/informes.json)
   GET  ?verificar=CODIGO               -> la copia guardada de ese informe (la aseguradora la ve en avisosul.com/verificar/)
   Fuente de los rayos: NOAA GOES-19 GLM (datos públicos). Nada de esto es un certificado oficial. */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/rayos.php';

const H_DESDE = '2026-12-01';
function h_dir() { $d = dir_privado() . '/historial'; if (!is_dir($d)) @mkdir($d, 0700, true); return $d; }
function h_leer($n) { $f = h_dir() . "/$n"; return file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : []; }
function h_guardar($n, $d) { file_put_contents(h_dir() . "/$n", json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX); }
function h_fecha($t) { return (new DateTime('@' . $t))->setTimezone(new DateTimeZone('America/Argentina/Cordoba'))->format('Y-m-d'); }
function h_km($a, $b, $c, $d) { $k = cos(deg2rad(($a + $c) / 2)); return hypot(($a - $c) * 111.2, ($b - $d) * 111.2 * $k); }
function h_raiz_datos() { $r = dirname(__DIR__); return is_dir("$r/vivo/datos") ? "$r/vivo/datos" : "$r/datos"; }
function h_ciudades() { return json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: []; }

/* ---------- registro (cron) ---------- */
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $ahora = time(); $ry = rayos_datos(); $nuevos = 0;
    $est = h_leer('estado.json'); $hasta = (int)($est['rayos_hasta'] ?? 0); $max = $hasta;
    if ($ry && $ahora - (int)($ry['ultimo'] ?? 0) <= 30 * 60) {
        $t0 = (int)($ry['t'] ?? $ahora); $porDia = [];
        foreach ($ry['rayos'] ?? [] as $r) {
            $t = $t0 - 60 * (int)$r[2]; if ($t <= $hasta) continue;
            $max = max($max, $t); $c = sprintf('%.2f,%.2f', round($r[0] * 20) / 20, round($r[1] * 20) / 20);
            $porDia[h_fecha($t)][$c][] = $t; $nuevos++;
        }
        foreach ($porDia as $f => $celdas) {
            $d = h_leer("rayos_$f.json");
            foreach ($celdas as $c => $ts) { $x = $d[$c] ?? [0, min($ts), max($ts)]; $d[$c] = [$x[0] + count($ts), min($x[1], min($ts)), max($x[2], max($ts))]; }
            h_guardar("rayos_$f.json", $d);
        }
        $est['rayos_hasta'] = $max;
    }
    // por ciudad y día
    $hoy = h_fecha($ahora); $mes = substr($hoy, 0, 7); $dias = h_leer("dias_$mes.json"); $vz = h_leer("vecinos_$mes.json");
    $vf = dir_privado() . '/vecinos.json'; $rep = file_exists($vf) ? ((json_decode((string)file_get_contents($vf), true) ?: [])['rep'] ?? []) : [];
    foreach ($rep as $x) { if (empty($x['id']) || !isset($x['lat'], $x['lon'], $x['t'])) continue;
        $vz[$x['id']] = ['tipo' => $x['tipo'] ?? '', 'tam' => $x['tam'] ?? null, 'lat' => round($x['lat'], 3), 'lon' => round($x['lon'], 3), 't' => (int)$x['t'], 'm' => $x['m'] ?? null, 'c' => count($x['c'] ?? [])]; }
    foreach (h_ciudades() as $c) {
        $s = $c['slug']; $e = $dias[$hoy][$s] ?? [];
        $info = $ry['ciudades'][$s] ?? null;
        if ($info && !empty($info['n10'])) { $e['r'] = max((int)($e['r'] ?? 0), (int)$info['n10']); $e['rkm'] = min((int)($e['rkm'] ?? 999), (int)$info['km']); }
        $a = json_decode(@file_get_contents(h_raiz_datos() . "/$s.json") ?: '{}', true) ?: [];
        foreach ($a['avisos'] ?? [] as $av) { $h = strtotime($av['hasta'] ?? '') ?: 0; $dd = strtotime($av['desde'] ?? '') ?: 0;
            if ($h <= $ahora || $dd > $ahora) continue;
            $tt = $av['titulo_es'] ?? $av['titulo_pt'] ?? ''; if ($tt === '') continue;
            $e['av'][$tt] = ['n' => $av['nivel'] ?? '', 'pt' => $av['titulo_pt'] ?? $tt, 'desde' => $av['desde'] ?? '', 'hasta' => $av['hasta'] ?? '', 'url' => $av['url'] ?? '']; }
        foreach ($vz as $id => $x) { if (h_fecha($x['t']) !== $hoy || h_km($c['lat'], $c['lon'], $x['lat'], $x['lon']) > 30) continue; $e['vz'][$id] = $x['tipo'] . ($x['tam'] ? ':' . $x['tam'] : ''); }
        if ($e) $dias[$hoy][$s] = $e;
    }
    h_guardar("dias_$mes.json", $dias); h_guardar("vecinos_$mes.json", $vz); h_guardar('estado.json', $est);
    echo "historial: $nuevos rayos nuevos, " . count($dias[$hoy] ?? []) . " ciudades con datos hoy\n";
    exit(0);
}

/* ---------- consultas ---------- */
header('Cache-Control: public, max-age=300');
if (!empty($_GET['informe'])) {
    $lat = (float)($_GET['lat'] ?? 0); $lon = (float)($_GET['lon'] ?? 0); $f = (string)($_GET['fecha'] ?? '');
    if (!preg_match('/^\d{4}-\d\d-\d\d$/', $f) || abs($lat) > 90 || abs($lon) > 180 || $f < H_DESDE) salir(['ok' => false, 'error' => 'datos'], 400);
    $r5 = [0, null, null]; $r10 = [0, null, null]; $r20 = [0, null, null];
    foreach (h_leer("rayos_$f.json") as $c => $x) { [$a, $b] = array_map('floatval', explode(',', $c)); $d = h_km($lat, $lon, $a, $b);
        foreach ([[5, &$r5], [10, &$r10], [20, &$r20]] as $q) { if ($d > $q[0]) continue; $q[1][0] += $x[0]; $q[1][1] = $q[1][1] === null ? $x[1] : min($q[1][1], $x[1]); $q[1][2] = $q[1][2] === null ? $x[2] : max($q[1][2], $x[2]); } }
    $cerca = null; $dc = 1e9; foreach (h_ciudades() as $c) { $d = h_km($lat, $lon, $c['lat'], $c['lon']); if ($d < $dc) { $dc = $d; $cerca = $c; } }
    $dia = $cerca ? (h_leer('dias_' . substr($f, 0, 7) . '.json')[$f][$cerca['slug']] ?? []) : [];
    $vec = [];
    foreach (h_leer('vecinos_' . substr($f, 0, 7) . '.json') as $id => $x) { if (h_fecha($x['t']) !== $f) continue; $d = h_km($lat, $lon, $x['lat'], $x['lon']); if ($d > 15) continue;
        $vec[] = ['tipo' => $x['tipo'], 'tam' => $x['tam'], 'km' => round($d, 1), 't' => $x['t'], 'foto' => ($x['m'] ?? null) ? $id : null, 'confirman' => $x['c']]; }
    usort($vec, fn($a, $b) => $a['t'] <=> $b['t']);
    $inf = ['fecha' => $f, 'lat' => $lat, 'lon' => $lon, 'lugar' => mb_substr(trim((string)($_GET['lugar'] ?? '')), 0, 160), 'rayos' => ['5' => $r5, '10' => $r10, '20' => $r20],
        'ciudad' => $cerca ? ['nombre' => $cerca['nombre'], 'km' => round($dc)] : null, 'avisos' => array_values(array_map(fn($k, $v) => $v + ['titulo' => $k], array_keys($dia['av'] ?? []), $dia['av'] ?? [])),
        'vecinos' => $vec, 'desde' => H_DESDE, 'fuente_rayos' => 'NOAA GOES-19 GLM'];
    // código de verificación: no se puede adivinar (clave secreta del servidor) y la copia queda guardada tal como se emitió
    $sec = dir_privado() . '/informes_clave.txt'; if (!file_exists($sec)) { file_put_contents($sec, bin2hex(random_bytes(24))); @chmod($sec, 0600); }
    $inf['generado'] = time();
    $h = strtoupper(substr(base_convert(substr(hash_hmac('sha256', json_encode($inf), trim(file_get_contents($sec))), 0, 15), 16, 36), 0, 10));
    $cod = 'AS-' . substr(str_pad($h, 10, '0', STR_PAD_LEFT), 0, 5) . '-' . substr(str_pad($h, 10, '0', STR_PAD_LEFT), 5, 5);
    con_archivo('informes.json', function ($d) use ($cod, $inf) { $d[$cod] = $inf; if (count($d) > 50000) $d = array_slice($d, -50000, null, true); return [$d, true]; });
    header('Cache-Control: no-store');
    salir(['ok' => true, 'codigo' => $cod] + $inf);
}
if (!empty($_GET['temporada'])) {
    $lat = (float)($_GET['lat'] ?? 0); $lon = (float)($_GET['lon'] ?? 0);
    if (abs($lat) > 90 || abs($lon) > 180 || ($lat == 0 && $lon == 0)) salir(['ok' => false, 'error' => 'datos'], 400);
    $out = [];
    foreach (glob(h_dir() . '/rayos_*.json') ?: [] as $p) {
        if (!preg_match('/rayos_(\d{4}-\d\d-\d\d)\.json$/', $p, $m) || $m[1] < H_DESDE) continue;
        $n = 0; $km = null;
        foreach (h_leer(basename($p)) as $c => $x) { [$a, $b] = array_map('floatval', explode(',', $c));
            if (abs($a - $lat) > 0.25) continue; $d = h_km($lat, $lon, $a, $b); if ($d > 20) continue;
            $n += $x[0]; $km = $km === null ? $d : min($km, $d); }
        if ($n) $out[$m[1]] = ['rn' => $n, 'rkm' => (int)round($km)];
    }
    $cerca = null; $dc = 1e9; foreach (h_ciudades() as $c) { $d = h_km($lat, $lon, $c['lat'], $c['lon']); if ($d < $dc) { $dc = $d; $cerca = $c; } }
    $m = new DateTime(H_DESDE); $fin = new DateTime('now');
    while ($m <= $fin) { $ym = $m->format('Y-m');
        if ($cerca && $dc <= 40) foreach (h_leer("dias_$ym.json") as $f => $cs) if (!empty($cs[$cerca['slug']]['av'])) $out[$f]['av'] = $cs[$cerca['slug']]['av'];
        foreach (h_leer("vecinos_$ym.json") as $id => $x) { if (!isset($x['lat'], $x['t']) || h_km($lat, $lon, $x['lat'], $x['lon']) > 15) continue;
            $out[h_fecha($x['t'])]['vz'][$id] = $x['tipo'] . (!empty($x['tam']) ? ':' . $x['tam'] : ''); }
        $m->modify('first day of next month'); }
    krsort($out);
    salir(['ok' => true, 'desde' => H_DESDE, 'ciudad' => ($cerca && $dc <= 40) ? ['nombre' => $cerca['nombre'], 'km' => round($dc)] : null, 'dias' => $out]);
}
if (!empty($_GET['verificar'])) {
    header('Cache-Control: no-store');
    $c = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string)$_GET['verificar']));
    $f = dir_privado() . '/informes.json'; $d = file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    if (!isset($d[$c])) salir(['ok' => false, 'error' => 'no_existe'], 404);
    salir(['ok' => true, 'codigo' => $c] + $d[$c]);
}
$s = preg_replace('/[^a-z0-9]/', '', (string)($_GET['c'] ?? ''));
if ($s === '') salir(['ok' => false], 400);
$out = []; $m = new DateTime(H_DESDE); $fin = new DateTime('now');
while ($m <= $fin) { foreach (h_leer('dias_' . $m->format('Y-m') . '.json') as $f => $cs) if (isset($cs[$s])) $out[$f] = $cs[$s]; $m->modify('first day of next month'); }
krsort($out);
salir(['ok' => true, 'desde' => H_DESDE, 'dias' => $out]);
