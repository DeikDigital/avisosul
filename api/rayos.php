<?php
/* Aviso Sul — rayos del satélite GOES-19 (NOAA, datos públicos), últimos 15 minutos sobre la zona.
   Los calcula una tarea de GitHub cada 5 minutos (agente_rayos.py) y los deja en la rama "rayos" del repositorio.
   Acá se copian al servidor como mucho una vez por minuto y se sirven a la app, la web y la sala.
   GET            -> {"ok":true,"t","ultimo","total","ciudades":{slug:{n15,n10,km}},"rayos":[[lat,lon,minutos],...]}
   GET ?c=slug    -> lo mismo, pero solo los rayos a menos de 300 km de esa ciudad */
require_once __DIR__ . '/_comun.php';
const RAYOS_URL = 'https://raw.githubusercontent.com/DeikDigital/avisosul/rayos/rayos.json';
function rayos_datos() {
    $f = dir_privado() . '/rayos.json';
    if (!file_exists($f) || filemtime($f) < time() - 60) {
        $ch = curl_init(RAYOS_URL); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => 'AvisoSul/1.0']);
        $r = curl_exec($ch); $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200; curl_close($ch);
        $j = $ok ? json_decode((string)$r, true) : null;
        if (is_array($j) && isset($j['rayos'])) { $viejo = file_exists($f) ? json_decode((string)file_get_contents($f), true) : null;
            if (!$viejo || ($j['t'] ?? 0) >= ($viejo['t'] ?? 0)) file_put_contents($f, $r, LOCK_EX); else touch($f); }
        elseif (file_exists($f)) touch($f);
    }
    return file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: null) : null;
}
if (PHP_SAPI !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'rayos.php') {
    $j = rayos_datos(); header('Cache-Control: public, max-age=60');
    if (!$j) salir(['ok' => false], 503);
    $viejo = time() - (int)($j['ultimo'] ?? 0) > 45 * 60;   // sin datos frescos: no mostrar rayos viejos como si fueran de ahora
    if ($viejo) { $j['rayos'] = []; $j['ciudades'] = (object)[]; $j['total'] = 0; }
    $s = preg_replace('/[^a-z0-9]/', '', (string)($_GET['c'] ?? ''));
    if ($s !== '' && !$viejo) {
        foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $c) if ($c['slug'] === $s) {
            $la = $c['lat']; $lo = $c['lon']; $k = cos(deg2rad($la));
            $j['rayos'] = array_values(array_filter($j['rayos'], fn($r) => hypot(($r[0] - $la) * 111, ($r[1] - $lo) * 111 * $k) <= 300));
            $j['ciudad'] = $j['ciudades'][$s] ?? null;
        }
        unset($j['ciudades']);
    }
    salir(['ok' => true, 'viejo' => $viejo] + $j);
}
