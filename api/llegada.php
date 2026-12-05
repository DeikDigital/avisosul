<?php
/* Aviso Sul / Alerta Sur — hora estimada en que la tormenta llega a un lugar cualquiera (Premium: Mis lugares, GPS).
   Usa las tormentas que arma agente_rayos.py con los rayos del satélite GOES-19 (NOAA): centro, radio y movimiento
   (dlat/dlon en grados por hora). Mismo criterio que llegada() de agente_rayos.py, que lo hace para las ciudades de la app.
   GET ?lat&lon            -> {"ok":true,"llega":null|{...}}
   GET ?p=lat,lon;lat,lon  -> {"ok":true,"llega":[null|{...}, ...]}   (hasta 11 puntos: los 10 lugares de Premium y el GPS)
   {...} = {"min","km","vel","hacia","ya"?,"gr"?}: "ya" = la tormenta ya está encima. "min" redondeado a 5 minutos.
   Es una estimación, nunca una certeza: las tormentas cambian de rumbo, crecen o se disipan. La app lo dice siempre. */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/rayos.php';

const LL_DIRS = ['N' => 0, 'NE' => 45, 'E' => 90, 'SE' => 135, 'S' => 180, 'SO' => 225, 'O' => 270, 'NO' => 315];
function ll_km($a1, $o1, $a2, $o2) { $p = M_PI / 180; return 6371 * hypot(($o2 - $o1) * $p * cos(($a1 + $a2) / 2 * $p), ($a2 - $a1) * $p); }

function ll_estimar($lat, $lon, $tormentas) {
    $mejor = null;
    foreach ($tormentas as $t) {
        $d0 = ll_km($lat, $lon, $t['lat'], $t['lon']); $rad = (float)($t['radio'] ?? 10);
        if ($d0 > 250) continue;
        if ($d0 <= max(15, $rad) && ($t['n10'] ?? 0) >= 5) {   // ya está encima
            $x = ['min' => 0, 'km' => (int)round($d0), 'ya' => true, 'vel' => $t['vel'] ?? null, 'hacia' => $t['hacia'] ?? null];
            if (isset($t['gr'])) $x['gr'] = $t['gr'];
            return $x;
        }
        if (!isset($t['vel']) || $rad > 60) continue;           // sin movimiento claro, o un sistema muy grande
        $p = cos(deg2rad($lat));
        if (isset($t['dlat'], $t['dlon'])) { $vx = $t['dlon'] * 111 * $p; $vy = $t['dlat'] * 111; }
        else { $a = deg2rad(LL_DIRS[$t['hacia'] ?? 'N'] ?? 0); $vx = $t['vel'] * sin($a); $vy = $t['vel'] * cos($a); }   // datos sin dlat/dlon: rumbo en 8 direcciones
        $v2 = $vx * $vx + $vy * $vy; if ($v2 <= 0) continue;
        $rx = ($lon - $t['lon']) * 111 * $p; $ry = ($lat - $t['lat']) * 111;
        $tc = ($rx * $vx + $ry * $vy) / $v2;                    // horas hasta el punto de mayor acercamiento
        if ($tc <= 0 || $tc > 2) continue;
        $dmin = hypot($rx - $vx * $tc, $ry - $vy * $tc);
        if ($dmin > 25 + $rad * .5) continue;
        $borde = max(0.0, $tc - $rad / $t['vel']);              // el frente llega antes que el centro
        $x = ['min' => (int)(round($borde * 60 / 5) * 5), 'km' => (int)round($d0), 'vel' => $t['vel'], 'hacia' => $t['hacia'] ?? null];
        if (isset($t['gr'])) $x['gr'] = $t['gr'];
        if (!$mejor || $x['min'] < $mejor['min']) $mejor = $x;
    }
    return $mejor;
}

if (PHP_SAPI !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'llegada.php') {
    header('Cache-Control: public, max-age=120');
    $multi = isset($_GET['p']);
    $ps = $multi ? explode(';', (string)$_GET['p']) : [($_GET['lat'] ?? '') . ',' . ($_GET['lon'] ?? '')];
    $ry = rayos_datos(); $fresco = $ry && time() - (int)($ry['ultimo'] ?? 0) <= 45 * 60;
    $out = [];
    foreach (array_slice($ps, 0, 11) as $q) {
        $x = array_map('floatval', explode(',', $q . ','));
        if (abs($x[0]) > 90 || abs($x[1]) > 180 || ($x[0] == 0 && $x[1] == 0)) { $out[] = null; continue; }
        $out[] = $fresco ? ll_estimar($x[0], $x[1], $ry['tormentas'] ?? []) : null;
    }
    salir(['ok' => true, 'sin_datos' => !$fresco, 'llega' => $multi ? $out : $out[0]]);
}
