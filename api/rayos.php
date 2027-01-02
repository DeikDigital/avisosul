<?php
/* Aviso Sul — rayos del satélite GOES-19 (NOAA, datos públicos), últimos 15 minutos sobre la zona.
   Los calcula una tarea de GitHub cada 5 minutos (agente_rayos.py) y los deja en la rama "rayos" del repositorio.
   Acá se copian al servidor como mucho una vez por minuto y se sirven a la app, la web y la sala.
   GET            -> {"ok":true,"t","ultimo","total","ciudades":{slug:{n15,n10,km}},"rayos":[[lat,lon,minutos],...]}
   GET ?c=slug    -> lo mismo, pero solo los rayos a menos de 300 km de esa ciudad */
require_once __DIR__ . '/_comun.php';
const RAYOS_URL = 'https://raw.githubusercontent.com/DeikDigital/avisosul/rayos/rayos.json';
/* $zona '' = Argentina y Brasil (rayos.json); 'us' = EE.UU. y Canadá (rayos_us.json); 'za' = Sudáfrica (rayos_za.json, satélite
   europeo MTG, agente_rayos_mtg.py; necesita la clave de EUMETSAT en los secretos de GitHub). Australia no tiene: ningún satélite abierto la ve. */
function rayos_datos($zona = '') {
    $nom = in_array($zona, ['us', 'za'], true) ? "rayos_$zona.json" : 'rayos.json';
    $f = dir_privado() . '/' . $nom;
    if (!file_exists($f) || filemtime($f) < time() - 60) {
        $ch = curl_init(str_replace('rayos.json', $nom, RAYOS_URL)); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => 'AvisoSul/1.0']);
        $r = curl_exec($ch); $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200; curl_close($ch);
        $j = $ok ? json_decode((string)$r, true) : null;
        if (is_array($j) && isset($j['rayos'])) { $viejo = file_exists($f) ? json_decode((string)file_get_contents($f), true) : null;
            if (!$viejo || ($j['t'] ?? 0) >= ($viejo['t'] ?? 0)) file_put_contents($f, $r, LOCK_EX); else touch($f); }
        elseif (file_exists($f)) touch($f);
    }
    return file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: null) : null;
}
/* Las zonas juntas (para avisos push y hora de llegada): rayos y tormentas de Sudamérica, EE.UU. y Canadá, y Sudáfrica. */
function rayos_todos() {
    $a = rayos_juntar(rayos_datos(), rayos_datos('us'));
    $z = rayos_datos('za');
    return ($z && time() - (int)($z['ultimo'] ?? 0) <= 45 * 60) ? rayos_juntar($a, $z) : $a;   // Sudáfrica solo si está fresca: no atrasa el 'ultimo' de las otras
}
function rayos_juntar($a, $b) {
    if (!$a) return $b; if (!$b) return $a;
    $a['rayos'] = array_merge($a['rayos'] ?? [], $b['rayos'] ?? []); $a['tormentas'] = array_merge($a['tormentas'] ?? [], $b['tormentas'] ?? []);
    $a['ciudades'] = ($a['ciudades'] ?? []) + ($b['ciudades'] ?? []); $a['ultimo'] = min((int)($a['ultimo'] ?? 0), (int)($b['ultimo'] ?? 0)) ?: max((int)($a['ultimo'] ?? 0), (int)($b['ultimo'] ?? 0));
    return $a;
}
if (PHP_SAPI !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'rayos.php') {
    $s = preg_replace('/[^a-z0-9]/', '', (string)($_GET['c'] ?? '')); $cc = null;
    if ($s !== '') foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $c) if ($c['slug'] === $s) $cc = $c;
    $zq = preg_replace('/[^a-z]/', '', (string)($_GET['z'] ?? ''));
    $zona = $cc && in_array($cc['pais'], ['us', 'ca'], true) ? 'us' : ($cc && $cc['pais'] === 'za' ? 'za' : (in_array($zq, ['us', 'za'], true) ? $zq : ''));
    if ($cc && in_array($cc['pais'], ['au', 'gb', 'ie', 'zm', 'zw', 'mw', 'mz', 'ao'], true)) salir(['ok' => true, 'viejo' => false, 'sin_cobertura' => true, 'rayos' => [], 'total' => 0, 'ciudad' => null]);
    $j = rayos_datos($zona); header('Cache-Control: public, max-age=60');
    if (!$j) salir(['ok' => false], 503);
    $viejo = time() - (int)($j['ultimo'] ?? 0) > 45 * 60;   // sin datos frescos: no mostrar rayos viejos como si fueran de ahora
    if ($viejo) { $j['rayos'] = []; $j['ciudades'] = (object)[]; $j['total'] = 0; }
    if ($s !== '' && !$viejo) {
        foreach ($cc ? [$cc] : [] as $c) {
            $la = $c['lat']; $lo = $c['lon']; $k = cos(deg2rad($la));
            $j['rayos'] = array_values(array_filter($j['rayos'], fn($r) => hypot(($r[0] - $la) * 111, ($r[1] - $lo) * 111 * $k) <= 300));
            $j['ciudad'] = $j['ciudades'][$s] ?? null;
        }
        unset($j['ciudades']);
    }
    salir(['ok' => true, 'viejo' => $viejo] + $j);
}
