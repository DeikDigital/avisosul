<?php
/* Aviso Sul — pronóstico por coordenadas a través del servidor (12/12/2026).
   La app no llama a ningún proveedor desde el celular: pide acá con parámetros al estilo Open-Meteo
   (latitude, longitude, current, hourly, daily, forecast_hours, ...) y recibe una respuesta con esa misma forma.
   Así el proveedor se cambia en un solo lugar y la app no se entera.

   Proveedor (decisión de Deik, 12/12/2026): MET Norway, Locationforecast 2.0 "complete".
   - Licencia CC BY 4.0: se puede usar comercialmente nombrando la fuente. La app muestra "MET Norway (CC BY 4.0)".
   - Condiciones de MET: User-Agent que identifique la app y un contacto (sin eso responde 403), coordenadas con
     4 decimales como máximo (acá 2), no volver a pedir antes de la hora de "Expires" y usar If-Modified-Since.
     Lo guardado queda en datos_privados/tiempo_cache/met_<lat>_<lon>.json.
   - Lo que MET NO da fuera de los países nórdicos (documentación de MET, leída el 12/12/2026): ráfagas,
     probabilidad de lluvia y probabilidad de tormenta. Tampoco CAPE, nivel de congelamiento ni visibilidad.
     Esos datos vuelven como null y la app muestra en su lugar milímetros de lluvia y viento medio.
   - La serie es horaria unos 2-3 días y después cada 6 horas: acá se pasa a horas (temperatura interpolada,
     lluvia del bloque repartida en partes iguales, el mismo ícono en las 6 horas).
   - La sensación térmica se calcula con la fórmula de Steadman (temperatura, humedad y viento). El índice UV
     es el de cielo despejado (MET no da otro).
   Plan comercial de Open-Meteo (opcional): con clave en datos_privados/openmeteo.json {"apikey": "..."} se usa
   customer-api.open-meteo.com tal cual, con todos sus datos. Sin clave NUNCA se usa la API gratis de Open-Meteo
   (es solo para uso no comercial).

   GET ?latitude=..&longitude=..&current=..&hourly=..&daily=..&minutely_15=..&forecast_hours=..&forecast_days=..
       &forecast_minutely_15=..&past_minutely_15=..&timezone=..   (solo se aceptan esos parámetros)
   timezone: una zona IANA (la app manda la del teléfono o la de la ciudad), "UTC", o "auto" (= America/Sao_Paulo). */
require_once __DIR__ . '/_comun.php';

const TP_CACHE_SEG = 900;
const TP_PARAMS = ['current', 'hourly', 'daily', 'minutely_15', 'forecast_hours', 'forecast_days', 'forecast_minutely_15', 'past_minutely_15', 'timezone'];
const MET_URL = 'https://api.met.no/weatherapi/locationforecast/2.0/complete?';

function tp_cfg() { $f = dir_privado() . '/openmeteo.json'; return file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : []; }
function tp_dir() { $d = dir_privado() . '/tiempo_cache'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }

/* Arma la consulta limpia: coordenadas redondeadas, solo parámetros conocidos y con valores simples. null si no sirve. */
function tp_consulta(array $g) {
    $la = $g['latitude'] ?? null; $lo = $g['longitude'] ?? null;
    if (!is_numeric($la) || !is_numeric($lo) || abs((float)$la) > 90 || abs((float)$lo) > 180) return null;
    $q = ['latitude' => sprintf('%.2f', (float)$la), 'longitude' => sprintf('%.2f', (float)$lo)];
    foreach (TP_PARAMS as $k) {
        if (!isset($g[$k]) || $g[$k] === '') continue;
        $v = (string)$g[$k];
        if (!preg_match('~^[A-Za-z0-9_,/+-]{1,400}$~', $v)) return null;
        $q[$k] = $v;
    }
    ksort($q);
    return $q;
}

/* Límite simple por visitante: 120 pedidos por hora al proveedor (la app hace unos pocos por pantalla). */
function tp_limite_ok() {
    $v = visitante(); $h = gmdate('YmdH');
    return con_archivo('tiempo_punto_uso.json', function ($d) use ($v, $h) {
        if (($d['h'] ?? '') !== $h) $d = ['h' => $h, 'n' => []];
        $n = (int)($d['n'][$v] ?? 0); if ($n >= 120) return [$d, false];
        $d['n'][$v] = $n + 1; return [$d, true];
    });
}

function tp_http($url, array $hdr = []) {
    $rh = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_ENCODING => '', CURLOPT_HTTPHEADER => $hdr,
        CURLOPT_USERAGENT => 'AvisoSul/1.0 ' . (getenv('AVISOSUL_CONTACTO') ?: 'https://avisosul.com'),
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$rh) { $p = strpos($l, ':'); if ($p) $rh[strtolower(trim(substr($l, 0, $p)))] = trim(substr($l, $p + 1)); return strlen($l); }]);
    $r = curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$cod, (string)$r, $rh];
}

/* ---------------- Open-Meteo, solo con clave del plan comercial ---------------- */
function tp_open_meteo(array $q, $key) {
    $f = tp_dir() . '/om_' . substr(hash('sha256', json_encode($q)), 0, 24) . '.json';
    if (file_exists($f) && filemtime($f) > time() - TP_CACHE_SEG) return [file_get_contents($f), TP_CACHE_SEG - (time() - filemtime($f))];
    if (!tp_limite_ok()) salir(['error' => true, 'reason' => 'limite'], 429);
    $base = getenv('AVISOSUL_OPENMETEO_URL') ?: 'https://customer-api.open-meteo.com/v1/forecast?';   // variable: para pruebas locales
    [$cod, $r] = tp_http($base . http_build_query($q + ['apikey' => $key]));
    $j = json_decode($r, true);
    if ($cod !== 200 || !is_array($j) || !empty($j['error'])) return file_exists($f) ? [file_get_contents($f), 0] : null;
    file_put_contents($f, $r, LOCK_EX);
    return [$r, TP_CACHE_SEG];
}

/* ---------------- MET Norway ---------------- */

/* Pasa el documento de MET a una lista simple: t (unix UTC), i (valores del instante), n1 / n6 (próxima hora / 6 horas). */
function met_pasos(array $doc) {
    $out = [];
    foreach ($doc['properties']['timeseries'] ?? [] as $p) {
        $t = strtotime($p['time'] ?? ''); if (!$t) continue;
        $d = $p['data'] ?? []; $x = ['t' => $t, 'i' => $d['instant']['details'] ?? []];
        foreach (['n1' => 'next_1_hours', 'n6' => 'next_6_hours'] as $k => $c) if (!empty($d[$c])) $x[$k] = ['s' => $d[$c]['summary']['symbol_code'] ?? '', 'd' => $d[$c]['details'] ?? []];
        $out[] = $x;
    }
    return $out;
}

/* Serie guardada para un punto (redondeado a 2 decimales). Respeta Expires y pide con If-Modified-Since.
   Guarda también las horas ya pasadas de pedidos anteriores (hasta 36 h), para poder dibujar el día completo. */
function met_serie($lat, $lon) {
    $f = tp_dir() . '/met_' . $lat . '_' . $lon . '.json';
    $c = file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: null) : null;
    if ($c && time() < (int)($c['exp'] ?? 0)) return [$c, (int)$c['exp'] - time()];
    if (!tp_limite_ok()) return $c ? [$c, 0] : 'limite';
    $hdr = []; if ($c && !empty($c['lm'])) $hdr[] = 'If-Modified-Since: ' . $c['lm'];
    $base = getenv('AVISOSUL_MET_URL') ?: MET_URL;   // variable: para pruebas locales
    [$cod, $r, $rh] = tp_http($base . http_build_query(['lat' => $lat, 'lon' => $lon]), $hdr);
    $exp = strtotime($rh['expires'] ?? '') ?: time() + 1800;
    $exp = max(time() + 300, min($exp, time() + 3 * 3600));
    if ($cod === 304 && $c) { $c['exp'] = $exp; file_put_contents($f, json_encode($c), LOCK_EX); return [$c, $exp - time()]; }
    $doc = ($cod === 200 || $cod === 203) ? json_decode($r, true) : null;
    $pasos = is_array($doc) ? met_pasos($doc) : [];
    if (!$pasos) return ($c && (int)($c['f'] ?? 0) > time() - 12 * 3600) ? [$c, 0] : null;   // mejor un dato de hace un rato que nada
    $viejos = array_values(array_filter($c['pasos'] ?? [], function ($p) use ($pasos) { return $p['t'] < $pasos[0]['t'] && $p['t'] > time() - 36 * 3600; }));
    $c = ['exp' => $exp, 'lm' => $rh['last-modified'] ?? '', 'f' => time(), 'act' => $doc['properties']['meta']['updated_at'] ?? '', 'pasos' => array_merge($viejos, $pasos)];
    file_put_contents($f, json_encode($c), LOCK_EX);
    if (mt_rand(1, 200) === 1) foreach (glob(tp_dir() . '/*.json') ?: [] as $x) if (filemtime($x) < time() - 2 * 86400) @unlink($x);   // limpieza de a ratos
    return [$c, $exp - time()];
}

/* Símbolo de MET -> código WMO (el que usa la app). Los de tormenta pasan a 95: MET no distingue granizo. */
function met_wmo($s) {
    $s = preg_replace('~_(day|night|polartwilight)$~', '', (string)$s);
    if ($s === '') return null;
    if (strpos($s, 'thunder') !== false) return 95;
    static $m = ['clearsky' => 0, 'fair' => 1, 'partlycloudy' => 2, 'cloudy' => 3, 'fog' => 45,
        'lightrainshowers' => 80, 'rainshowers' => 81, 'heavyrainshowers' => 82, 'lightrain' => 61, 'rain' => 63, 'heavyrain' => 65,
        'lightsleetshowers' => 66, 'sleetshowers' => 66, 'heavysleetshowers' => 67, 'lightsleet' => 66, 'sleet' => 66, 'heavysleet' => 67,
        'lightsnowshowers' => 85, 'snowshowers' => 85, 'heavysnowshowers' => 86, 'lightsnow' => 71, 'snow' => 73, 'heavysnow' => 75];
    return $m[$s] ?? 3;
}

/* Sensación térmica (Steadman, la de la oficina de meteorología de Australia): temperatura, humedad y viento en m/s. */
function met_sensacion($t, $hr, $v) {
    if ($t === null || $hr === null || $v === null) return $t === null ? null : round($t, 1);
    $e = $hr / 100 * 6.105 * exp(17.27 * $t / (237.7 + $t));
    return round($t + 0.33 * $e - 0.70 * $v - 4.00, 1);
}

/* Valores de una hora (unix UTC, en punto). Instante: interpolado entre los pasos vecinos.
   Lluvia e ícono: el bloque de 1 hora que empieza a esa hora, o la parte que le toca del bloque de 6 horas. */
function met_hora(array $P, $h) {
    $n = count($P); $a = null; $b = null;
    for ($k = 0; $k < $n; $k++) { if ($P[$k]['t'] <= $h) $a = $k; if ($P[$k]['t'] >= $h) { $b = $k; break; } }
    if ($a === null) $a = $b; if ($b === null) $b = $a;
    $A = $P[$a]['i']; $B = $P[$b]['i']; $w = $P[$b]['t'] > $P[$a]['t'] ? ($h - $P[$a]['t']) / ($P[$b]['t'] - $P[$a]['t']) : 0;
    $w = max(0, min(1, $w));
    $lin = function ($k) use ($A, $B, $w) { $x = $A[$k] ?? null; $y = $B[$k] ?? null; if ($x === null) return $y; if ($y === null) return $x; return $x + ($y - $x) * $w; };
    $o = [];
    foreach (['air_temperature', 'relative_humidity', 'dew_point_temperature', 'air_pressure_at_sea_level', 'wind_speed', 'cloud_area_fraction', 'ultraviolet_index_clear_sky'] as $k) $o[$k] = $lin($k);
    $o['wind_from_direction'] = ($w < 0.5 ? $A : $B)['wind_from_direction'] ?? null;
    $s = null; $mm = null;
    for ($k = $a; $k >= 0 && $k >= $a - 6; $k--) {
        $p = $P[$k];
        if ($p['t'] === $h && isset($p['n1'])) { $s = $p['n1']['s']; $mm = $p['n1']['d']['precipitation_amount'] ?? null; break; }
        if (isset($p['n6']) && $h >= $p['t'] && $h < $p['t'] + 6 * 3600) { $s = $p['n6']['s']; $x = $p['n6']['d']['precipitation_amount'] ?? null; $mm = $x === null ? null : $x / 6; break; }
    }
    if ($s === null && $h < $P[0]['t']) { $p = $P[0]; $s = $p['n1']['s'] ?? ($p['n6']['s'] ?? null); }   // horas de hoy anteriores al primer dato
    $o['s'] = $s; $o['mm'] = $mm;
    return $o;
}

function met_valor($var, array $o) {
    $r = function ($x, $d = 1) { return $x === null ? null : round($x, $d); };
    switch ($var) {
        case 'temperature_2m': return $r($o['air_temperature']);
        case 'relative_humidity_2m': return $r($o['relative_humidity'], 0);
        case 'dew_point_2m': return $r($o['dew_point_temperature']);
        case 'pressure_msl': case 'surface_pressure': return $r($o['air_pressure_at_sea_level']);
        case 'wind_speed_10m': return $o['wind_speed'] === null ? null : round($o['wind_speed'] * 3.6, 1);
        case 'wind_direction_10m': return $r($o['wind_from_direction'], 0);
        case 'cloud_cover': return $r($o['cloud_area_fraction'], 0);
        case 'uv_index': case 'uv_index_clear_sky': return $r($o['ultraviolet_index_clear_sky']);
        case 'apparent_temperature': return met_sensacion($o['air_temperature'], $o['relative_humidity'], $o['wind_speed']);
        case 'precipitation': case 'rain': return $o['mm'] === null ? null : round($o['mm'], 2);
        case 'weather_code': return met_wmo($o['s']);
    }
    return null;   // ráfagas, probabilidad de lluvia, CAPE, congelamiento, visibilidad...: MET no los da para esta región
}

function met_zona($tz) {
    if ($tz === 'UTC' || $tz === 'GMT') return new DateTimeZone('UTC');
    if ($tz && $tz !== 'auto') { try { return new DateTimeZone($tz); } catch (Exception $e) {} }
    return new DateTimeZone('America/Sao_Paulo');
}

/* Respuesta con la forma de Open-Meteo, a partir de la serie de MET. $ahora: unix (para pruebas). */
function met_traducir(array $c, array $q, $ahora) {
    $P = $c['pasos']; $lat = (float)$q['latitude']; $lon = (float)$q['longitude'];
    $Z = met_zona($q['timezone'] ?? 'auto');
    $loc = function ($t, $f = 'Y-m-d\TH:i') use ($Z) { return (new DateTime('@' . $t))->setTimezone($Z)->format($f); };
    $last = end($P); $fin = $last['t'] + (isset($last['n6']) ? 6 : (isset($last['n1']) ? 1 : 0)) * 3600;   // hasta dónde llega el pronóstico
    $h0 = intdiv($ahora, 3600) * 3600;
    $hoy = (new DateTime('@' . $ahora))->setTimezone($Z); $hoy->setTime(0, 0); $d0 = $hoy->getTimestamp();
    $dias = max(1, min(16, (int)($q['forecast_days'] ?? 7)));
    $diasOk = 0; for ($k = 0; $k < $dias; $k++) { $f = (clone $hoy)->modify('+' . ($k + 1) . ' day')->getTimestamp(); if ($f <= $fin) $diasOk++; }
    $diasOk = max(1, $diasOk);
    $cache = []; $hora = function ($h) use (&$cache, $P) { return $cache[$h] ?? ($cache[$h] = met_hora($P, $h)); };
    $lista = function ($s) { return array_values(array_filter(explode(',', (string)$s))); };
    $o = ['latitude' => $lat, 'longitude' => $lon, 'timezone' => $Z->getName(), 'utc_offset_seconds' => $Z->getOffset(new DateTime('@' . $ahora)),
        'proveedor' => 'MET Norway', 'licencia' => 'CC BY 4.0', 'atribucion' => 'Datos de MET Norway (CC BY 4.0)', 'modelo_actualizado' => $c['act'] ?? ''];
    if (!empty($q['current'])) {
        $x = $hora($h0); $o['current'] = ['time' => $loc($h0), 'interval' => 3600];
        foreach ($lista($q['current']) as $v) $o['current'][$v] = met_valor($v, $x);
    }
    if (!empty($q['hourly'])) {
        if (!empty($q['forecast_hours'])) { $ini = $h0; $n = max(1, min(384, (int)$q['forecast_hours'])); $n = min($n, max(1, intdiv($fin - $h0, 3600))); }
        else { $ini = $d0; $n = intdiv((clone $hoy)->modify('+' . $diasOk . ' day')->getTimestamp() - $d0, 3600); }
        $vs = $lista($q['hourly']); $o['hourly'] = ['time' => []]; foreach ($vs as $v) $o['hourly'][$v] = [];
        for ($k = 0; $k < $n; $k++) { $h = $ini + $k * 3600; $x = $hora($h); $o['hourly']['time'][] = $loc($h); foreach ($vs as $v) $o['hourly'][$v][] = met_valor($v, $x); }
    }
    if (!empty($q['daily'])) {
        $vs = $lista($q['daily']); $o['daily'] = ['time' => []]; foreach ($vs as $v) $o['daily'][$v] = [];
        for ($k = 0; $k < $diasOk; $k++) {
            $a = (clone $hoy)->modify('+' . $k . ' day'); $ta = $a->getTimestamp(); $tb = (clone $a)->modify('+1 day')->getTimestamp();
            $T = []; $mm = 0.0; $wc = []; $ws = []; $uv = [];
            for ($h = $ta; $h < $tb; $h += 3600) { $x = $hora($h); if ($x['air_temperature'] !== null) $T[] = $x['air_temperature']; $mm += $x['mm'] ?? 0;
                $w = met_wmo($x['s']); if ($w !== null) $wc[] = $w; if ($x['wind_speed'] !== null) $ws[] = $x['wind_speed'] * 3.6; if ($x['ultraviolet_index_clear_sky'] !== null) $uv[] = $x['ultraviolet_index_clear_sky']; }
            foreach ($P as $p) if (isset($p['n6']) && $p['t'] >= $ta && $p['t'] + 6 * 3600 <= $tb) {   // máximas y mínimas de los bloques de 6 h
                if (isset($p['n6']['d']['air_temperature_max'])) $T[] = $p['n6']['d']['air_temperature_max'];
                if (isset($p['n6']['d']['air_temperature_min'])) $T[] = $p['n6']['d']['air_temperature_min']; }
            $sol = date_sun_info($ta + 12 * 3600, $lat, $lon);
            $o['daily']['time'][] = $a->format('Y-m-d');
            foreach ($vs as $v) {
                switch ($v) {
                    case 'weather_code': $y = $wc ? max($wc) : null; break;   // el peor del día, como hace el agente de las ciudades
                    case 'temperature_2m_max': $y = $T ? round(max($T), 1) : null; break;
                    case 'temperature_2m_min': $y = $T ? round(min($T), 1) : null; break;
                    case 'precipitation_sum': case 'rain_sum': $y = round($mm, 1); break;
                    case 'wind_speed_10m_max': $y = $ws ? round(max($ws), 1) : null; break;
                    case 'uv_index_max': case 'uv_index_clear_sky_max': $y = $uv ? round(max($uv), 1) : null; break;
                    case 'sunrise': $y = is_int($sol['sunrise'] ?? null) ? $loc($sol['sunrise']) : null; break;
                    case 'sunset': $y = is_int($sol['sunset'] ?? null) ? $loc($sol['sunset']) : null; break;
                    default: $y = null;
                }
                $o['daily'][$v][] = $y;
            }
        }
    }
    if (!empty($q['minutely_15'])) {   // MET no tiene pronóstico cada 15 minutos acá: la lluvia de la hora, repartida en 4
        $pa = max(0, min(8, (int)($q['past_minutely_15'] ?? 0))); $fu = max(1, min(16, (int)($q['forecast_minutely_15'] ?? 4)));
        $m0 = intdiv($ahora, 900) * 900 - $pa * 900; $vs = $lista($q['minutely_15']); $o['minutely_15'] = ['time' => []]; foreach ($vs as $v) $o['minutely_15'][$v] = [];
        for ($k = 0; $k < $pa + $fu; $k++) { $t = $m0 + $k * 900; $x = $hora(intdiv($t, 3600) * 3600); $o['minutely_15']['time'][] = $loc($t);
            foreach ($vs as $v) { $y = met_valor($v, $x); $o['minutely_15'][$v][] = ($v === 'precipitation' || $v === 'rain') && $y !== null ? round($y / 4, 2) : $y; } }
    }
    return $o;
}

function tp_responder(array $g) {
    $q = tp_consulta($g); if (!$q) salir(['error' => true, 'reason' => 'parametros'], 400);
    $key = trim((string)(tp_cfg()['apikey'] ?? ''));
    if ($key !== '') {
        $r = tp_open_meteo($q, $key); if (!$r) salir(['error' => true, 'reason' => 'proveedor'], 502);
        header('Cache-Control: ' . ($r[1] > 0 ? 'public, max-age=' . max(60, $r[1]) : 'no-store')); echo $r[0]; exit;
    }
    $s = met_serie($q['latitude'], $q['longitude']);
    if ($s === 'limite') salir(['error' => true, 'reason' => 'limite'], 429);
    if (!$s) salir(['error' => true, 'reason' => 'proveedor'], 502);
    header('Cache-Control: ' . ($s[1] > 0 ? 'public, max-age=' . max(60, min(TP_CACHE_SEG, $s[1])) : 'no-store'));
    echo json_encode(met_traducir($s[0], $q, time()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
}

if (PHP_SAPI !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'tiempo_punto.php') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') salir(['error' => true], 405);
    tp_responder($_GET);
}
