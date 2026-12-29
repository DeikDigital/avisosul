<?php
/* Aviso Sul — webhook de la API de WhatsApp (Meta).
   GET: verificacion de Meta (hub.challenge). POST: mensajes entrantes.
   "ATIVAR 1234" activa la inscripcion; "PARAR", "SAIR" o "STOP" la cancela. Responde con un mensaje de servicio (gratis).
   Cualquier otro texto de un inscripto activo con Premium lo contesta el asistente del tiempo con IA (api/asistente.php),
   con su ubicación guardada y su ciudad, dentro del tope diario de preguntas. Se responde a Meta primero y la IA después. */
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
    $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
    if (!empty($r['error'])) {   // no salió: se anota para que lo vea el control de la tarea
        $c = (int)($r['error']['code'] ?? 0); $m = (string)($r['error']['error_data']['details'] ?? ($r['error']['message'] ?? ''));
        error_log("Aviso Sul WhatsApp: respuesta rechazada $c $m"); wa_salud_anotar([['id' => '', 'estado' => 'failed', 't' => time(), 'codigo' => $c, 'msg' => $m]]);
    }
}
/* Texto en el idioma de la persona. */
function wt($lg, $es, $pt, $en, $fr) { return ['es' => $es, 'en' => $en, 'fr' => $fr][$lg] ?? $pt; }
/* Baja: solo si el mensaje entero es el pedido. "¿Cuándo va a parar la lluvia?" es una pregunta para Nimbus (hasta el 29/12/2026 daba de baja). */
function wa_es_baja($txt) {
    $t = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $txt));
    return (bool)preg_match('/^(?:(?:QUIERO|QUERO|POR FAVOR|PLEASE) )?(?:PARAR|PARE|SAIR|SALIR|STOP|CANCELAR|BAJA|UNSUBSCRIBE|ARRET|ARRÊT)(?: (?:DE|RECIBIR|RECEBER|OS|LOS|LAS|AS|MIS|MAIS|MÁS|AVISOS?|ALERTAS?|ALERTS?|WHATSAPP|POR FAVOR|PLEASE|AVISO SUL|ALERTA SUR|HAIL AHEAD))*$/u', $t);
}
// estados de entrega (enviado, entregado, leido, fallido): se guardan los ultimos 200 para verlos en /admin
$est = []; $sal = [];
foreach (($j['entry'] ?? []) as $en) foreach (($en['changes'] ?? []) as $ch) foreach (($ch['value']['statuses'] ?? []) as $st) {
    $er = $st['errors'][0] ?? null;
    $sal[] = ['id' => (string)($st['id'] ?? ''), 'estado' => (string)($st['status'] ?? ''), 't' => (int)($st['timestamp'] ?? time()), 'codigo' => (int)($er['code'] ?? 0),
        'msg' => (string)($er['error_data']['details'] ?? ($er['title'] ?? ''))];
    $est[] = ['t' => (int)($st['timestamp'] ?? time()), 'id' => (string)($st['id'] ?? ''), 'estado' => (string)($st['status'] ?? ''),
        'para' => substr(preg_replace('/\D+/', '', (string)($st['recipient_id'] ?? '')), -4),
        'error' => $er ? (($er['code'] ?? '') . ' ' . ($er['title'] ?? '') . ' ' . ($er['error_data']['details'] ?? '')) : null];
}
if ($est) con_archivo('whatsapp_estados.json', function ($d) use ($est) { $d = array_slice(array_merge($est, $d), 0, 200); return [$d, true]; });
if ($sal) wa_salud_anotar($sal);
$IA = [];   // preguntas para el asistente: se contestan después de responderle a Meta
foreach (($j['entry'] ?? []) as $en) foreach (($en['changes'] ?? []) as $ch) foreach (($ch['value']['messages'] ?? []) as $m) {
    $de = preg_replace('/\D+/', '', (string)($m['from'] ?? ''));
    $orig = trim((string)($m['text']['body'] ?? ''));
    $txt = mb_strtoupper($orig);
    // Meta reintenta si tardamos: un mismo mensaje se procesa una sola vez
    $mid = (string)($m['id'] ?? '');
    if ($mid !== '' && con_archivo('whatsapp_ids.json', function ($d) use ($mid) { if (in_array($mid, $d, true)) return [$d, true]; $d[] = $mid; return [array_slice($d, -300), false]; })) continue;
    // botones del aviso (plantilla: type button; mensaje interactivo: button_reply): seguimiento de la tormenta
    $pl = (string)($m['button']['payload'] ?? ($m['interactive']['button_reply']['id'] ?? ''));
    if ($de && $pl !== '') { require_once __DIR__ . '/wa_seguir.php'; if (ws_boton($cfg, $de, $pl)) continue; }
    if ($de && $txt !== '' && preg_match('/^\s*(APAGAR|DESLIGAR|BASTA)\b/', $txt)) { require_once __DIR__ . '/wa_seguir.php'; if (ws_texto_entrante($cfg, $de, $txt)) continue; }
    if ($de && $txt === '' && ($m['type'] ?? '') !== 'text') { $IA[] = ['de' => $de, 'q' => null]; continue; }   // audio, foto, ubicación…
    if (!$de || $txt === '') continue;
    $res = con_archivo('whatsapp_inscritos.json', function ($d) use ($de, $txt) {
        // WhatsApp a veces informa los celulares de Brasil sin el 9 inicial: se prueba con y sin el 9
        $claves = [$de];
        if (strlen($de) === 12 && substr($de, 0, 2) === '55') $claves[] = substr($de, 0, 4) . '9' . substr($de, 4);
        if (strlen($de) === 13 && substr($de, 0, 2) === '55') $claves[] = substr($de, 0, 4) . substr($de, 5);
        $k = null; foreach ($claves as $c) if (isset($d[$c])) { $k = $c; break; }
        $lg = $k ? (string)($d[$k]['lang'] ?? 'pt') : '';
        if (wa_es_baja($txt)) { if ($k) unset($d[$k]); return [$d, $k ? 'parou:' . $lg : 'nada']; }
        if (preg_match('/ATIVAR\s*(\d{4})/', $txt, $mm)) {
            if ($k && hash_equals($d[$k]['codigo'], $mm[1])) { $d[$k]['estado'] = 'ativo'; $d[$k]['ativado'] = time(); return [$d, 'ativo:' . $d[$k]['lang']]; }
            return [$d, 'codigo:' . $lg];
        }
        if ($k && ($d[$k]['estado'] ?? '') === 'ativo') return [$d, 'ia:' . $k];
        return [$d, 'nada'];
    });
    if (strpos($res, 'ia:') === 0) { $IA[] = ['de' => $de, 'k' => substr($res, 3), 'q' => mb_substr($orig, 0, 500)]; continue; }
    [$res, $lg] = array_pad(explode(':', $res, 2), 2, ''); $es = $lg === 'es';
    if (strpos($res, 'ativo') === 0) responder($cfg, $de, ['en' => "✅ Done. You will get official warnings for your area here. To stop them, write STOP.",
        'fr' => "✅ C'est fait. Vous recevrez ici les alertes officielles pour votre secteur. Pour arrêter, écrivez STOP."][$lg] ?? ($es ? "✅ Listo. Vas a recibir aquí los avisos oficiales para tu zona. Para dejar de recibirlos, escribí PARAR." : "✅ Pronto! Você vai receber aqui os avisos oficiais da sua região. Para parar, escreva PARAR."));
    elseif ($res === 'parou') { require_once __DIR__ . '/wa_seguir.php'; ws_cortar_todo($de); }
    if ($res === 'parou') responder($cfg, $de, wt($lg, "Listo: no vas a recibir más avisos. Si querés volver, activalo desde la app en Ajustes > WhatsApp.", "Feito: você não vai mais receber avisos. Se quiser voltar, ative pelo app em Ajustes > WhatsApp.", "Done: you will not get any more alerts. To come back, turn them on in the app under Settings > WhatsApp.", "C'est fait : vous ne recevrez plus d'alertes. Pour revenir, réactivez-les dans l'application."));
    elseif ($res === 'codigo') responder($cfg, $de, $lg === '' ? "Código não encontrado. Abra o app, toque em Ajustes > WhatsApp e tente de novo. / No encontramos ese código. Abrí la app, tocá Ajustes > WhatsApp y probá de nuevo." : wt($lg, "No encontramos ese código. Abrí la app, tocá Ajustes > WhatsApp y probá de nuevo.", "Código não encontrado. Abra o app, toque em Ajustes > WhatsApp e tente de novo.", "Code not found. Open the app, go to Settings > WhatsApp and try again.", "Code introuvable. Ouvrez l'application, puis Réglages > WhatsApp, et réessayez."));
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
    $lg = in_array($x['lang'] ?? '', ['es', 'pt', 'en', 'fr'], true) ? $x['lang'] : 'pt'; $slug = preg_replace('/[^a-z0-9]/', '', (string)($x['cidade'] ?? ''));
    if ($p['q'] === null) { responder($cfg, $p['de'], wt($lg, 'Por ahora solo leo mensajes de texto. Escribime tu pregunta sobre el tiempo 🙂', 'Por enquanto só leio mensagens de texto. Escreva sua pergunta sobre o tempo 🙂', 'For now I only read text messages. Write me your weather question 🙂', "Pour l'instant, je ne lis que les messages texte. Écrivez-moi votre question sur la météo 🙂")); continue; }
    $em = (string)($x['email'] ?? '');
    if (!$em || (int)($prem[$em]['hasta'] ?? 0) <= time()) { responder($cfg, $p['de'], wt($lg, 'El asistente del tiempo con IA es parte de Premium. Lo activás desde la app: https://avisosul.com/app/#premium', 'O assistente do tempo com IA faz parte do Premium. Ative pelo app: https://avisosul.com/app/#premium', 'The AI weather assistant is part of Premium. Turn it on in the app: https://hailahead.com/app/#premium', "L'assistant météo fait partie de Premium. Activez-le dans l'application : https://hailahead.com/app/#premium")); continue; }
    $u = as_usuario($em); $r = as_reservar($acfg, $u); $tu = as_tope_usuario($acfg);
    if ($r[0]) { responder($cfg, $p['de'], $r[0] === 'tope'
        ? wt($lg, "Llegaste a las $tu preguntas de hoy. Mañana tenés de nuevo. Los avisos te siguen llegando igual.", "Você chegou às $tu perguntas de hoje. Amanhã tem de novo. Os avisos continuam chegando.", "You have used today's $tu questions. You get more tomorrow. Your alerts keep coming as usual.", "Vous avez utilisé les $tu questions du jour. Vous en aurez d'autres demain. Vos alertes continuent d'arriver.")
        : wt($lg, 'El asistente está con mucha demanda hoy. Probá más tarde.', 'O assistente está com muita procura hoje. Tente mais tarde.', 'The assistant is very busy today. Please try later.', "L'assistant est très sollicité aujourd'hui. Réessayez plus tard.")); continue; }
    // su punto guardado: rayos cerca y hora estimada de llegada de la tormenta
    $la = (float)($x['lat'] ?? 0); $lo = (float)($x['lon'] ?? 0); $pant = "Canal: WhatsApp (respondé en texto plano, sin asteriscos ni markdown).";
    if ($la || $lo) {
        $pant .= "\nUbicación guardada de la persona para los avisos (aprox.): " . round($la, 3) . ', ' . round($lo, 3) . '.';
        $ry = as_rayos($slug);
        if ($ry && time() - (int)($ry['ultimo'] ?? 0) <= 45 * 60) {
            $k = cos(deg2rad($la)); $n = 0; $min = null;
            foreach ($ry['rayos'] ?? [] as $q) { $km = hypot(($q[0] - $la) * 111, ($q[1] - $lo) * 111 * $k); if ($km <= 30) { $n++; $min = $min === null ? $km : min($min, $km); } }
            $pant .= $n ? "\nRayos a menos de 30 km de su ubicación en los últimos 15 min: $n (el más cercano a " . round($min) . ' km).' : "\nSin rayos a menos de 30 km de su ubicación en los últimos 15 min.";
            $ll = ll_estimar($la, $lo, $ry['tormentas'] ?? []);
            if ($ll) $pant .= !empty($ll['ya']) ? "\nHay una tormenta encima de su ubicación ahora." : "\nEstimación (no certeza): una tormenta podría llegar a su ubicación en unos {$ll['min']} min.";
        }
    }
    [$txt, $err, $uso] = as_preguntar($acfg, $p['q'], $slug, $lg, $pant, []);
    as_registrar($u, $uso, $err && $err !== 'refusal' ? $err : null);
    if ($txt === null) { as_devolver($u); responder($cfg, $p['de'], $err === 'refusal'
        ? wt($lg, 'Solo puedo ayudarte con el tiempo y la seguridad ante tormentas.', 'Só posso ajudar com o tempo e a segurança em tempestades.', 'I can only help with weather and storm safety.', 'Je peux seulement vous aider sur la météo et la sécurité pendant les orages.')
        : wt($lg, 'No pude responder ahora. Probá de nuevo en un rato.', 'Não consegui responder agora. Tente de novo daqui a pouco.', 'I could not answer right now. Please try again in a while.', "Je n'ai pas pu répondre. Réessayez dans un moment.")); continue; }
    responder($cfg, $p['de'], str_replace(['**', '__'], '', $txt));
}
exit;
