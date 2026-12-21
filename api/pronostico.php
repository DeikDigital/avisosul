<?php
/* Aviso Sul / Alerta Sur — pronóstico propio de granizo, lluvia y viento (4 modelos: ECMWF IFS, ECMWF AIFS, NOAA GFS y DWD ICON).
   Lo calcula agente_pronostico.py en GitHub Actions y lo deja en la rama "pronostico-datos"; acá se copia como mucho
   cada 10 minutos y se sirve recortado.
   GET ?c=slug          -> {"ok","t","corridas","pasos":[epoch…],"g","i","a","f","n" (nivel 0-3 por paso: combinado, IFS, AIFS, GFS, ICON; "-" = sin dato),
                            "mm":[mm cada 3 h…],"vk":[ráfaga km/h…]}
   GET ?lat=..&lon=..   -> lo mismo pero solo "g" (combinado) de la grilla de 1° más cercana (Argentina y Brasil) */
require_once __DIR__ . '/_comun.php';
const PRONOSTICO_URL = 'https://raw.githubusercontent.com/DeikDigital/avisosul/pronostico-datos/pronostico.json';
function pronostico_datos() {
    $f = dir_privado() . '/pronostico.json';
    if (!file_exists($f) || filemtime($f) < time() - 600) {
        $ch = curl_init(PRONOSTICO_URL); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'AvisoSul/1.0']);
        $r = curl_exec($ch); $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200; curl_close($ch);
        $j = $ok ? json_decode((string)$r, true) : null;
        if (is_array($j) && isset($j['pasos'])) file_put_contents($f, $r, LOCK_EX); elseif (file_exists($f)) touch($f);
    }
    return file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: null) : null;
}
if (PHP_SAPI !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'pronostico.php') {
    header('Cache-Control: public, max-age=600');
    $p = pronostico_datos(); if (!$p) salir(['ok' => false], 503);
    $base = ['ok' => true, 't' => $p['t'], 'corridas' => $p['corridas'], 'fuentes' => $p['fuentes'] ?? '', 'pasos' => $p['pasos']];
    $s = preg_replace('/[^a-z0-9]/', '', (string)($_GET['c'] ?? ''));
    if ($s !== '') { if (!isset($p['ciudades'][$s])) salir(['ok' => false, 'error' => 'ciudad'], 404); salir($base + $p['ciudades'][$s]); }
    if (isset($_GET['lat'], $_GET['lon'])) {
        $g = $p['grilla']; $i = (int)round(((float)$_GET['lat'] - $g['lat0']) / $g['d']); $j = (int)round(((float)$_GET['lon'] - $g['lon0']) / $g['d']);
        if ($i < 0 || $j < 0 || $i >= $g['nlat'] || $j >= $g['nlon']) salir(['ok' => false, 'error' => 'fuera'], 404);
        $k = $i * $g['nlon'] + $j; salir($base + ['g' => implode('', array_map(fn($f) => $f[$k], $g['g']))]);
    }
    salir(['ok' => false], 400);
}
