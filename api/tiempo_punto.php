<?php
/* Aviso Sul — pronóstico por coordenadas a través del servidor (12/12/2026).
   La app ya no llama a Open-Meteo desde el celular: pide acá con los mismos parámetros y recibe la misma respuesta.
   Así el proveedor se cambia en un solo lugar, la clave del plan comercial nunca llega al celular y las
   respuestas se guardan 15 minutos (menos pedidos al proveedor).
   - Con clave en datos_privados/openmeteo.json {"apikey": "..."} usa el plan comercial (customer-api.open-meteo.com).
   - Sin clave usa la API gratis, como hasta ahora (solo para uso no comercial: pendiente la decisión de Deik
     entre el plan pago y MET Norway).
   GET ?latitude=..&longitude=..&current=..&hourly=..&daily=..&minutely_15=..&forecast_hours=..&forecast_days=..
       &forecast_minutely_15=..&past_minutely_15=..&timezone=..   (solo se aceptan esos parámetros)
   Las coordenadas se redondean a 2 decimales (~1 km): alcanza para el pronóstico y junta pedidos cercanos. */
require_once __DIR__ . '/_comun.php';

const TP_CACHE_SEG = 900;
const TP_PARAMS = ['current', 'hourly', 'daily', 'minutely_15', 'forecast_hours', 'forecast_days', 'forecast_minutely_15', 'past_minutely_15', 'timezone'];

function tp_cfg() { $f = dir_privado() . '/openmeteo.json'; return file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : []; }

/* Arma la consulta limpia: coordenadas redondeadas, solo parámetros conocidos y con valores simples. null si no sirve. */
function tp_consulta(array $g) {
    $la = $g['latitude'] ?? null; $lo = $g['longitude'] ?? null;
    if (!is_numeric($la) || !is_numeric($lo) || abs((float)$la) > 90 || abs((float)$lo) > 180) return null;
    $q = ['latitude' => sprintf('%.2f', (float)$la), 'longitude' => sprintf('%.2f', (float)$lo)];
    foreach (TP_PARAMS as $k) {
        if (!isset($g[$k]) || $g[$k] === '') continue;
        $v = (string)$g[$k];
        if (!preg_match('~^[A-Za-z0-9_,/]{1,400}$~', $v)) return null;
        $q[$k] = $v;
    }
    ksort($q);
    return $q;
}

/* Límite simple por visitante: 120 pedidos por hora (la app hace unos pocos por pantalla). */
function tp_limite_ok() {
    $v = visitante(); $h = gmdate('YmdH');
    return con_archivo('tiempo_punto_uso.json', function ($d) use ($v, $h) {
        if (($d['h'] ?? '') !== $h) $d = ['h' => $h, 'n' => []];
        $n = (int)($d['n'][$v] ?? 0); if ($n >= 120) return [$d, false];
        $d['n'][$v] = $n + 1; return [$d, true];
    });
}

function tp_pedir(array $q) {
    $cfg = tp_cfg(); $key = trim((string)($cfg['apikey'] ?? ''));
    $base = $key !== '' ? 'https://customer-api.open-meteo.com/v1/forecast?' : 'https://api.open-meteo.com/v1/forecast?';
    if (getenv('AVISOSUL_OPENMETEO_URL')) $base = getenv('AVISOSUL_OPENMETEO_URL');   // para pruebas locales
    $url = $base . http_build_query($q + ($key !== '' ? ['apikey' => $key] : []));
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_USERAGENT => 'AvisoSul/1.0 (+https://avisosul.com)']);
    $r = curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$cod, (string)$r];
}

function tp_responder(array $g) {
    $q = tp_consulta($g); if (!$q) salir(['error' => true, 'reason' => 'parametros'], 400);
    $dir = dir_privado() . '/tiempo_cache'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $f = $dir . '/' . substr(hash('sha256', json_encode($q)), 0, 24) . '.json';
    if (file_exists($f) && filemtime($f) > time() - TP_CACHE_SEG) {
        header('Cache-Control: public, max-age=' . max(60, TP_CACHE_SEG - (time() - filemtime($f))));
        echo file_get_contents($f); exit;
    }
    if (!tp_limite_ok()) salir(['error' => true, 'reason' => 'limite'], 429);
    [$cod, $r] = tp_pedir($q);
    $j = json_decode($r, true);
    if ($cod !== 200 || !is_array($j) || !empty($j['error'])) {
        if (file_exists($f)) { header('Cache-Control: no-store'); echo file_get_contents($f); exit; }   // mejor un dato de hace un rato que nada
        salir(['error' => true, 'reason' => 'proveedor'], 502);
    }
    file_put_contents($f, $r, LOCK_EX);
    if (mt_rand(1, 200) === 1) foreach (glob($dir . '/*.json') ?: [] as $x) if (filemtime($x) < time() - 86400) @unlink($x);   // limpieza de a ratos
    header('Cache-Control: public, max-age=' . TP_CACHE_SEG);
    echo $r; exit;
}

if (PHP_SAPI !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'tiempo_punto.php') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') salir(['error' => true], 405);
    tp_responder($_GET);
}
