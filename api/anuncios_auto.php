<?php
/* Aviso Sul / Alerta Sur — anuncios de Meta que se prenden solo donde hay temporal.
   Lo corre agentes.sh cada 10 minutos:  php ../api/anuncios_auto.php
   Lee los avisos oficiales que ya bajan los agentes (vivo/datos/<ciudad>.json) y, por país:
     - si alguna ciudad tiene un aviso de granizo, lluvia, viento o tormenta del nivel pedido (vigente o que empieza
       en las próximas horas), pone el conjunto de anuncios de ese país con esas ciudades (radio en km) y ACTIVO;
     - si no hay ninguno, o pasó la fecha de corte, lo PAUSA.
   Solo llama a Meta cuando cambia algo. En modo prueba no toca Meta: solo anota lo que haría.
   Configuración (datos_privados/meta_ads.json, se carga desde /admin/):
     token, api ("v23.0"), prueba (true), hasta ("2026-12-14"), radio_km (40), horas_antes (6),
     paises: {br: {adset, niveles:[naranja,rojo]}, ar: {adset, niveles:[amarillo,naranja,rojo]}}
   El token nunca se muestra ni se escribe en el registro.

   MODO "rayos" (regla de Deik del 2/12, es el modo por defecto desde el 4/12): cada campaña tiene un grupo de ciudades.
   Se PRENDE cuando hay 5 o más rayos de los últimos 10 minutos a menos de 10 km de alguna ciudad del grupo (satélite
   GOES-19, api/rayos.php) y se PAUSA cuando pasan 2 pasadas seguidas (unos 20 min) sin rayos a menos de 30 km.
   Con modo "rayos" no se usan los avisos oficiales para prender. En modo prueba solo anota lo que haría.

   PRONÓSTICO (Australia, Hail Ahead, 5/12): con el modo "rayos" también corren los grupos de 'pronostico', que se prenden
   por tormenta eléctrica en el pronóstico de MET Norway (el satélite GOES no ve Australia). Un grupo sin campaña en Meta
   solo deja la PROPUESTA en el registro para que Deik la apruebe. Entre rayos y pronóstico, como máximo 'max_prendidas'
   campañas prendidas a la vez (las propuestas no cuentan); las que no entran quedan EN ESPERA. */
require_once __DIR__ . '/_comun.php';

const EVENTOS = '/(granizo|tempestade|tormenta|chuva|lluvia|precipita|vendaval|viento|vento|rajada|raio|rayo|el[eé]ctric|tornado)/iu';

function ma_cfg() {
    $f = dir_privado() . '/meta_ads.json';
    $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    return array_replace_recursive([
        'token' => '', 'api' => 'v23.0', 'prueba' => true, 'hasta' => '2026-12-14', 'radio_km' => 40, 'horas_antes' => 6,
        'paises' => ['br' => ['adset' => '', 'niveles' => ['naranja', 'rojo']],
                     'ar' => ['adset' => '', 'niveles' => ['', 'amarillo', 'naranja', 'rojo']]],   // '' = aviso a muy corto plazo del SMN (no trae color)
        // Reportes de vecinos: 2 o más personas distintas a menos de 'km' en las últimas 'horas' prenden la ciudad;
        // con reportes en los últimos 'dias_hubo' días (aunque hoy no haya) también entra, como zona caliente.
        'vecinos' => ['ar' => ['activo' => true, 'km' => 30, 'horas' => 6, 'min' => 2, 'dias_hubo' => 3],
                      'br' => ['activo' => false, 'km' => 30, 'horas' => 6, 'min' => 2, 'dias_hubo' => 0]],
        'radio_sierras_km' => 45,
        'modo' => 'rayos',
        'rayos' => ['min' => 5, 'km' => 10, 'apagar_km' => 30, 'pasadas_off' => 2, 'grupos' => [
            ['nombre' => 'Curitiba', 'campana' => '120250757646370513', 'ciudades' => ['curitiba']],
            ['nombre' => 'São Paulo', 'campana' => '120250752620810513', 'ciudades' => ['saopaulo']],
            ['nombre' => 'NEA', 'campana' => '120250761752170513', 'ciudades' => ['resistencia', 'corrientes', 'formosa', 'posadas']],
            ['nombre' => 'General', 'campana' => '120250676133890513', 'ciudades' => ['cordoba', 'carlospaz', 'vgbelgrano', 'altagracia', 'minaclavero', 'jesusmaria',
                'portoalegre', 'foz', 'chapeco', 'florianopolis', 'londrina', 'pontagrossa', 'guarapuava', 'franciscobeltrao', 'umuarama', 'campomourao',
                'jacarezinho', 'uniaodavitoria', 'joinville', 'blumenau', 'lages', 'criciuma', 'passofundo', 'caxiasdosul', 'santamaria', 'santacruzdosul',
                'uruguaiana', 'pelotas']],
        ]],
        // Uruguay, Paraguay y Bolivia (7/12/2026, Alerta Sur con Premium gratis por tiempo limitado): mismos rayos de GOES-19 y la
        // misma regla que 'rayos'. Van en una clave aparte para que meta_ads.json del servidor (que puede traer sus propios
        // 'rayos.grupos') no se mezcle con estos por índice. Sin 'campana' = no existe en Meta todavía: solo anota la propuesta.
        // Decisión de Deik (7/12): donde no hay alertas oficiales automáticas (Paraguay y Bolivia), 50 o más rayos a menos de
        // 'km' en 10 min cuentan como alerta naranja ('min' del grupo). Uruguay usa las advertencias del INUMET (agente_inumet.py).
        'rayos_extra' => ['grupos' => [
            // Montevideo no se prende por rayos ('min' imposible): se prende con alerta naranja o roja del INUMET (rutina horaria).
            ['nombre' => 'UY Montevideo', 'campana' => '120250837968020513', 'min' => 100000, 'ciudades' => ['montevideo', 'colonia', 'maldonado']],
            ['nombre' => 'UY Norte y litoral', 'campana' => '', 'ciudades' => ['salto', 'paysandu', 'rivera', 'tacuarembo']],
            ['nombre' => 'PY Asunción', 'campana' => '120250837968050513', 'min' => 50, 'ciudades' => ['asuncion', 'villarrica', 'coroneloviedo']],
            ['nombre' => 'PY Este y sur', 'campana' => '', 'min' => 50, 'ciudades' => ['ciudaddeleste', 'encarnacion']],
            ['nombre' => 'PY Norte', 'campana' => '', 'min' => 50, 'ciudades' => ['concepcionpy', 'pedrojuan']],
            ['nombre' => 'BO Santa Cruz', 'campana' => '120250837968070513', 'min' => 50, 'ciudades' => ['santacruz', 'montero', 'trinidad']],
            ['nombre' => 'BO Valles y altiplano', 'campana' => '', 'min' => 50, 'ciudades' => ['cochabamba', 'lapaz', 'elalto', 'sucre', 'tarija']],
        ]],
        'max_prendidas' => 2,      // regla de Deik (4/12): como máximo 2 campañas prendidas a la vez, sumando rayos y pronóstico
        // Australia (Hail Ahead, decisión de Deik del 5/12): no hay rayos del satélite (GOES no la ve), así que se prende por
        // pronóstico: tormenta eléctrica en el pronóstico de MET Norway (datos/<ciudad>_tiempo.json, campo "tormenta")
        // en las próximas 'horas' horas en alguna ciudad del grupo; se pausa tras 'pasadas_off' pasadas sin tormenta en las
        // próximas 'apagar_horas'. Grupo sin 'campana' = todavía no existe en Meta: solo se anota la propuesta para Deik.
        'pronostico' => ['horas' => 2, 'apagar_horas' => 3, 'pasadas_off' => 2, 'vigencia_min' => 90, 'grupos' => [
            ['nombre' => 'AU Queensland norte', 'campana' => '', 'ciudades' => ['cairns', 'townsville', 'mackay']],
            ['nombre' => 'AU Queensland sur', 'campana' => '', 'ciudades' => ['brisbane', 'goldcoast', 'sunshinecoast', 'toowoomba', 'rockhampton', 'bundaberg']],
            ['nombre' => 'AU Nueva Gales del Sur', 'campana' => '', 'ciudades' => ['sydney', 'newcastle', 'wollongong', 'canberra', 'dubbo', 'tamworth', 'wagga', 'albury']],
            ['nombre' => 'AU Darwin', 'campana' => '', 'ciudades' => ['darwin']],
            ['nombre' => 'AU Sur y Oeste', 'campana' => '', 'ciudades' => ['melbourne', 'geelong', 'ballarat', 'bendigo', 'adelaide', 'hobart', 'perth']],
        ]],
    ], $c);
}
function cg_reglas_activas() { $f = dir_privado() . '/meta_ads.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; return ($c['reglas']['activo'] ?? true) !== false; }
function ma_guardar($c) { $f = dir_privado() . '/meta_ads.json'; file_put_contents($f, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); @chmod($f, 0600); }
function ma_log($linea) {
    con_archivo('meta_ads_log.json', function ($d) use ($linea) {
        $d[] = ['t' => date('c'), 'm' => $linea];
        return [array_slice($d, -200), true];
    });
}

/* Reportes de vecinos cerca de una ciudad: [recientes (personas distintas), hubo en los últimos días]. */
function vecinos_cerca($c, $v) {
    static $rep = null;
    if ($rep === null) { $f = dir_privado() . '/vecinos.json'; $rep = file_exists($f) ? ((json_decode(file_get_contents($f), true) ?: [])['rep'] ?? []) : []; }
    $quien = []; $hubo = false; $ahora = time();
    foreach ($rep as $x) {
        if (!isset($x['lat'], $x['lon'], $x['t']) || ($x['tipo'] ?? '') === 'chuva') continue;   // "llueve" no es temporal
        $km = 6371 * 2 * asin(sqrt(pow(sin(deg2rad($x['lat'] - $c['lat']) / 2), 2) + cos(deg2rad($c['lat'])) * cos(deg2rad($x['lat'])) * pow(sin(deg2rad($x['lon'] - $c['lon']) / 2), 2)));
        if ($km > (float)$v['km']) continue;
        if ($x['t'] >= $ahora - 3600 * (float)$v['horas']) { $quien[$x['v'] ?? $x['id'] ?? uniqid()] = 1; foreach (($x['c'] ?? []) as $k => $_) $quien[is_string($k) ? $k : (string)$_] = 1; }
        if ((float)$v['dias_hubo'] > 0 && $x['t'] >= $ahora - 86400 * (float)$v['dias_hubo']) $hubo = true;
    }
    return [count($quien), $hubo];
}

/* Ciudades de cada país con un aviso que corresponde, con el motivo. */
function ciudades_con_temporal($cfg) {
    $raiz = dirname(__DIR__);
    $dd = is_dir("$raiz/vivo/datos") ? "$raiz/vivo/datos" : "$raiz/datos";
    $ciudades = json_decode(@file_get_contents("$raiz/ciudades.json") ?: '[]', true) ?: [];
    $out = ['br' => [], 'ar' => []];
    $ahora = time(); $antes = $ahora + 3600 * (float)$cfg['horas_antes'];
    foreach ($ciudades as $c) {
        $p = $c['pais'] ?? ''; if (!isset($out[$p])) continue;
        $niv = $cfg['paises'][$p]['niveles'] ?? ['naranja', 'rojo'];
        $a = json_decode(@file_get_contents("$dd/{$c['slug']}.json") ?: '', true) ?: [];
        foreach (($a['avisos'] ?? []) as $x) {
            $h = strtotime($x['hasta'] ?? '') ?: 0; $d = strtotime($x['desde'] ?? '') ?: 0;
            if ($h <= $ahora || $d > $antes) continue;                          // vencido o todavía lejos
            if (!in_array($x['nivel'] ?? '', $niv, true)) continue;
            if (!preg_match(EVENTOS, ($x['titulo_pt'] ?? '') . ' ' . ($x['titulo_es'] ?? ''))) continue;   // ni calor, ni helada, ni humedad
            $out[$p][$c['slug']] = ['slug' => $c['slug'], 'nombre' => $c['nombre'], 'lat' => $c['lat'], 'lon' => $c['lon'], 'sierras' => !empty($c['sierras']),
                                    'aviso' => $x['titulo_es'] ?? $x['titulo_pt'] ?? '', 'hasta' => $x['hasta'] ?? ''];
            break;
        }
        $v = $cfg['vecinos'][$p] ?? ['activo' => false];
        if (!isset($out[$p][$c['slug']]) && !empty($v['activo'])) {
            [$n, $hubo] = vecinos_cerca($c, $v);
            if ($n >= (int)$v['min'] || $hubo)
                $out[$p][$c['slug']] = ['slug' => $c['slug'], 'nombre' => $c['nombre'], 'lat' => $c['lat'], 'lon' => $c['lon'], 'sierras' => !empty($c['sierras']),
                                        'aviso' => $n >= (int)$v['min'] ? "$n vecinos reportan temporal" : 'hubo reportes de vecinos estos días', 'hasta' => ''];
        }
    }
    return $out;
}

function graph($cfg, $metodo, $ruta, $params = []) {
    $url = 'https://graph.facebook.com/' . $cfg['api'] . '/' . ltrim($ruta, '/');
    $params['access_token'] = $cfg['token'];
    $ch = curl_init();
    if ($metodo === 'GET') curl_setopt($ch, CURLOPT_URL, $url . '?' . http_build_query($params));
    else { curl_setopt($ch, CURLOPT_URL, $url); curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params)); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode((string)$r, true) ?: [];
    if ($code >= 400 || isset($j['error'])) throw new Exception(($j['error']['message'] ?? "HTTP $code") . (isset($j['error']['error_user_msg']) ? ' — ' . $j['error']['error_user_msg'] : ''));
    return $j;
}

/* Lo que debería estar haciendo cada conjunto de anuncios ahora. */
function plan($cfg) {
    $vence = strtotime($cfg['hasta'] . ' 00:00:00 America/Argentina/Cordoba');
    $temp = ciudades_con_temporal($cfg); $plan = [];
    foreach (['br', 'ar'] as $p) {
        $ciu = array_values($temp[$p]);
        $activo = $ciu && time() < $vence;
        $plan[$p] = ['adset' => $cfg['paises'][$p]['adset'] ?? '', 'activo' => $activo, 'ciudades' => $activo ? $ciu : [],
                     'motivo' => time() >= $vence ? 'pasó la fecha de corte' : ($ciu ? count($ciu) . ' ciudad(es) con aviso' : 'sin avisos')];
    }
    return $plan;
}

function aplicar($cfg) {
    $plan = plan($cfg);
    $estado_f = 'meta_ads_estado.json';
    $antes = con_archivo($estado_f, fn($d) => [$d, $d]);
    $nuevo = $antes; $hechos = [];
    foreach ($plan as $p => $x) {
        $firma = $x['activo'] ? 'on:' . implode(',', array_column($x['ciudades'], 'slug')) : 'off';
        if (($antes[$p] ?? '') === $firma) continue;                            // sin cambios: no se llama a Meta
        $txt = strtoupper($p) . ': ' . ($x['activo'] ? 'ACTIVAR en ' . implode(', ', array_column($x['ciudades'], 'nombre')) : 'PAUSAR') . ' (' . $x['motivo'] . ')';
        if ($cfg['prueba'] || !$cfg['token'] || !$x['adset']) {
            $hechos[] = '[prueba] ' . $txt; $nuevo[$p] = $firma; continue;
        }
        try {
            if ($x['activo']) {
                $t = graph($cfg, 'GET', $x['adset'], ['fields' => 'targeting'])['targeting'] ?? [];
                $t['geo_locations'] = ['custom_locations' => array_map(fn($c) => ['latitude' => $c['lat'], 'longitude' => $c['lon'],
                    'radius' => (int)(!empty($c['sierras']) ? $cfg['radio_sierras_km'] : $cfg['radio_km']), 'distance_unit' => 'kilometer'], $x['ciudades']), 'location_types' => ['home', 'recent']];
                graph($cfg, 'POST', $x['adset'], ['targeting' => json_encode($t), 'status' => 'ACTIVE']);
            } else {
                graph($cfg, 'POST', $x['adset'], ['status' => 'PAUSED']);
            }
            $hechos[] = $txt; $nuevo[$p] = $firma;
        } catch (Exception $e) {
            $hechos[] = 'ERROR ' . $txt . ': ' . $e->getMessage();               // se reintenta en la próxima pasada
        }
    }
    con_archivo($estado_f, fn($d) => [$nuevo, true]);
    foreach ($hechos as $h) ma_log($h);
    return ['plan' => $plan, 'hechos' => $hechos];
}

/* Modo rayos: qué debería hacer cada campaña según los rayos de ahora. */
function rayos_plan($cfg) {
    require_once __DIR__ . '/rayos.php';
    $R = $cfg['rayos']; $ry = rayos_datos(); $ahora = time();
    $fresco = $ry && ($ahora - (int)($ry['ultimo'] ?? 0)) <= 20 * 60;
    $ciu = []; foreach ((json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: []) as $c) $ciu[$c['slug']] = $c;
    $km = function ($a, $b, $c, $d) { $k = cos(deg2rad(($a + $c) / 2)); return hypot(($a - $c) * 111.2, ($b - $d) * 111.2 * $k); };
    $out = [];
    foreach (array_merge($R['grupos'], (array)($cfg['rayos_extra']['grupos'] ?? [])) as $g) {
        $n10 = 0; $cerca = 1e9; $donde = '';
        if ($fresco) foreach ($g['ciudades'] as $sl) { if (!isset($ciu[$sl])) continue; $c = $ciu[$sl]; $n = 0;
            foreach ($ry['rayos'] ?? [] as $r) { $d = $km($c['lat'], $c['lon'], $r[0], $r[1]); if ($d < $cerca) $cerca = $d; if ($r[2] <= 10 && $d <= (float)$R['km']) $n++; }
            if ($n > $n10) { $n10 = $n; $donde = $c['nombre']; } }
        $out[] = ['nombre' => $g['nombre'], 'campana' => $g['campana'], 'prender' => $n10 >= (int)($g['min'] ?? $R['min']), 'rayos' => $n10, 'donde' => $donde,
                  'cerca_km' => $cerca < 1e9 ? round($cerca) : null, 'calma' => $cerca > (float)$R['apagar_km'], 'dato_viejo' => !$fresco];
    }
    return $out;
}
/* Modo pronóstico (Australia): qué debería hacer cada grupo según el pronóstico de las próximas horas. */
function pronostico_plan($cfg) {
    $P = $cfg['pronostico'] ?? []; $out = [];
    if (empty($P['grupos'])) return $out;
    $raiz = dirname(__DIR__);
    $dd = is_dir("$raiz/vivo/datos") ? "$raiz/vivo/datos" : "$raiz/datos";
    $ciu = []; foreach ((json_decode(@file_get_contents("$raiz/ciudades.json") ?: '[]', true) ?: []) as $c) $ciu[$c['slug']] = $c;
    foreach ($P['grupos'] as $g) {
        $prender = false; $calma = true; $donde = []; $frescas = 0;
        foreach ($g['ciudades'] as $sl) {
            $j = json_decode((string)@file_get_contents("$dd/{$sl}_tiempo.json"), true);
            if (!is_array($j) || !isset($j['tormenta']) || time() - strtotime($j['actualizado'] ?? '') > 60 * (float)$P['vigencia_min']) continue;
            $frescas++;
            foreach ($j['tormenta'] as $h) {
                if ($h <= (int)$P['horas']) { $prender = true; $donde[$sl] = $ciu[$sl]['nombre'] ?? $sl; }
                if ($h <= (int)$P['apagar_horas']) $calma = false;
            }
        }
        $out[] = ['nombre' => $g['nombre'], 'campana' => $g['campana'] ?? '', 'tipo' => 'pronostico', 'prender' => $prender,
                  'donde' => implode(', ', $donde), 'calma' => $calma, 'dato_viejo' => $frescas === 0];
    }
    return $out;
}
function rayos_aplicar($cfg) {
    $plan = array_merge(rayos_plan($cfg), pronostico_plan($cfg)); $hechos = [];
    $est = con_archivo('meta_ads_rayos.json', fn($d) => [$d, $d]); $nuevo = is_array($est) ? $est : [];
    $clave = fn($x) => $x['campana'] !== '' ? $x['campana'] : 'grupo:' . $x['nombre'];
    $max = (int)($cfg['max_prendidas'] ?? 2);
    $cambiar = function ($x, $st, $txt) use ($cfg, &$hechos, &$nuevo, $clave) {
        $id = $clave($x); $e = $nuevo[$id] ?? ['on' => false, 'calma' => 0];
        if ($x['campana'] === '') {                                          // grupo sin campaña en Meta: no se crea sola
            $hechos[] = ($st === 'ACTIVE' ? "PROPUESTA para Deik (no hay campaña): " : '') . $txt;
        } elseif ($cfg['prueba'] || !$cfg['token']) { $hechos[] = '[prueba] ' . $txt; }
        else {
            try { graph($cfg, 'POST', $x['campana'], ['status' => $st]); $hechos[] = $txt; }
            catch (Exception $ex) { $hechos[] = 'ERROR ' . $txt . ': ' . $ex->getMessage(); return; }   // se reintenta en la próxima pasada
        }
        $e['on'] = $st === 'ACTIVE'; $e['calma'] = 0; unset($e['espera']); $nuevo[$id] = $e;
    };
    // primero las pausas (liberan lugar para el tope de campañas prendidas), después las que se prenden
    foreach ($plan as $x) {
        if ($x['dato_viejo']) continue;                                     // sin datos frescos no se toca nada
        $id = $clave($x); $e = $nuevo[$id] ?? ['on' => false, 'calma' => 0];
        if ($x['prender']) { $e['calma'] = 0; $nuevo[$id] = $e; continue; }
        if (!$e['on']) { unset($e['espera']); $nuevo[$id] = $e; continue; }
        $e['calma'] = $x['calma'] ? $e['calma'] + 1 : 0; $nuevo[$id] = $e;
        $off = ($x['tipo'] ?? 'rayos') === 'pronostico' ? (int)$cfg['pronostico']['pasadas_off'] : (int)$cfg['rayos']['pasadas_off'];
        if ($e['calma'] < $off) continue;
        $txt = ($x['tipo'] ?? 'rayos') === 'pronostico'
            ? "PAUSAR {$x['nombre']}: {$e['calma']} pasadas sin tormenta en el pronóstico de las próximas {$cfg['pronostico']['apagar_horas']} h"
            : "PAUSAR {$x['nombre']}: {$e['calma']} pasadas sin rayos a menos de {$cfg['rayos']['apagar_km']} km";
        $cambiar($x, 'PAUSED', $txt);
    }
    foreach ($plan as $x) {
        if ($x['dato_viejo'] || !$x['prender']) continue;
        $id = $clave($x); $e = $nuevo[$id] ?? ['on' => false, 'calma' => 0];
        if ($e['on']) continue;
        $txt = ($x['tipo'] ?? 'rayos') === 'pronostico'
            ? "PRENDER {$x['nombre']}: tormenta en el pronóstico de las próximas {$cfg['pronostico']['horas']} h en {$x['donde']}"
            : "PRENDER {$x['nombre']}: {$x['rayos']} rayos a menos de {$cfg['rayos']['km']} km de {$x['donde']}";
        $prendidas = count(array_filter($nuevo, fn($v, $k) => !empty($v['on']) && strpos((string)$k, 'grupo:') !== 0, ARRAY_FILTER_USE_BOTH));   // las propuestas sin campaña no cuentan
        if ($x['campana'] !== '' && $prendidas >= $max) {                                            // tope de Deik: se anota una sola vez por tormenta
            if (empty($e['espera'])) { $hechos[] = "EN ESPERA (ya hay $prendidas prendidas, tope $max): " . $txt; $e['espera'] = 1; $nuevo[$id] = $e; }
            continue;
        }
        $cambiar($x, 'ACTIVE', $txt);
    }
    con_archivo('meta_ads_rayos.json', fn($d) => [$nuevo, true]);
    foreach ($hechos as $h) ma_log($h);
    return ['plan' => $plan, 'hechos' => $hechos];
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $cfg = ma_cfg();
    // Desde el 13/12 las campañas por ciudad las maneja api/campanas_granizo.php con las reglas de Deik; los modos viejos
    // de acá (rayos por grupo, avisos por país) quedan apagados para que no se pisen. Se vuelven a usar con "reglas": {"activo": false}.
    if (!empty(cg_reglas_activas())) { echo "anuncios: los maneja campanas_granizo.php\n"; exit; }
    $r = ($cfg['modo'] ?? 'rayos') === 'rayos' ? rayos_aplicar($cfg) : aplicar($cfg);
    echo $r['hechos'] ? implode("\n", $r['hechos']) . "\n" : "anuncios: sin cambios\n";
}
