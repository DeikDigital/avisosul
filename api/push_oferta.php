<?php
/* Aviso Sul — push de oferta Premium a quienes ya miraron la pantalla de Premium (22/12/2026, OK de Deik: "ok al push").
   Lo llama api/admin.php, acción 'push_oferta':
     {}                         -> vista: a cuántos les llegaría y el texto (no manda nada)
     {enviar:true}              -> manda, una sola vez por dispositivo y campaña
   Parámetros (todos opcionales): campana (default 'temporada_ar_2212'), pais ('ar'), dias (vio Premium en los últimos N días, default 2),
     slugs ([…] solo quien sigue alguna de esas ciudades), titulo, cuerpo, url, max (default 500).
   A quién: suscripciones push con cuenta (email) que no son Premium, del país pedido, cuya cuenta abrió la pantalla de Premium
   (uso.json, función premium_ver) en los últimos N días. Respeta el horario de silencio de Ajustes (esos quedan para otra vuelta).
   Registro: datos_privados/push_oferta.json {campana: {id_suscripcion: t}}. */
require_once __DIR__ . '/_push.php';
require_once __DIR__ . '/uso.php';

function po_silencio($pf, $ahora) {   // igual que en_silencio() de push.php (push.php no se puede incluir: atiende pedidos al cargarse)
    if (!$pf || empty($pf['q'])) return false;
    $h = (int)gmdate('G', $ahora + 60 * (int)($pf['tz'] ?? -180)); $d = (int)($pf['d'] ?? 23); $hs = (int)($pf['h'] ?? 7);
    return $d > $hs ? ($h >= $d || $h < $hs) : ($h >= $d && $h < $hs);
}

function push_oferta($e) {
    $dir = dir_privado(); $ahora = time();
    $lee = function ($n) use ($dir) { $f = "$dir/$n"; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; };
    $camp = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($e['campana'] ?? 'temporada_ar_2212'))) ?: 'temporada_ar_2212';
    $pais = preg_match('/^[a-z]{2}$/', (string)($e['pais'] ?? '')) ? $e['pais'] : 'ar';
    $dias = max(1, min(30, (int)($e['dias'] ?? 2)));
    $slugs = array_values(array_filter(array_map(fn($x) => preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$x)), (array)($e['slugs'] ?? []))));
    $max = max(1, min(2000, (int)($e['max'] ?? 500)));
    $msg = [
        'title' => (string)($e['titulo'] ?? '⛈️ Temporada de tormentas'),
        'body' => (string)($e['cuerpo'] ?? 'Activá la alerta por WhatsApp: te avisa aunque tengas el celu en silencio. Temporada hasta marzo a $ 14.990.'),
        'url' => (string)($e['url'] ?? '/app/#premium'),
        'tag' => 'oferta-' . $camp, 'premium' => '/app/#premium', 'accion' => 'Ver Premium',
    ];
    $hoy = uso_dia_n($ahora);
    $U = $lee('uso.json'); $uu = (array)($U['u'] ?? []);
    $prem = $lee('premium.json'); $reg = $lee('push_oferta.json'); $ya = (array)($reg[$camp] ?? []);
    $subs = $lee('push.json');
    $cand = []; $cuenta = ['suscripciones' => count($subs), 'con_cuenta' => 0, 'del_pais' => 0, 'vieron_premium' => 0, 'premium' => 0, 'ya_enviado' => 0, 'silencio' => 0];
    $vistos = [];
    foreach ($subs as $id => $s) {
        $em = strtolower((string)($s['email'] ?? '')); if ($em === '') continue;
        $cuenta['con_cuenta']++;
        $esEs = ($s['lang'] ?? '') === 'es';
        if ($pais === 'ar' ? !(($s['pais'] ?? '') === 'ar' || $esEs) : (($s['pais'] ?? '') !== $pais)) continue;
        if ($slugs && !array_intersect($slugs, (array)($s['slugs'] ?? []))) continue;
        $cuenta['del_pais']++;
        $f = $uu[uso_clave_email($em)]['f']['premium_ver'] ?? null;
        if (!$f || (int)$f[1] < $hoy - $dias + 1) continue;
        $cuenta['vieron_premium']++; $vistos[$em] = true;
        if ((int)($prem[$em]['hasta'] ?? 0) > $ahora) { $cuenta['premium']++; continue; }
        if (isset($ya[$id])) { $cuenta['ya_enviado']++; continue; }
        if (po_silencio($s['pf'] ?? null, $ahora)) { $cuenta['silencio']++; continue; }
        $cand[$id] = $s;
    }
    $cuenta['personas'] = count($vistos);
    $out = ['ok' => true, 'campana' => $camp, 'pais' => $pais, 'dias' => $dias, 'cuenta' => $cuenta, 'a_enviar' => min($max, count($cand)), 'mensaje' => $msg];
    if (empty($e['enviar'])) return $out;
    $ok = 0; $mal = 0; $cod = []; $n = 0; $marcar = []; $borrar = [];
    foreach ($cand as $id => $s) {
        if ($n++ >= $max) break;
        $c = push_enviar($s['sub'], $msg, 6 * 3600);
        $cod[$c] = ($cod[$c] ?? 0) + 1;
        if ($c >= 200 && $c < 300) { $ok++; $marcar[$id] = $ahora; } else { $mal++; if ($c === 404 || $c === 410) $borrar[] = $id; }
    }
    con_archivo('push_oferta.json', function ($d) use ($camp, $marcar) { $d[$camp] = array_merge((array)($d[$camp] ?? []), $marcar); return [$d, true]; });
    if ($borrar) con_archivo('push.json', function ($d) use ($borrar) { foreach ($borrar as $id) unset($d[$id]); return [$d, true]; });   // suscripciones vencidas
    $out['enviadas'] = $ok; $out['fallidas'] = $mal; $out['codigos'] = $cod; $out['borradas'] = count($borrar);
    return $out;
}
