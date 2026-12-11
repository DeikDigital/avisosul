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
   Todo va dentro de las 24 h desde que la persona tocó el botón (ventana de servicio de Meta). Desde el 1/10/2026 Meta
   cobra también estos mensajes: se cuentan en whatsapp_costos.json.
   "Avisame cerca" usa la distancia elegida hoy en el menú (api/wa_menu.php: 5, 15 o 30 km; 5 si no eligió).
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
    if ($cod >= 200 && $cod < 300) ws_contar(($cuerpo['type'] ?? '') === 'template' ? 'plantilla' : 'servicio');
    return [$cod, json_decode((string)$r, true) ?: []];
}
/* Mensajes del día por tipo, para estimar el gasto en Meta (lo lee /admin/ y el reporte de costos). */
function ws_contar($tipo) {
    con_archivo('whatsapp_costos.json', function ($d) use ($tipo) {
        $dia = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
        $d[$dia][$tipo] = ($d[$dia][$tipo] ?? 0) + 1; ksort($d); return [array_slice($d, -60, null, true), true];
    });
}
/* ¿Tiene el menú del día? (api/wa_menu.php) */
function ws_con_menu($cfg, $tel) { return function_exists('wm_con_menu') && wm_con_menu($cfg, $tel); }
function ws_km($de) { return function_exists('wm_km_hoy') ? wm_km_hoy($de) : 5; }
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
            'hasta' => (int)$hasta, 'lang' => $lang === 'es' ? 'es' : 'pt', 't' => time()];
        return [$d, null];
    });
    return $id;
}
function ws_textos($es, $km = 5) {
    return $es ? ['S5' => "Avisame a $km km", 'S20' => 'Contame cada 20 min', 'OFF' => 'Apagar este aviso', 'MENU' => 'Opciones de hoy']
               : ['S5' => "Me avise a $km km", 'S20' => 'Conte a cada 20 min', 'OFF' => 'Desligar este aviso', 'MENU' => 'Opções de hoje'];
}
/* Componentes de botones para la plantilla (van junto al body). */
function ws_comp_botones($id) {
    $c = []; foreach (['S5', 'S20', 'OFF'] as $i => $k) $c[] = ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => (string)$i, 'parameters' => [['type' => 'payload', 'payload' => "AS|$k|$id"]]];
    return $c;
}
/* Mensaje con botones dentro de la ventana de 24 h (gratis). $cuales: claves de ws_textos. */
function ws_mandar_botones($cfg, $to, $texto, $id, $es, $cuales) {
    $tx = ws_textos($es, ws_km($to)); $bs = [];
    if (ws_con_menu($cfg, $to) && !in_array('MENU', $cuales, true)) $cuales = array_merge(array_slice($cuales, 0, 2), ['MENU']);   // el menú del día siempre a mano
    foreach (array_slice($cuales, 0, 3) as $k) $bs[] = ['type' => 'reply', 'reply' => ['id' => "AS|$k|$id", 'title' => $tx[$k]]];
    return ws_graph($cfg, ['to' => $to, 'type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => mb_substr($texto, 0, 1024)], 'action' => ['buttons' => $bs]]]);
}
function ws_texto($cfg, $to, $texto) { return ws_graph($cfg, ['to' => $to, 'type' => 'text', 'text' => ['body' => $texto]]); }
function ws_hora($t = null) { return (new DateTime('@' . ($t ?? time())))->setTimezone(new DateTimeZone('America/Argentina/Buenos_Aires'))->format('H:i'); }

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
function ws_estado_txt($m, $lugar, $es) {
    $s = '⛈ ' . $lugar . ' · ' . ws_hora() . "\n";
    if ($m === null) return $s . ($es ? 'Ahora no tengo datos frescos del satélite. Te escribo apenas vuelvan.' : 'Agora estou sem dados recentes do satélite. Escrevo assim que voltarem.');
    $km = $m['min'] !== null ? round($m['min']) : null;
    if ($m['n30']) $s .= '⚡ ' . ($es ? "{$m['n30']} rayos a menos de 30 km en los últimos 15 min. El más cerca, a $km km." : "{$m['n30']} raios a menos de 30 km nos últimos 15 min. O mais perto, a $km km.") . "\n";
    elseif ($m['n60']) $s .= '⚡ ' . ($es ? "Hay rayos entre 30 y 60 km. El más cerca, a $km km." : "Há raios entre 30 e 60 km. O mais perto, a $km km.") . "\n";
    else $s .= ($es ? 'Sin rayos a menos de 60 km.' : 'Sem raios a menos de 60 km.') . "\n";
    $ll = $m['ll'];
    if ($ll && !empty($ll['ya'])) $s .= $es ? '🏠 La tormenta está encima. Quedate bajo techo y lejos de las ventanas.' : '🏠 A tempestade está em cima. Fique abrigado e longe das janelas.';
    elseif ($ll) $s .= '⏱ ' . ($es ? 'Podría llegar en unos ' : 'Pode chegar em uns ') . max(5, $ll['min']) . ' min' . (!empty($ll['vel']) ? ($es ? ', viene a ' : ', vem a ') . round($ll['vel']) . ' km/h' : '') . ($es ? ' (es una estimación).' : ' (é uma estimativa).');
    else $s .= $es ? 'Por ahora ninguna tormenta viene para acá.' : 'Por enquanto nenhuma tempestade vem para cá.';
    return $s;
}

/* Botón tocado (desde el webhook). Devuelve true si era nuestro. */
function ws_boton($cfg, $de, $payload) {
    if (!preg_match('/^AS\|(S5|S20|OFF)\|([a-f0-9]{6,20})$/', (string)$payload, $mm)) return false;
    [, $modo, $id] = $mm;
    $b = json_decode(@file_get_contents(dir_privado() . '/whatsapp_botones.json') ?: '{}', true)[$id] ?? null;
    if (!$b || !ws_mismo_tel($b['tel'], $de)) { ws_texto($cfg, $de, 'Ese aviso ya terminó, así que este botón no hace nada. Si sale uno nuevo, te llega acá. / Esse aviso já terminou, então este botão não faz nada. Se sair um novo, ele chega aqui.'); return true; }
    $es = $b['lang'] === 'es'; $kmc = ws_km($de);
    if ($modo === 'OFF') {
        con_archivo('whatsapp_seguimientos.json', function ($d) use ($de) { foreach ($d as $k => $x) if (ws_mismo_tel($k, $de)) unset($d[$k]); return [$d, null]; });
        con_archivo('whatsapp_botones.json', function ($d) use ($id) { if (isset($d[$id])) $d[$id]['off'] = time(); return [$d, null]; });
        ws_texto($cfg, $de, $es ? '🔕 Listo, no te escribo más por este aviso. Si sale uno nuevo para tu zona, te llega igual.' : '🔕 Pronto, não escrevo mais sobre este aviso. Se sair um novo para a sua região, ele chega normalmente.');
        return true;
    }
    $dur = $modo === 'S5' ? 6 * 3600 : 3 * 3600;
    $seg = ['modo' => $modo === 'S5' ? '5' : '20', 'id' => $id, 'lat' => $b['lat'], 'lon' => $b['lon'], 'lugar' => $b['lugar'], 'titulo' => $b['titulo'],
        'lang' => $b['lang'], 'desde' => time(), 'hasta' => time() + $dur, 'n' => 0, 'ult' => time(), 'calma' => 0, 'user_t' => time(), 'km' => $kmc];
    con_archivo('whatsapp_seguimientos.json', function ($d) use ($de, $seg) { foreach ($d as $k => $x) if (ws_mismo_tel($k, $de)) unset($d[$k]); $d[$de] = $seg; return [$d, null]; });
    $m = ws_mirar($b['lat'], $b['lon']);
    $ok = $modo === 'S5'
        ? ($es ? "👍 Te aviso cuando caigan rayos a $kmc km o menos de {$b['lugar']}, durante las próximas 6 horas." : "👍 Aviso quando caírem raios a $kmc km ou menos de {$b['lugar']}, nas próximas 6 horas.")
        : ($es ? "👍 Te cuento cómo viene cada 20 minutos, hasta que la tormenta se aleje (3 horas como máximo)." : "👍 Conto como está a cada 20 minutos, até a tempestade se afastar (3 horas no máximo).");
    ws_mandar_botones($cfg, $de, $ok . "\n\n" . ws_estado_txt($m, $b['lugar'], $es), $id, $es, $modo === 'S5' ? ['S20', 'OFF'] : ['S5', 'OFF']);
    return true;
}
/* Texto escrito: APAGAR/DESLIGAR corta el seguimiento en curso. Devuelve true si lo usó. */
function ws_texto_entrante($cfg, $de, $txt) {
    if (!preg_match('/^\s*(APAGAR|DESLIGAR|BASTA)\b/u', strtoupper($txt))) return false;
    $habia = con_archivo('whatsapp_seguimientos.json', function ($d) use ($de) { $h = false; foreach ($d as $k => $x) if (ws_mismo_tel($k, $de)) { unset($d[$k]); $h = $x; } return [$d, $h]; });
    if (!$habia) return false;
    ws_texto($cfg, $de, ($habia['lang'] ?? 'pt') === 'es' ? '🔕 Listo, corté el seguimiento.' : '🔕 Pronto, parei o acompanhamento.');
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
        $tel = (string)$tel; $es = ($s['lang'] ?? 'pt') === 'es'; $ahora = time();
        if ($ahora - (int)$s['user_t'] > WS_VENTANA || $s['n'] >= WS_TOPE) { $cambios[$tel] = null; $fin++; continue; }   // sin ventana: se corta callado
        if ($ahora > (int)$s['hasta']) {
            ws_mandar_botones($cfg, $tel, $es ? "⏱ Terminó el seguimiento de {$s['lugar']}. Si querés seguir, tocá abajo." : "⏱ Terminou o acompanhamento de {$s['lugar']}. Se quiser continuar, toque abaixo.", $s['id'], $es, ['S5', 'S20']);
            $cambios[$tel] = null; $fin++; continue;
        }
        $m = ws_mirar($s['lat'], $s['lon']);
        if ($m === null) continue;   // datos viejos: no se dice nada
        if ($s['modo'] === '5') {
            $kms = (int)($s['km'] ?? 5);
            if ($m['min'] !== null && $m['min'] <= $kms) {
                ws_mandar_botones($cfg, $tel, ($es ? "⚡ ¡Rayos a $kms km o menos de {$s['lugar']}! Entrá a un lugar cerrado y alejate de las ventanas.\n\n" : "⚡ Raios a $kms km ou menos de {$s['lugar']}! Entre em um lugar fechado e fique longe das janelas.\n\n") . ws_estado_txt($m, $s['lugar'], $es), $s['id'], $es, ['S20', 'OFF']);
                $cambios[$tel] = null; $env++;
            }
            continue;
        }
        // modo 20 min
        $calma = (!$m['n60'] && !$m['ll']) ? $s['calma'] + 1 : 0;
        if ($calma >= 2) {
            ws_texto($cfg, $tel, $es ? "✅ La tormenta se alejó de {$s['lugar']}. Dejo de escribirte por este aviso." : "✅ A tempestade se afastou de {$s['lugar']}. Paro de escrever sobre este aviso.");
            // oferta de Premium a quien no lo tiene (api/remarketing_wa.php; apagada salvo que se prenda en /admin/remarketing/)
            if (!$prueba && is_file(__DIR__ . '/remarketing_wa.php')) { require_once __DIR__ . '/remarketing_wa.php'; if (function_exists('rmwa_ofrecer')) rmwa_ofrecer($cfg, $tel, $s['lugar'], $es); }
            $cambios[$tel] = null; $env++; continue;
        }
        if ($ahora - (int)$s['ult'] >= 19 * 60) {
            ws_mandar_botones($cfg, $tel, ws_estado_txt($m, $s['lugar'], $es), $s['id'], $es, ['S5', 'OFF']);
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
    require_once __DIR__ . '/wa_menu.php';
    if ($f = getenv('AVISOSUL_RAYOS_PRUEBA')) $GLOBALS['WS_RAYOS'] = json_decode(file_get_contents($f), true);
    ws_ronda();
}
