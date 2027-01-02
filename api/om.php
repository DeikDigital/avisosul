<?php
/* Aviso Sul — pronóstico por coordenadas con la MISMA forma de respuesta que Open-Meteo (/v1/forecast), armado con
   MET Norway Locationforecast 2.0 (licencia CC BY 4.0: uso comercial permitido nombrando la fuente). 15/12/2026.
   Motivo: el plan gratis de Open-Meteo es solo para uso no comercial y la app cobra Premium. Cambiando la URL
   'https://api.open-meteo.com/v1/forecast?' por '/api/om.php?' el código de la app sigue igual.

   Acepta: latitude, longitude (una o varias separadas por coma), current, hourly, daily, minutely_15 (listas de variables),
   forecast_days (1-10, por defecto 7), forecast_hours, timezone (auto | UTC | nombre IANA).
   Variables que MET Norway no tiene vuelven como null (cape, freezing_level_height, visibility, minutely_15); la app ya las
   trata como "sin dato". El granizo NO sale de acá: es el pronóstico propio (api/pronostico.php).

   Caché: datos_privados/om/<lat>_<lon>.json (2 decimales, ~1 km), 45 minutos. MET pide User-Agent con contacto,
   caché y no más de 20 consultas por segundo: con la caché, las 217 ciudades una vez por hora son ~5.200 por día. */
require_once __DIR__ . '/_comun.php';

const OM_MET = 'https://api.met.no/weatherapi/locationforecast/2.0/complete?lat=%s&lon=%s';
const OM_TTL = 2700;

/* MET Norway → código WMO de Open-Meteo (el que entiende la app) */
function om_wmo($sym) {
    $s = preg_replace('/_(day|night|polartwilight)$/', '', (string)$sym);
    if ($s === '') return null;
    if (strpos($s, 'thunder') !== false) return 95;   // MET no pronostica granizo: nunca 96/99 (el granizo sale del pronóstico propio)
    $m = ['clearsky' => 0, 'fair' => 1, 'partlycloudy' => 2, 'cloudy' => 3, 'fog' => 45,
          'lightrain' => 61, 'rain' => 63, 'heavyrain' => 65, 'lightrainshowers' => 80, 'rainshowers' => 81, 'heavyrainshowers' => 82,
          'lightsleet' => 66, 'sleet' => 66, 'heavysleet' => 67, 'lightsleetshowers' => 66, 'sleetshowers' => 66, 'heavysleetshowers' => 67,
          'lightsnow' => 71, 'snow' => 73, 'heavysnow' => 75, 'lightsnowshowers' => 85, 'snowshowers' => 85, 'heavysnowshowers' => 86];
    return $m[$s] ?? 3;
}

/* zona horaria por coordenadas: la de la ciudad conocida más cercana (si está a menos de 1.500 km), si no por longitud */
function om_tz($lat, $lon) {
    static $c = null; if ($c === null) $c = json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) ?: [];
    $best = null; $bd = 1e9;
    foreach ($c as $x) {
        $d = hypot(($x['lat'] - $lat) * 111, ($x['lon'] - $lon) * 111 * cos(deg2rad($lat)));
        if ($d < $bd) { $bd = $d; $best = $x; }
    }
    if ($best && $bd < 1500) return $best['tz'] ?? (($best['pais'] ?? '') === 'ar' ? 'America/Argentina/Buenos_Aires' : 'America/Sao_Paulo');
    $o = (int)round($lon / 15); return $o === 0 ? 'UTC' : 'Etc/GMT' . ($o > 0 ? '-' : '+') . abs($o);   // Etc/GMT tiene el signo al revés
}

function om_met($lat, $lon) {
    $dir = dir_privado() . '/om'; if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $f = sprintf('%s/%.2f_%.2f.json', $dir, $lat, $lon);
    if (file_exists($f) && filemtime($f) > time() - OM_TTL) return json_decode((string)file_get_contents($f), true);
    $ch = curl_init(sprintf(OM_MET, sprintf('%.2f', $lat), sprintf('%.2f', $lon)));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'AvisoSul/1.0 https://avisosul.com contato@avisosul.com']);
    $r = curl_exec($ch); $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200; curl_close($ch);
    $j = $ok ? json_decode((string)$r, true) : null;
    if (is_array($j) && !empty($j['properties']['timeseries'])) { @file_put_contents($f, $r, LOCK_EX); return $j; }
    return file_exists($f) ? json_decode((string)file_get_contents($f), true) : null;   // MET caído: lo último que hubo
}

/* serie horaria (UTC epoch => valores) a partir de MET: horaria las primeras ~60 h, después cada 6 h repartida en horas */
function om_horas($met) {
    $out = []; $ts = $met['properties']['timeseries'] ?? [];
    foreach ($ts as $k => $x) {
        $t = strtotime($x['time']); $i = $x['data']['instant']['details'] ?? []; $n1 = $x['data']['next_1_hours'] ?? null; $n6 = $x['data']['next_6_hours'] ?? null;
        $paso = $n1 ? 1 : ($n6 ? 6 : 1); $nx = $n1 ?: $n6;
        $sig = isset($ts[$k + 1]) ? ($ts[$k + 1]['data']['instant']['details'] ?? []) : [];
        for ($h = 0; $h < $paso; $h++) {
            $f = $paso > 1 ? $h / $paso : 0; $mix = fn($a) => isset($i[$a]) ? (isset($sig[$a]) && $f ? $i[$a] + ($sig[$a] - $i[$a]) * $f : $i[$a]) : null;
            $tt = $mix('air_temperature'); if ($tt !== null) $tt = round($tt, 1); $rh = $mix('relative_humidity'); if ($rh !== null) $rh = round($rh); $ws = $mix('wind_speed');
            $out[$t + 3600 * $h] = [
                'temperature_2m' => $tt, 'relative_humidity_2m' => $rh, 'dew_point_2m' => ($x1 = $mix('dew_point_temperature')) !== null ? round($x1, 1) : null,
                'pressure_msl' => ($x2 = $mix('air_pressure_at_sea_level')) !== null ? round($x2, 1) : null, 'wind_speed_10m' => $ws !== null ? round($ws * 3.6, 1) : null,
                'wind_direction_10m' => $i['wind_from_direction'] ?? null,
                'wind_gusts_10m' => isset($i['wind_speed_of_gust']) ? round($i['wind_speed_of_gust'] * 3.6, 1) : ($ws !== null ? round($ws * 3.6 * 1.5, 1) : null),
                'uv_index' => $i['ultraviolet_index_clear_sky'] ?? null, 'cloud_cover' => $i['cloud_area_fraction'] ?? null,
                'weather_code' => om_wmo($nx['summary']['symbol_code'] ?? ''),
                'precipitation' => isset($nx['details']['precipitation_amount']) ? round($nx['details']['precipitation_amount'] / $paso, 2) : null,
                'precipitation_probability' => isset($nx['details']['probability_of_precipitation']) ? (int)round($nx['details']['probability_of_precipitation']) : null,
                'apparent_temperature' => ($tt !== null && $rh !== null && $ws !== null)
                    ? round($tt + 0.33 * ($rh / 100 * 6.105 * exp(17.27 * $tt / (237.7 + $tt))) - 0.70 * $ws - 4.00, 1) : $tt,   // temperatura aparente (Steadman)
                'visibility' => null, 'cape' => null, 'freezing_level_height' => null,
            ];
        }
    }
    ksort($out); return $out;
}

function om_uno($lat, $lon, $q) {
    $met = om_met($lat, $lon); if (!$met) return null;
    $H = om_horas($met); if (!$H) return null;
    $tzn = ($q['timezone'] ?? 'auto') === 'auto' || ($q['timezone'] ?? '') === '' ? om_tz($lat, $lon) : (string)$q['timezone'];
    try { $tz = new DateTimeZone($tzn); } catch (Exception $e) { $tz = new DateTimeZone('UTC'); $tzn = 'UTC'; }
    $loc = fn($t) => (new DateTime('@' . $t))->setTimezone($tz);
    $ahora = time(); $hora0 = $ahora - $ahora % 3600; $off = $tz->getOffset(new DateTime('@' . $ahora));
    $lista = fn($s) => array_values(array_filter(array_map('trim', explode(',', (string)$s))));
    $res = ['latitude' => round($lat, 2), 'longitude' => round($lon, 2), 'timezone' => $tzn, 'utc_offset_seconds' => $off,
            'generationtime_ms' => 0, 'fuente' => 'MET Norway (CC BY 4.0)'];
    $val = function ($t, $v) use ($H) { return $H[$t][$v] ?? null; };

    if (!empty($q['current'])) {
        $t = isset($H[$hora0]) ? $hora0 : array_key_first($H); $c = ['time' => $loc($ahora)->format('Y-m-d\TH:i'), 'interval' => 900];
        foreach ($lista($q['current']) as $v) $c[$v] = $val($t, $v);
        $res['current'] = $c;
    }
    $dias = max(1, min(10, (int)($q['forecast_days'] ?? 7)));
    if (!empty($q['hourly'])) {
        if (!empty($q['forecast_hours'])) { $ini = $hora0; $fin = $hora0 + 3600 * max(1, min(240, (int)$q['forecast_hours'])); }
        else { $d0 = $loc($ahora); $d0->setTime(0, 0); $ini = $d0->getTimestamp(); $fin = $ini + 86400 * $dias; }
        $h = ['time' => []]; $vs = $lista($q['hourly']); foreach ($vs as $v) $h[$v] = [];
        for ($t = $ini; $t < $fin; $t += 3600) { $h['time'][] = $loc($t)->format('Y-m-d\TH:i'); foreach ($vs as $v) $h[$v][] = $val($t, $v); }
        $res['hourly'] = $h;
    }
    if (!empty($q['daily'])) {
        $por = []; foreach ($H as $t => $x) $por[$loc($t)->format('Y-m-d')][] = $x;
        $d0 = $loc($ahora)->format('Y-m-d'); $vs = $lista($q['daily']); $d = ['time' => []]; foreach ($vs as $v) $d[$v] = [];
        for ($k = 0; $k < $dias; $k++) {
            $fe = $loc($ahora)->modify("+$k day")->format('Y-m-d'); $xs = $por[$fe] ?? [];
            $col = fn($v) => array_values(array_filter(array_column($xs, $v), fn($y) => $y !== null));
            $d['time'][] = $fe;
            $mid = (new DateTime("$fe 12:00", $tz))->getTimestamp();
            $sol = date_sun_info($mid, $lat, $lon);
            foreach ($vs as $v) {
                switch ($v) {
                    case 'weather_code': $a = $col('weather_code'); $d[$v][] = $a ? max($a) : null; break;
                    case 'temperature_2m_max': $a = $col('temperature_2m'); $d[$v][] = $a ? max($a) : null; break;
                    case 'temperature_2m_min': $a = $col('temperature_2m'); $d[$v][] = $a ? min($a) : null; break;
                    case 'precipitation_sum': $a = $col('precipitation'); $d[$v][] = $xs ? round(array_sum($a), 1) : null; break;
                    case 'precipitation_probability_max': $a = $col('precipitation_probability'); $d[$v][] = $a ? max($a) : null; break;
                    case 'wind_gusts_10m_max': $a = $col('wind_gusts_10m'); $d[$v][] = $a ? max($a) : null; break;
                    case 'uv_index_max': $a = $col('uv_index'); $d[$v][] = $a ? max($a) : null; break;
                    case 'snowfall_sum':   // cm de nieve, igual que invierno.py: solo horas con nieve o aguanieve (la lluvia que se congela no es nieve); con más frío, más altura por mm
                        $s = 0; foreach ($xs as $x) { $wc = (int)($x['weather_code'] ?? 0); $tn = $x['temperature_2m'] ?? 9; $ag = in_array($wc, [66, 67], true);
                            if ($x['precipitation'] && ($ag || in_array($wc, [71, 73, 75, 85, 86], true))) $s += $x['precipitation'] * ($tn > 0 ? 0.7 : ($tn > -5 ? 1.0 : ($tn > -10 ? 1.3 : 1.5))) * ($ag ? 0.3 : 1); }
                        $d[$v][] = $xs ? round($s, 1) : null; break;
                    case 'sunrise': $d[$v][] = is_int($sol['sunrise'] ?? null) ? $loc($sol['sunrise'])->format('Y-m-d\TH:i') : null; break;
                    case 'sunset': $d[$v][] = is_int($sol['sunset'] ?? null) ? $loc($sol['sunset'])->format('Y-m-d\TH:i') : null; break;
                    default: $d[$v][] = null;
                }
            }
        }
        $res['daily'] = $d;
    }
    if (!empty($q['minutely_15'])) {   // MET no tiene "ahora cada 15 min" fuera de Escandinavia: la lluvia de la hora repartida
        $m = ['time' => []]; $vs = $lista($q['minutely_15']); foreach ($vs as $v) $m[$v] = [];
        $q0 = $ahora - $ahora % 900 - 900 * max(0, (int)($q['past_minutely_15'] ?? 0));
        for ($k = 0; $k < max(1, (int)($q['forecast_minutely_15'] ?? 4)) + (int)($q['past_minutely_15'] ?? 0); $k++) {
            $t = $q0 + 900 * $k; $m['time'][] = $loc($t)->format('Y-m-d\TH:i');
            foreach ($vs as $v) { $x = $val($t - $t % 3600, $v); $m[$v][] = $x === null ? null : ($v === 'precipitation' ? round($x / 4, 2) : $x); }
        }
        $res['minutely_15'] = $m;
    }
    return $res;
}

if (PHP_SAPI === 'cli' ? realpath($argv[0] ?? '') === __FILE__ : basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'om.php') {
    $q = PHP_SAPI === 'cli' ? (function ($a) { parse_str($a, $o); return $o; })($argv[1] ?? '') : $_GET;
    $la = array_map('floatval', explode(',', (string)($q['latitude'] ?? ''))); $lo = array_map('floatval', explode(',', (string)($q['longitude'] ?? '')));
    if (PHP_SAPI !== 'cli') { header('Content-Type: application/json; charset=utf-8'); header('Access-Control-Allow-Origin: *'); header('Cache-Control: public, max-age=900'); }
    if (count($la) !== count($lo) || count($la) > 20 || !isset($q['latitude'])) { http_response_code(400); echo json_encode(['error' => true, 'reason' => 'latitude/longitude']); exit; }
    $out = [];
    foreach ($la as $k => $a) {
        if ($a < -90 || $a > 90 || $lo[$k] < -180 || $lo[$k] > 180) { http_response_code(400); echo json_encode(['error' => true, 'reason' => 'coords']); exit; }
        $r = om_uno($a, $lo[$k], $q); if (!$r) { http_response_code(503); echo json_encode(['error' => true, 'reason' => 'met']); exit; }
        $out[] = $r;
    }
    echo json_encode(count($out) === 1 ? $out[0] : $out, JSON_UNESCAPED_UNICODE);
}
