<?php
/* Aviso Sul — seguimiento por WhatsApp después de un aviso (ida y vuelta con botones).
   1. El aviso sale como plantilla con 3 botones: "Avisame a 5 km", "Contame cada 20 min", "Apagar este aviso".
      Cada botón lleva un payload "AS|S5|id", "AS|S20|id" o "AS|OFF|id"; id apunta a whatsapp_botones.json
      (teléfono, punto, lugar, título y vigencia del aviso). Lo registra quien manda el aviso.
   2. Al tocar un botón, el webhook (whatsapp_webhook.php) llama a ws_boton(): guarda el seguimiento en
      whatsapp_seguimientos.json y contesta en el momento con el estado de la tormenta (mensaje de servicio, gratis).
   3. La tarea de cada 10 minutos corre este archivo por consola (php api/wa_seguir.php): ws_ronda() manda lo que toca.
      Modo 5 km: avisa una sola vez cuando cae un rayo a 5 km o menos, y termina.
      Modo 20 min: estado cada 20 minutos; termina cuando la tormenta se aleja (2 controles seguidos sin nada a 60 km),
      a las 3 horas o a los 8 mensajes.
   Todo va dentro de las 24 h desde que la persona tocó el botón (ventana de servicio de Meta: no se cobra).
   Con datos de rayos de más de 45 minutos no se manda nada.   --prueba muestra lo que mandaría sin enviar. */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/llegada.php';   // trae rayos.php

const WS_TOPE = 8;            // mensajes por seguimiento
const WS_VENTANA = 23 * 3600; // un poco menos que las 24 h de Meta

function ws_cfg() { $f = dir_privado() . '/whatsapp.json'; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function ws_url() { return getenv('AVISOSUL_GRAPH_URL') ?: 'https://graph.facebook.com/v21.0/'; }
function ws_graph($cfg, $cuerpo) {
    if (!empty($GLOBALS['WS_PRUEBA'])) { echo 'PRUEBA -> ' . json_encode($cuerpo, JSON_UNESCAPED_UNICODE) . "\n"; return [200, []]; }
    if (empty($cfg['token']) || empty($cfg['phone_number_id'])) return [0, ['error' => ['message' => 'falta_config']]];
    $ch = curl_init(ws_url() . $cfg['phone_number_id'] . '/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cfg['token'], 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['messaging_product' => 'whatsapp'] + $cuerpo, JSON_UNESCAPED_UNICODE)]);
    $r = curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$cod, json_decode((string)$r, true) ?: []];
}
function ws_mismo_tel($a, $b) { $a = preg_replace('/\D/', '', (string)$a); $b = preg_replace('/\D/', '', (string)$b); return $a !== '' && substr($a, -8) === substr($b, -8); }
/* ¿El número recibe el aviso con botones? Por ahora solo los de prueba (botones_para), salvo que se encienda para todos. */
function ws_con_botones($cfg, $tel) {
    if (!empty($cfg['botones_todos'])) return true;
    foreach ((array)($cfg['botones_para'] ?? []) as $t) if (ws_mismo_tel($t, $tel)) return true;
    return false;
}
/* Registra el aviso que lleva botones y devuelve el id que va en los payloads. */
function ws_registrar($tel, $la, $lo, $lugar, $titulo, $hasta, $lang) {
    $id = bin2hex(random_bytes(5));
    con_archivo('whatsapp_botones.json', function ($d) use ($id, $tel, $la, $lo, $lugar, $titulo, $hasta, $lang) {
        $d = array_filter($d, fn($x) => ($x['t'] ?? 0) > time() - 2 * 86400);   // se olvidan a los 2 días
        $d[$id] = ['tel' => (string)$tel, 'lat' => (float)$la, 'lon' => (float)$lo, 'lugar' => (string)$lugar, 'titulo' => (string)$titulo,
            'hasta' => (int)$hasta, 'lang' => ws_lang($lang), 't' => time()];
        return [$d, null];
    });
    return $id;
}
/* Texto según el idioma guardado: es, pt, en (Hail Ahead) o fr (Montréal/Québec). $lg viene de whatsapp_botones/seguimientos. */
function ws_t($lg, $es, $pt, $en, $fr = null) { return ['es' => $es, 'pt' => $pt, 'en' => $en, 'fr' => $fr ?? $en][$lg] ?? $pt; }
function ws_lang($l) { return in_array($l, ['es', 'pt', 'en', 'fr'], true) ? $l : 'pt'; }
function ws_textos($es) {
    if ($es === 'en') return ['S5' => 'Alert me within 5 km', 'S20' => 'Updates every 20 min', 'OFF' => 'Turn off this alert'];
    if ($es === 'fr') return ['S5' => 'Prévenez-moi à 5 km', 'S20' => 'Le point aux 20 min', 'OFF' => 'Couper cette alerte'];
    return $es === 'es' ? ['S5' => 'Avisame a 5 km', 'S20' => 'Contame cada 20 min', 'OFF' => 'Apagar este aviso']
               : ['S5' => 'Me avise a 5 km', 'S20' => 'Conte a cada 20 min', 'OFF' => 'Desligar este aviso'];
}
/* Componentes de botones para la plantilla (van junto al body). */
function ws_comp_botones($id) {
    $c = []; foreach (['S5', 'S20', 'OFF'] as $i => $k) $c[] = ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => (string)$i, 'parameters' => [['type' => 'payload', 'payload' => "AS|$k|$id"]]];
    return $c;
}
/* Mensaje con botones dentro de la ventana de 24 h (gratis). $cuales: claves de ws_textos. */
function ws_mandar_botones($cfg, $to, $texto, $id, $es, $cuales) {
    $tx = ws_textos($es); $bs = [];
    foreach ($cuales as $k) $bs[] = ['type' => 'reply', 'reply' => ['id' => "AS|$k|$id", 'title' => $tx[$k]]];
    return ws_graph($cfg, ['to' => $to, 'type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => mb_substr($texto, 0, 1024)], 'action' => ['buttons' => $bs]]]);
}
function ws_texto($cfg, $to, $texto) { return ws_graph($cfg, ['to' => $to, 'type' => 'text', 'text' => ['body' => $texto]]); }
function ws_hora($t = null, $tz = null) {   // hora de la ciudad del aviso (EE.UU.: 3:05 PM CST); sin zona, la de Argentina
    try { $z = new DateTimeZone($tz ?: 'America/Argentina/Buenos_Aires'); } catch (Exception $e) { $z = new DateTimeZone('America/Argentina/Buenos_Aires'); }
    $d = (new DateTime('@' . ($t ?? time())))->setTimezone($z);
    return !$tz ? $d->format('H:i') : (strpos($tz, 'America/') === 0 && !in_array($tz, ['America/Toronto', 'America/Vancouver', 'America/Edmonton', 'America/Winnipeg', 'America/Regina', 'America/Halifax'], true) ? $d->format('g:i A T') : $d->format('H:i T'));
}

/* Qué pasa ahora en el punto: rayos cerca y llegada estimada. null si los datos de rayos están viejos. */
function ws_mirar($la, $lo) {
    $ry = $GLOBALS['WS_RAYOS'] ?? rayos_todos();
    if (!$ry || time() - (int)($ry['ultimo'] ?? 0) > 45 * 60) return null;
    $k = cos(deg2rad($la)); $n30 = 0; $n60 = 0; $min = null;
    foreach ($ry['rayos'] ?? [] as $q) {
        $km = hypot(($q[0] - $la) * 111, ($q[1] - $lo) * 111 * $k);
        if ($km <= 60) { $n60++; $min = $min === null ? $km : min($min, $km); }
        if ($km <= 30) $n30++;
    }
    return ['n30' => $n30, 'n60' => $n60, 'min' => $min, 'll' => ll_estimar($la, $lo, $ry['tormentas'] ?? [])];
}
function ws_estado_txt($m, $lugar, $es, $tz = null) {
    $s = '⛈ ' . $lugar . ', ' . ws_hora(null, $tz) . "\n";
    if ($m === null) return $s . (ws_t($es, 'No tengo datos frescos del satélite en este momento. Te escribo apenas vuelvan.', 'Estou sem dados recentes do satélite agora. Escrevo assim que voltarem.', 'I have no fresh satellite data right now. I will write as soon as it is back.', 'Je n’ai pas de données satellite récentes pour le moment. Je vous écris dès leur retour.'));
    if ($m['n30']) $s .= (ws_t($es, "Rayos a menos de 30 km (últimos 15 min): {$m['n30']}, el más cercano a ", "Raios a menos de 30 km (últimos 15 min): {$m['n30']}, o mais perto a ", "Lightning within 30 km / 19 mi (last 15 min): {$m['n30']}, the closest at ", "Éclairs à moins de 30 km (15 dernières min) : {$m['n30']}, le plus proche à ")) . round($m['min']) . " km.\n";
    elseif ($m['n60']) $s .= (ws_t($es, 'Rayos entre 30 y 60 km, el más cercano a ', 'Raios entre 30 e 60 km, o mais perto a ', 'Lightning 30 to 60 km away, the closest at ', 'Éclairs entre 30 et 60 km, le plus proche à ')) . round($m['min']) . " km.\n";
    else $s .= (ws_t($es, "Sin rayos a menos de 60 km.\n", "Sem raios a menos de 60 km.\n", "No lightning within 60 km / 37 mi.\n", "Aucun éclair à moins de 60 km.\n"));
    $ll = $m['ll'];
    if ($ll && !empty($ll['ya'])) $s .= ws_t($es, 'La tormenta está encima ahora. Quedate bajo techo.', 'A tempestade está em cima agora. Fique abrigado.', 'The storm is overhead now. Stay indoors.', 'L’orage est sur vous. Restez à l’intérieur.');
    elseif ($ll) $s .= (ws_t($es, 'Podría llegar en unos ', 'Pode chegar em uns ', 'It could arrive in about ', 'Il pourrait arriver dans environ ')) . max(5, $ll['min']) . ' min' . (!empty($ll['vel']) ? (ws_t($es, ', avanza a ', ', avança a ', ', moving at ', ', à ')) . round($ll['vel']) . ' km/h' : '') . (ws_t($es, ' (estimación).', ' (estimativa).', ' (estimate).', ' (estimation).'));
    else $s .= ws_t($es, 'Por ahora no viene ninguna tormenta hacia acá.', 'Por enquanto nenhuma tempestade vem para cá.', 'For now no storm is heading this way.', 'Pour l’instant, aucun orage ne se dirige vers vous.');
    return $s;
}

/* Botón tocado (desde el webhook). Devuelve true si era nuestro. */
function ws_boton($cfg, $de, $payload) {
    if (!preg_match('/^AS\|(S5|S20|OFF)\|([a-f0-9]{6,20})$/', (string)$payload, $mm)) return false;
    [, $modo, $id] = $mm;
    $b = json_decode(@file_get_contents(dir_privado() . '/whatsapp_botones.json') ?: '{}', true)[$id] ?? null;
    if (!$b || !ws_mismo_tel($b['tel'], $de)) { ws_texto($cfg, $de, strpos((string)$de, '1') === 0 || strpos((string)$de, '27') === 0 ? 'This button is no longer available.' : 'Este botón ya no está disponible. / Este botão não está mais disponível.'); return true; }
    $es = ws_lang($b['lang'] ?? 'pt');
    if ($modo === 'OFF') {
        con_archivo('whatsapp_seguimientos.json', function ($d) use ($de) { foreach ($d as $k => $x) if (ws_mismo_tel($k, $de)) unset($d[$k]); return [$d, null]; });
        con_archivo('whatsapp_botones.json', function ($d) use ($id) { if (isset($d[$id])) $d[$id]['off'] = time(); return [$d, null]; });
        ws_texto($cfg, $de, ws_t($es, '🔕 Listo, no te escribo más por este aviso. Si sale uno nuevo para tu zona te llega igual.', '🔕 Pronto, não escrevo mais sobre este aviso. Se sair um novo para sua região, ele chega normalmente.', '🔕 Done, no more messages about this alert. If a new one comes for your area, you will still get it.', '🔕 C’est fait, plus de messages pour cette alerte. Si une nouvelle alerte touche votre secteur, vous la recevrez.'));
        return true;
    }
    $dur = $modo === 'S5' ? 6 * 3600 : 3 * 3600;
    $seg = ['modo' => $modo === 'S5' ? '5' : '20', 'id' => $id, 'lat' => $b['lat'], 'lon' => $b['lon'], 'lugar' => $b['lugar'], 'titulo' => $b['titulo'], 'tz' => $b['tz'] ?? null,
        'lang' => $b['lang'], 'desde' => time(), 'hasta' => time() + $dur, 'n' => 0, 'ult' => time(), 'calma' => 0, 'user_t' => time()];
    con_archivo('whatsapp_seguimientos.json', function ($d) use ($de, $seg) { foreach ($d as $k => $x) if (ws_mismo_tel($k, $de)) unset($d[$k]); $d[$de] = $seg; return [$d, null]; });
    $m = ws_mirar($b['lat'], $b['lon']);
    $ok = $modo === 'S5'
        ? (ws_t($es, "👍 Te aviso cuando caigan rayos a 5 km o menos de {$b['lugar']} (durante las próximas 6 horas).", "👍 Aviso quando caírem raios a 5 km ou menos de {$b['lugar']} (nas próximas 6 horas).", "👍 I will tell you when lightning strikes within 5 km (3 mi) of {$b['lugar']} (over the next 6 hours).", "👍 Je vous préviens si des éclairs tombent à 5 km ou moins de {$b['lugar']} (dans les 6 prochaines heures)."))
        : (ws_t($es, "👍 Te cuento cómo viene cada 20 minutos, hasta que la tormenta se aleje (máximo 3 horas).", "👍 Conto como está a cada 20 minutos, até a tempestade se afastar (no máximo 3 horas).", "👍 I will update you every 20 minutes until the storm moves away (3 hours max).", "👍 Je vous fais le point toutes les 20 minutes jusqu’à ce que l’orage s’éloigne (3 heures maximum)."));
    ws_mandar_botones($cfg, $de, $ok . "\n\n" . ws_estado_txt($m, $b['lugar'], $es, $b['tz'] ?? null), $id, $es, $modo === 'S5' ? ['S20', 'OFF'] : ['S5', 'OFF']);
    return true;
}
/* Texto escrito: APAGAR/DESLIGAR corta el seguimiento en curso. Devuelve true si lo usó. */
function ws_texto_entrante($cfg, $de, $txt) {
    if (!preg_match('/^\s*(APAGAR|DESLIGAR|BASTA|OFF|ARRET|ARRÊT)\b/u', mb_strtoupper($txt))) return false;
    $habia = con_archivo('whatsapp_seguimientos.json', function ($d) use ($de) { $h = false; foreach ($d as $k => $x) if (ws_mismo_tel($k, $de)) { unset($d[$k]); $h = $x; } return [$d, $h]; });
    if (!$habia) return false;
    ws_texto($cfg, $de, ws_t(ws_lang($habia['lang'] ?? 'pt'), '🔕 Listo, corté el seguimiento.', '🔕 Pronto, parei o acompanhamento.', '🔕 Done, tracking stopped.', '🔕 C’est fait, suivi arrêté.'));
    return true;
}
function ws_cortar_todo($de) { con_archivo('whatsapp_seguimientos.json', function ($d) use ($de) { foreach ($d as $k => $x) if (ws_mismo_tel($k, $de)) unset($d[$k]); return [$d, null]; }); }

/* Ronda de la tarea programada. */
function ws_ronda() {
    $cfg = ws_cfg(); $prueba = !empty($GLOBALS['WS_PRUEBA']);
    if (!$prueba && (empty($cfg['token']) || empty($cfg['phone_number_id']))) { echo "seguimiento: apagado (falta configuracion)\n"; return; }
    if (!file_exists(dir_privado() . '/whatsapp_seguimientos.json')) { echo "seguimiento: nada\n"; return; }
    $env = 0; $fin = 0;
    $lista = json_decode(file_get_contents(dir_privado() . '/whatsapp_seguimientos.json'), true) ?: [];
    $cambios = [];
    foreach ($lista as $tel => $s) {
        $tel = (string)$tel; $es = ws_lang($s['lang'] ?? 'pt'); $ahora = time();
        if ($ahora - (int)$s['user_t'] > WS_VENTANA || $s['n'] >= WS_TOPE) { $cambios[$tel] = null; $fin++; continue; }   // sin ventana: se corta callado
        if ($ahora > (int)$s['hasta']) {
            ws_mandar_botones($cfg, $tel, ws_t($es, "⏱ Terminó el seguimiento de {$s['lugar']}. Si querés seguir, tocá abajo.", "⏱ Terminou o acompanhamento de {$s['lugar']}. Se quiser continuar, toque abaixo.", "⏱ Tracking for {$s['lugar']} has ended. To keep going, tap below.", "⏱ Le suivi pour {$s['lugar']} est terminé. Pour continuer, touchez ci-dessous."), $s['id'], $es, ['S5', 'S20']);
            $cambios[$tel] = null; $fin++; continue;
        }
        $m = ws_mirar($s['lat'], $s['lon']);
        if ($m === null) continue;   // datos viejos: no se dice nada
        if ($s['modo'] === '5') {
            if ($m['min'] !== null && $m['min'] <= 5) {
                ws_mandar_botones($cfg, $tel, (ws_t($es, "⚡ ¡Rayos a 5 km o menos de {$s['lugar']}! Entrá a un lugar cerrado y alejate de ventanas.\n\n", "⚡ Raios a 5 km ou menos de {$s['lugar']}! Entre em um lugar fechado e fique longe das janelas.\n\n", "⚡ Lightning within 5 km (3 mi) of {$s['lugar']}! Get inside and stay away from windows.\n\n", "⚡ Éclairs à 5 km ou moins de {$s['lugar']} ! Mettez-vous à l’abri et éloignez-vous des fenêtres.\n\n")) . ws_estado_txt($m, $s['lugar'], $es, $s['tz'] ?? null), $s['id'], $es, ['S20', 'OFF']);
                $cambios[$tel] = null; $env++;
            }
            continue;
        }
        // modo 20 min
        $calma = (!$m['n60'] && !$m['ll']) ? $s['calma'] + 1 : 0;
        if ($calma >= 2) {
            ws_texto($cfg, $tel, ws_t($es, "✅ La tormenta se alejó de {$s['lugar']}. Dejo de escribirte por este aviso.", "✅ A tempestade se afastou de {$s['lugar']}. Paro de escrever sobre este aviso.", "✅ The storm has moved away from {$s['lugar']}. I will stop writing about this alert.", "✅ L’orage s’est éloigné de {$s['lugar']}. J’arrête de vous écrire pour cette alerte."));
            $cambios[$tel] = null; $env++; continue;
        }
        if ($ahora - (int)$s['ult'] >= 19 * 60) {
            ws_mandar_botones($cfg, $tel, ws_estado_txt($m, $s['lugar'], $es, $s['tz'] ?? null), $s['id'], $es, ['S5', 'OFF']);
            $cambios[$tel] = ['ult' => $ahora, 'n' => $s['n'] + 1, 'calma' => $calma]; $env++;
        } else $cambios[$tel] = ['calma' => $calma];
    }
    if ($cambios && !$prueba) con_archivo('whatsapp_seguimientos.json', function ($d) use ($cambios, $lista) {
        foreach ($cambios as $tel => $c) {
            if (!isset($d[$tel]) || ($d[$tel]['desde'] ?? 0) !== ($lista[$tel]['desde'] ?? -1)) continue;   // lo cambió un botón mientras tanto
            if ($c === null) unset($d[$tel]); else $d[$tel] = $c + $d[$tel];
        }
        return [$d, null];
    });
    echo "seguimiento: $env mensajes, $fin terminados, " . (count($lista) - $fin) . " activos\n";
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $GLOBALS['WS_PRUEBA'] = in_array('--prueba', $argv, true);
    if ($f = getenv('AVISOSUL_RAYOS_PRUEBA')) $GLOBALS['WS_RAYOS'] = json_decode(file_get_contents($f), true);
    ws_ronda();
}
