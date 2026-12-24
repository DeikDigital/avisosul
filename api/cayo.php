<?php
/* Aviso Sul / Alerta Sur — "¿Cayó granizo?" (pedido de Deik, 24/12/2026): después de cada alerta de tormenta del satélite se
   pregunta Sí o No, y queda el registro de aciertos y falsas alarmas por ciudad, para ajustar el detector con datos propios.
   Los episodios los anota api/granizo_vivo.php (cayo_anotar) en datos_privados/granizo_aciertos.json, 120 días. Clases:
     granizo = se avisó granizo · fuerte = se avisó solo tormenta fuerte. "sube" = la tormenta fuerte que después pasó a granizo
     (no cuenta aparte). "vec" = vecinos que reportaron granizo a 20 km o menos en esas horas (api/reportes.php).
   No se guarda quién responde, solo un hash que se borra a los 2 días y sirve para no contar dos veces.
   GET  ?c=ciudad          -> {ok, ep:{id,nombre,cl,desde,ult}|null}  la última alerta que ya pasó (entre 20 min y 12 h)
   GET  ?id=gv:…           -> lo mismo para una alerta puntual (el link del mail y de la notificación)
   POST {id, r:'si'|'no', tam?, u?}  -> guarda la respuesta (u = número al azar del teléfono) */
require_once __DIR__ . '/_comun.php';
const CAYO_F = 'granizo_aciertos.json';
const CAYO_ESPERA = 20 * 60; const CAYO_VIGE = 12 * 3600; const CAYO_DIAS = 120; const CAYO_POR_IP = 5;

/* $det = [id => ['s','cl','niv','c10','k','desde','sube'?]] que se ven en esta vuelta */
function cayo_anotar(array $det, $ahora) {
    $ve = json_decode(@file_get_contents(dir_privado() . '/vecinos.json') ?: '{}', true) ?: [];
    $rep = array_filter($ve['rep'] ?? [], fn($x) => ($x['tipo'] ?? '') === 'granizo' && count($x['dn'] ?? []) < 3);
    $C = gv_ciudades();
    con_archivo(CAYO_F, function ($d) use ($det, $ahora, $rep, $C) {
        $E = (array)($d['ep'] ?? []);
        foreach ($det as $id => $x) {
            $e = $E[$id] ?? ['s' => $x['s'], 'cl' => $x['cl'], 'desde' => $x['desde'], 'niv' => 0, 'c10' => 0, 'si' => 0, 'no' => 0];
            if (!empty($x['sube'])) { if (isset($E[$id])) $E[$id]['sube'] = 1; continue; }
            $e['ult'] = $ahora; $e['niv'] = max($e['niv'], $x['niv']); $e['c10'] = max($e['c10'], (int)($x['c10'] ?? 0));
            if (!empty($x['k'])) $e['k'] = min($e['k'] ?? 999, (int)$x['k']);
            $E[$id] = $e;
        }
        foreach ($E as $id => $e) {
            if ($e['ult'] < $ahora - CAYO_DIAS * 86400) { unset($E[$id]); continue; }
            if ($e['ult'] < $ahora - 2 * 86400) { unset($E[$id]['v']); continue; }
            if (!isset($C[$e['s']])) continue;
            $la = $C[$e['s']]['lat']; $lo = $C[$e['s']]['lon']; $kc = cos(deg2rad($la));
            $n = count(array_filter($rep, fn($x) => $x['t'] >= $e['desde'] - 1800 && $x['t'] <= $e['ult'] + 3600
                && hypot(($x['lat'] - $la) * 111, ($x['lon'] - $lo) * 111 * $kc) <= 20));
            if ($n) $E[$id]['vec'] = max($n, $e['vec'] ?? 0);
        }
        $d['ep'] = $E; return [$d, true];
    });
}
function cayo_leer() { return (array)((json_decode(@file_get_contents(dir_privado() . '/' . CAYO_F) ?: '{}', true) ?: [])['ep'] ?? []); }
/* La última alerta de la ciudad que ya pasó y todavía se puede preguntar. Si hay otra en curso, nada: primero que termine. */
function cayo_pendiente($slug, $ahora, $E = null) {
    $m = null;
    foreach ($E ?? cayo_leer() as $id => $e) {
        if ($e['s'] !== $slug || !empty($e['sube'])) continue;
        if ($e['ult'] > $ahora - CAYO_ESPERA) return null;
        if ($e['ult'] >= $ahora - CAYO_VIGE && (!$m || $e['ult'] > $m['ult'])) $m = ['id' => (string)$id] + $e;
    }
    return $m;
}
/* Si esa tormenta fuerte después pasó a granizo, la respuesta va al aviso de granizo que la siguió. */
function cayo_final($id, $E) {
    if (empty($E[$id]['sube'])) return $id;
    $m = $id; foreach ($E as $k => $e) if ($e['s'] === $E[$id]['s'] && $e['desde'] > $E[$id]['desde'] && ($m === $id || $e['desde'] < $E[$m]['desde'])) $m = (string)$k;
    return $m;
}
/* 'si', 'no' o '' (sin respuesta o empate). Un reporte de granizo de un vecino vale como sí. */
function cayo_veredicto($e) { return !empty($e['vec']) || $e['si'] > $e['no'] ? 'si' : ($e['no'] > $e['si'] ? 'no' : ''); }
/* Por ciudad y en total: avisos de granizo, cuántos se confirmaron, cuántos fueron falsa alarma y granizo que no avisamos. */
function cayo_resumen($dias = CAYO_DIAS) {
    $cero = ['granizo' => 0, 'aciertos' => 0, 'falsas' => 0, 'sin_respuesta' => 0, 'fuerte' => 0, 'fuerte_con_granizo' => 0, 'votos' => 0];
    $T = $cero; $P = []; $lim = time() - $dias * 86400;
    foreach (cayo_leer() as $e) {
        if (!empty($e['sube']) || $e['desde'] < $lim) continue;
        $P[$e['s']] = $P[$e['s']] ?? $cero; $v = cayo_veredicto($e);
        $k = $e['cl'] === 'granizo' ? ['granizo', $v === 'si' ? 'aciertos' : ($v === 'no' ? 'falsas' : 'sin_respuesta')] : ($v === 'si' ? ['fuerte', 'fuerte_con_granizo'] : ['fuerte']);
        foreach ($k as $x) { $P[$e['s']][$x]++; $T[$x]++; }
        $P[$e['s']]['votos'] += $e['si'] + $e['no']; $T['votos'] += $e['si'] + $e['no'];
    }
    uasort($P, fn($a, $b) => [$b['votos'], $b['granizo']] <=> [$a['votos'], $a['granizo']]);
    return ['total' => $T, 'ciudades' => $P];
}

if (PHP_SAPI !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'cayo.php') {
    header('Cache-Control: no-store');
    $C = []; foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $x) $C[$x['slug']] = $x;
    $lim = fn($x) => preg_match('/^gv:[a-z0-9_-]{2,40}:\d{12}$/', (string)$x) ? (string)$x : '';
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $id = $lim($_GET['id'] ?? ''); $m = null;
        if ($id) { $E = cayo_leer(); $id = cayo_final($id, $E); $e = $E[$id] ?? null; if ($e && $e['ult'] >= time() - CAYO_VIGE) $m = ['id' => $id] + $e; }
        else $m = cayo_pendiente(preg_replace('/[^a-z0-9_-]/', '', (string)($_GET['c'] ?? '')), time());
        salir(['ok' => true, 'ep' => $m ? ['id' => $m['id'], 'c' => $m['s'], 'nombre' => $C[$m['s']]['nombre'] ?? $m['s'], 'cl' => $m['cl'], 'desde' => $m['desde'], 'ult' => $m['ult']] : null]);
    }
    $in = entrada(); $id = $lim($in['id'] ?? ''); $r = in_array($in['r'] ?? '', ['si', 'no'], true) ? $in['r'] : '';
    if (!$id || !$r) salir(['ok' => false, 'error' => 'datos'], 400);
    $tam = $r === 'si' && in_array($in['tam'] ?? '', ['ervilha', 'gude', 'noz', 'ovo'], true) ? $in['tam'] : '';
    $yo = visitante(); $v = $yo . '-' . substr(sha1((string)($in['u'] ?? '')), 0, 6);   // en el celular muchos comparten IP: se separa por teléfono, con tope por IP
    $ok = con_archivo(CAYO_F, function ($d) use ($id, $r, $tam, $yo, $v) {
        $id = cayo_final($id, (array)($d['ep'] ?? [])); $e = $d['ep'][$id] ?? null; if (!$e || $e['ult'] < time() - CAYO_VIGE) return [$d, 'vencida'];
        $V = (array)($e['v'] ?? []);
        if (!isset($V[$v]) && count(array_filter(array_keys($V), fn($k) => strpos((string)$k, $yo . '-') === 0)) >= CAYO_POR_IP) return [$d, 'tope'];
        $V[$v] = $tam ? "si:$tam" : ($r === 'si' && strpos($V[$v] ?? '', 'si') === 0 ? $V[$v] : $r);   // la última respuesta reemplaza a la anterior
        $si = array_filter($V, fn($x) => strpos($x, 'si') === 0);
        $e['v'] = $V; $e['si'] = count($si); $e['no'] = count($V) - count($si);
        $e['tam'] = array_count_values(array_filter(array_map(fn($x) => substr($x, 3), $si)));
        $d['ep'][$id] = $e; return [$d, ''];
    });
    salir($ok === '' ? ['ok' => true] : ['ok' => false, 'error' => $ok], $ok === '' ? 200 : 410);
}
