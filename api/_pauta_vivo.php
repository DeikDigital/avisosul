<?php
/* Pauta en vivo para la sala de control y /admin/ (11/12/2026, pedido de Deik).
   Antes la sala solo mostraba las campañas que había prendido el agente del servidor (meta_ads_rayos.json). Las que se
   prenden desde la rutina horaria o a mano (conector de Meta) no pasaban por ahí, así que la sala y el panel no se
   enteraban (Asunción y Belo Horizonte el 11/12). Ahora se le pregunta a Meta qué campañas están ACTIVAS de verdad.
   Y las alertas de la sala solo contaban avisos oficiales: una ciudad con granizo en vivo y rayos encima, pero sin aviso
   del INMET o del SMN, no aparecía. ciudades_fuertes() suma eso desde los rayos de GOES-19.
   Necesita leer()/escribir() (admin.php), ma_cfg()/graph() (anuncios_auto.php) y rayos_todos() (rayos.php). Solo lectura. */

const PV_CUENTA = 'act_1946856972962522';   // cuenta de anuncios de Aviso Sul (en ARS, montos en centavos)

/* Ciudades de ciudades.json por slug. */
function pv_ciudades() {
    static $c = null;
    if ($c === null) { $c = []; foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $x) $c[$x['slug']] = $x; }
    return $c;
}
function pv_km($la1, $lo1, $la2, $lo2) {
    return 6371 * 2 * asin(sqrt(pow(sin(deg2rad($la2 - $la1) / 2), 2) + cos(deg2rad($la1)) * cos(deg2rad($la2)) * pow(sin(deg2rad($lo2 - $lo1) / 2), 2)));
}
/* A qué ciudad apunta una campaña: el punto del radio del conjunto (ciudad más cercana a menos de 60 km);
   si no tiene radio, los nombres de ciudades o regiones de Meta; si no, el nombre de la campaña. */
function pv_ciudad_de($camp) {
    $C = pv_ciudades(); $slugs = []; $otros = [];
    foreach ((array)($camp['adsets']['data'] ?? []) as $as) {
        if (($as['effective_status'] ?? '') !== 'ACTIVE' && count((array)$camp['adsets']['data']) > 1) continue;
        $g = (array)($as['targeting']['geo_locations'] ?? []);
        foreach ((array)($g['custom_locations'] ?? []) as $p) {
            if (!isset($p['latitude'], $p['longitude'])) continue;
            $mejor = null; $md = 60;
            foreach ($C as $s => $c) { $d = pv_km($p['latitude'], $p['longitude'], $c['lat'], $c['lon']); if ($d < $md) { $md = $d; $mejor = $s; } }
            if ($mejor) $slugs[$mejor] = 1; else $otros[] = round($p['latitude'], 2) . ',' . round($p['longitude'], 2);
        }
        foreach (['cities', 'regions', 'countries'] as $k) foreach ((array)($g[$k] ?? []) as $x) $otros[] = is_array($x) ? ($x['name'] ?? $x['key'] ?? '') : (string)$x;
    }
    $slugs = array_keys($slugs);
    $n = $slugs ? implode(', ', array_map(fn($s) => $C[$s]['nombre'], $slugs)) : (implode(', ', array_slice(array_unique(array_filter($otros)), 0, 3)) ?: (string)($camp['name'] ?? ''));
    $p = $slugs ? $C[$slugs[0]]['pais'] : '';
    return [$slugs, $n, $p];
}
/* Registros del píxel en las acciones de Meta. */
function pv_registros($acc) {
    $r = 0;
    foreach ((array)$acc as $a) if (in_array($a['action_type'] ?? '', ['complete_registration', 'offsite_conversion.fb_pixel_complete_registration', 'omni_complete_registration'], true)) $r = max($r, (int)$a['value']);
    return $r;
}
/* Campañas ACTIVAS ahora en Meta, con gasto, tope, clics y registros de hoy. Se consulta como mucho cada 3 minutos.
   Devuelve ['t' => cuándo se preguntó, 'lista' => [...], 'error' => si Meta falló (se deja la última lista buena)]. */
function meta_campanas_activas($forzar = false) {
    $g = leer('sala_meta_camp.json'); $ahora = time();
    if (!$forzar && (int)($g['t'] ?? 0) > $ahora - 180) return $g;
    $mc = ma_cfg();
    if (empty($mc['token'])) return ['t' => $ahora, 'lista' => [], 'error' => 'sin token de Meta en /admin/'];
    try {
        $r = graph($mc, 'GET', PV_CUENTA . '/campaigns', [
            'fields' => 'id,name,effective_status,daily_budget,lifetime_budget,adsets.limit(25){id,name,effective_status,daily_budget,targeting},insights.date_preset(today){spend,clicks,inline_link_clicks,actions}',
            'effective_status' => json_encode(['ACTIVE']), 'limit' => 50]);
    } catch (Throwable $x) {
        $g['error'] = mb_substr($x->getMessage(), 0, 160); $g['t'] = $ahora; escribir('sala_meta_camp.json', $g); return $g;
    }
    $desde = (array)($g['desde'] ?? []); $nuevo = []; $lista = [];
    foreach ((array)($r['data'] ?? []) as $c) {
        if (($c['effective_status'] ?? '') !== 'ACTIVE') continue;
        [$slugs, $n, $p] = pv_ciudad_de($c);
        $tope = (int)($c['daily_budget'] ?? 0);
        if (!$tope) foreach ((array)($c['adsets']['data'] ?? []) as $as) if (($as['effective_status'] ?? '') === 'ACTIVE') $tope += (int)($as['daily_budget'] ?? 0);
        $i = (array)($c['insights']['data'][0] ?? []);
        $nuevo[$c['id']] = (int)($desde[$c['id']] ?? $ahora);   // primera vez que la vimos prendida (aproximado, cada 3 min)
        $lista[] = ['id' => (string)$c['id'], 'campana' => (string)($c['name'] ?? ''), 'n' => $n, 's' => $slugs, 'p' => $p,
                    'gasto' => round((float)($i['spend'] ?? 0), 2), 'tope' => $tope / 100, 'clics' => (int)($i['inline_link_clicks'] ?? $i['clicks'] ?? 0),
                    'reg' => pv_registros($i['actions'] ?? []), 'desde' => $nuevo[$c['id']]];
    }
    usort($lista, fn($a, $b) => $b['gasto'] <=> $a['gasto']);
    $g = ['t' => $ahora, 'lista' => $lista, 'desde' => $nuevo];
    escribir('sala_meta_camp.json', $g);
    return $g;
}
/* Ciudades con granizo en vivo o rayos fuertes encima ahora (GOES-19), con o sin aviso oficial.
   n (nivel): 3 = granizo en vivo fuerte (gv 3) con rayos a menos de 30 km; 2 = granizo en vivo gv 2 con rayos cerca,
   5 o más rayos en 10 min a menos de 15 km, o una celda con granizo (gr >= 2) que llega en menos de 90 min.
   El granizo marcado sin rayos a menos de 30 km no cuenta (11/12: Asunción quedaba marcada sin tormenta encima). */
function ciudades_fuertes($campanas = []) {
    $C = pv_ciudades(); $out = [];
    $ry = function_exists('rayos_todos') ? rayos_todos() : null;
    if (!$ry || time() - (int)($ry['ultimo'] ?? 0) > 45 * 60) return [];
    $con = []; foreach ($campanas as $k) foreach ((array)$k['s'] as $s) $con[$s][] = $k['campana'];
    foreach ((array)($ry['ciudades'] ?? []) as $s => $y) {
        if (!isset($C[$s])) continue;
        $km = isset($y['km']) ? (float)$y['km'] : null; $n10 = (int)($y['n10'] ?? 0); $gv = (int)($y['gv']['n'] ?? 0); $ll = $y['llega'] ?? null;
        $cerca = $km !== null && $km <= 30 && (int)($y['n15'] ?? 0) > 0;
        $n = 0; $por = [];
        if ($gv >= 2 && $cerca) { $n = $gv >= 3 ? 3 : 2; $por[] = 'granizo en vivo (nivel ' . $gv . ')'; }
        if ($n10 >= 5 && $km !== null && $km <= 15) { $n = max($n, 2); $por[] = $n10 . ' rayos en 10 min a ' . round($km) . ' km'; }
        elseif ($cerca && $n) $por[] = 'rayos a ' . round($km) . ' km';
        if ($ll && (int)($ll['gr'] ?? 0) >= 2 && (int)($ll['min'] ?? 999) <= 90) { $n = max($n, 2); $por[] = 'celda con granizo llega en ~' . (int)$ll['min'] . ' min'; }
        if (!$n) continue;
        $out[] = ['s' => $s, 'n' => $C[$s]['nombre'], 'p' => $C[$s]['pais'], 'niv' => $n, 'por' => implode(' · ', $por), 'km' => $km, 'gv' => $gv,
                  'camp' => array_values(array_unique($con[$s] ?? []))];
    }
    usort($out, fn($a, $b) => ($b['niv'] <=> $a['niv']) ?: (($a['km'] ?? 99) <=> ($b['km'] ?? 99)));
    return $out;
}
