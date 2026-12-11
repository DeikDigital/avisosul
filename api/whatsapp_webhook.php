<?php
/* Aviso Sul — webhook de la API de WhatsApp (Meta).
   GET: verificacion de Meta (hub.challenge). POST: mensajes entrantes.
   "ATIVAR 1234" activa la inscripcion; "PARAR", "SAIR" o "STOP" la cancela. Responde con un mensaje de servicio (gratis).
   Cualquier otro texto de un inscripto activo con Premium lo contesta el asistente del tiempo con IA (api/asistente.php),
   con su ubicación guardada y su ciudad, dentro del tope diario de preguntas. Se responde a Meta primero y la IA después.
   Menú del día (Premium, api/wa_menu.php): botones "Opciones de hoy" / "Silenciar hoy", filas de la lista, la ubicación
   mandada por el chat y textos cortos como "granizo viento 15 km" o "silenciar". Las preguntas siguen yendo al asistente. */
require __DIR__ . '/_comun.php';
$f = dir_privado() . '/whatsapp.json';
$cfg = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: text/plain');
    if (($_GET['hub_mode'] ?? '') === 'subscribe' && !empty($cfg['verify_token']) && hash_equals($cfg['verify_token'], (string)($_GET['hub_verify_token'] ?? ''))) {
        echo $_GET['hub_challenge'] ?? ''; exit;
    }
    http_response_code(403); echo 'no'; exit;
}
$raw = file_get_contents('php://input') ?: '';
function wa_log($r) { con_archivo('whatsapp_hits.json', function ($d) use ($r) { array_unshift($d, ['t' => time(), 'r' => $r]); return [array_slice($d, 0, 20), true]; }); }
if (!empty($cfg['app_secret'])) {   // firma de Meta: descarta pedidos que no vienen de WhatsApp
    $sig = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
    if (!hash_equals('sha256=' . hash_hmac('sha256', $raw, $cfg['app_secret']), $sig)) { wa_log('firma_invalida'); salir(['ok' => false], 403); }
}
$j = json_decode($raw, true) ?: [];
wa_log('ok ' . substr(implode(',', array_map(function ($e) { return implode('+', array_map(function ($c) { return ($c['field'] ?? '') . ':' . (isset($c['value']['statuses']) ? 'st' : '') . (isset($c['value']['messages']) ? 'msg' : ''); }, $e['changes'] ?? [])); }, $j['entry'] ?? [])), 0, 120));

function responder($cfg, $para, $texto) {
    if (empty($cfg['token']) || empty($cfg['phone_number_id'])) return;
    $ch = curl_init((getenv('AVISOSUL_GRAPH_URL') ?: 'https://graph.facebook.com/v21.0/') . $cfg['phone_number_id'] . '/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cfg['token'], 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['messaging_product' => 'whatsapp', 'to' => $para, 'type' => 'text', 'text' => ['body' => $texto]])]);
    curl_exec($ch); curl_close($ch);
}
// estados de entrega (enviado, entregado, leido, fallido): se guardan los ultimos 40 para verlos en /admin
$est = [];
foreach (($j['entry'] ?? []) as $en) foreach (($en['changes'] ?? []) as $ch) foreach (($ch['value']['statuses'] ?? []) as $st) {
    $er = $st['errors'][0] ?? null;
    $est[] = ['t' => (int)($st['timestamp'] ?? time()), 'id' => (string)($st['id'] ?? ''), 'estado' => (string)($st['status'] ?? ''),
        'para' => substr(preg_replace('/\D+/', '', (string)($st['recipient_id'] ?? '')), -4),
        'error' => $er ? (($er['code'] ?? '') . ' ' . ($er['title'] ?? '') . ' ' . ($er['error_data']['details'] ?? '')) : null];
}
if ($est) con_archivo('whatsapp_estados.json', function ($d) use ($est) { $d = array_slice(array_merge($est, $d), 0, 40); return [$d, true]; });
$IA = [];   // preguntas para el asistente: se contestan después de responderle a Meta
foreach (($j['entry'] ?? []) as $en) foreach (($en['changes'] ?? []) as $ch) foreach (($ch['value']['messages'] ?? []) as $m) {
    $de = preg_replace('/\D+/', '', (string)($m['from'] ?? ''));
    $orig = trim((string)($m['text']['body'] ?? ''));
    $txt = strtoupper($orig);
    // Meta reintenta si tardamos: un mismo mensaje se procesa una sola vez
    $mid = (string)($m['id'] ?? '');
    if ($mid !== '' && con_archivo('whatsapp_ids.json', function ($d) use ($mid) { if (in_array($mid, $d, true)) return [$d, true]; $d[] = $mid; return [array_slice($d, -300), false]; })) continue;
    // botones del aviso (plantilla: type button; mensaje interactivo: button_reply): seguimiento de la tormenta
    $pl = (string)($m['button']['payload'] ?? ($m['interactive']['button_reply']['id'] ?? ($m['interactive']['list_reply']['id'] ?? '')));
    if ($de && $pl !== '') { require_once __DIR__ . '/wa_menu.php'; if (wm_boton($cfg, $de, $pl) || ws_boton($cfg, $de, $pl)) continue; }
    if ($de && ($m['type'] ?? '') === 'location' && isset($m['location']['latitude'])) { require_once __DIR__ . '/wa_menu.php'; if (wm_ubicacion($cfg, $de, $m['location']['latitude'], $m['location']['longitude'] ?? 0)) continue; }
    if ($de && $txt !== '' && preg_match('/^\s*(APAGAR|DESLIGAR|BASTA)\b/', $txt)) { require_once __DIR__ . '/wa_seguir.php'; if (ws_texto_entrante($cfg, $de, $txt)) continue; }
    if ($de && $txt === '' && ($m['type'] ?? '') !== 'text') { $IA[] = ['de' => $de, 'q' => null]; continue; }   // audio, foto, ubicación…
    if (!$de || $txt === '') continue;
    $res = con_archivo('whatsapp_inscritos.json', function ($d) use ($de, $txt) {
        // WhatsApp a veces informa los celulares de Brasil sin el 9 inicial: se prueba con y sin el 9
        $claves = [$de];
        if (strlen($de) === 12 && substr($de, 0, 2) === '55') $claves[] = substr($de, 0, 4) . '9' . substr($de, 4);
        if (strlen($de) === 13 && substr($de, 0, 2) === '55') $claves[] = substr($de, 0, 4) . substr($de, 5);
        $k = null; foreach ($claves as $c) if (isset($d[$c])) { $k = $c; break; }
        if (preg_match('/\b(PARAR|SAIR|STOP|CANCELAR)\b/', $txt)) { if ($k) unset($d[$k]); return [$d, $k ? 'parou' : 'nada']; }
        if (preg_match('/ATIVAR\s*(\d{4})/', $txt, $mm)) {
            if ($k && hash_equals($d[$k]['codigo'], $mm[1])) { $d[$k]['estado'] = 'ativo'; $d[$k]['ativado'] = time(); return [$d, 'ativo:' . $d[$k]['lang']]; }
            return [$d, 'codigo'];
        }
        if ($k && ($d[$k]['estado'] ?? '') === 'ativo') return [$d, 'ia:' . $k];
        return [$d, 'nada'];
    });
    if (strpos($res, 'ia:') === 0) { require_once __DIR__ . '/wa_menu.php'; if (wm_texto($cfg, $de, $orig)) continue; }
    if (strpos($res, 'ia:') === 0) { $IA[] = ['de' => $de, 'k' => substr($res, 3), 'q' => mb_substr($orig, 0, 500)]; continue; }
    $es = substr($res, -2) === 'es';
    if (strpos($res, 'ativo') === 0) responder($cfg, $de, $es ? "✅ Listo. Vas a recibir aquí los avisos oficiales para tu zona. Para dejar de recibirlos, escribí PARAR." : "✅ Pronto! Você vai receber aqui os avisos oficiais da sua região. Para parar, escreva PARAR.");
    elseif ($res === 'parou') { require_once __DIR__ . '/wa_seguir.php'; ws_cortar_todo($de); }
    if ($res === 'parou') responder($cfg, $de, "Feito: você não vai mais receber avisos do Aviso Sul. / Listo: no vas a recibir más avisos.");
    elseif ($res === 'codigo') responder($cfg, $de, "Código não encontrado. Abra o Aviso Sul, toque em Ajustes > WhatsApp e tente de novo.");
}
if (!$IA) salir(['ok' => true]);

/* ---- asistente con IA por WhatsApp ---- */
http_response_code(200); echo json_encode(['ok' => true]);
ignore_user_abort(true); @set_time_limit(120);
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request(); else { @ob_end_flush(); flush(); }
require_once __DIR__ . '/asistente.php';
$acfg = as_cfg();
if (!as_activo($acfg)) exit;
$ins = json_decode(@file_get_contents(dir_privado() . '/whatsapp_inscritos.json') ?: '{}', true) ?: [];
$prem = json_decode(@file_get_contents(dir_privado() . '/premium.json') ?: '{}', true) ?: [];
foreach ($IA as $p) {
    $x = isset($p['k']) ? ($ins[$p['k']] ?? null) : null;
    if (!$x) { foreach ($ins as $k => $y) if ($k === $p['de'] || substr($k, -8) === substr($p['de'], -8)) { $x = $y; break; } }
    if (!$x || ($x['estado'] ?? '') !== 'ativo') continue;   // números que no están inscriptos: no se contesta
    $es = ($x['lang'] ?? 'pt') === 'es';
    if ($p['q'] === null) { responder($cfg, $p['de'], $es ? 'Por ahora solo leo mensajes de texto. Escribime tu pregunta sobre el tiempo 🙂' : 'Por enquanto só leio mensagens de texto. Escreva sua pergunta sobre o tempo 🙂'); continue; }
    $em = (string)($x['email'] ?? '');
    if (!$em || (int)($prem[$em]['hasta'] ?? 0) <= time()) { responder($cfg, $p['de'], $es ? 'El asistente del tiempo con IA es parte de Premium. Lo activás desde la app: https://avisosul.com/app/#premium' : 'O assistente do tempo com IA faz parte do Premium. Ative pelo app: https://avisosul.com/app/#premium'); continue; }
    $u = as_usuario($em); $r = as_reservar($acfg, $u);
    if ($r[0]) { responder($cfg, $p['de'], $r[0] === 'tope'
        ? ($es ? 'Llegaste a las ' . as_tope_usuario($acfg) . ' preguntas de hoy. Mañana tenés de nuevo. Los avisos oficiales te siguen llegando igual.' : 'Você chegou às ' . as_tope_usuario($acfg) . ' perguntas de hoje. Amanhã tem de novo. Os avisos oficiais continuam chegando.')
        : ($es ? 'El asistente está con mucha demanda hoy. Probá más tarde.' : 'O assistente está com muita procura hoje. Tente mais tarde.')); continue; }
    // su punto guardado: rayos cerca y hora estimada de llegada de la tormenta
    $la = (float)($x['lat'] ?? 0); $lo = (float)($x['lon'] ?? 0); $pant = "Canal: WhatsApp (respondé en texto plano, sin asteriscos ni markdown).";
    if ($la || $lo) {
        $pant .= "\nUbicación guardada de la persona para los avisos (aprox.): " . round($la, 3) . ', ' . round($lo, 3) . '.';
        $ry = rayos_datos();
        if ($ry && time() - (int)($ry['ultimo'] ?? 0) <= 45 * 60) {
            $k = cos(deg2rad($la)); $n = 0; $min = null;
            foreach ($ry['rayos'] ?? [] as $q) { $km = hypot(($q[0] - $la) * 111, ($q[1] - $lo) * 111 * $k); if ($km <= 30) { $n++; $min = $min === null ? $km : min($min, $km); } }
            $pant .= $n ? "\nRayos a menos de 30 km de su ubicación en los últimos 15 min: $n (el más cercano a " . round($min) . ' km).' : "\nSin rayos a menos de 30 km de su ubicación en los últimos 15 min.";
            $ll = ll_estimar($la, $lo, $ry['tormentas'] ?? []);
            if ($ll) $pant .= !empty($ll['ya']) ? "\nHay una tormenta encima de su ubicación ahora." : "\nEstimación (no certeza): una tormenta podría llegar a su ubicación en unos {$ll['min']} min.";
        }
    }
    [$txt, $err, $uso] = as_preguntar($acfg, $p['q'], preg_replace('/[^a-z0-9]/', '', (string)($x['cidade'] ?? '')), $es ? 'es' : 'pt', $pant, []);
    as_registrar($u, $uso, $err && $err !== 'refusal' ? $err : null);
    if ($txt === null) { as_devolver($u); responder($cfg, $p['de'], $err === 'refusal'
        ? ($es ? 'Solo puedo ayudarte con el tiempo y la seguridad ante tormentas.' : 'Só posso ajudar com o tempo e a segurança em tempestades.')
        : ($es ? 'No pude responder ahora. Probá de nuevo en un rato.' : 'Não consegui responder agora. Tente de novo daqui a pouco.')); continue; }
    responder($cfg, $p['de'], str_replace(['**', '__'], '', $txt));
}
exit;
