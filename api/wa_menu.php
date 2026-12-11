<?php
/* Aviso Sul — menú del día por WhatsApp para Premium (Deik, 11/12/2026).
   Después del primer aviso del día (plantilla aviso_clima_menu con los botones "Opciones de hoy", "Avisame cerca" y
   "Silenciar hoy"), la persona elige en el mismo chat, solo por hoy:
     - silenciar todo el día (las rojas siguen llegando, salvo SILENCIAR TODO) o solo esa tormenta;
     - qué alertas: lluvia, lluvia fuerte, granizo, viento fuerte, rayos fuertes, nieve, calor extremo, UV;
     - a qué distancia: 5, 15 o 30 km;
     - dónde: donde esté (el celular con la app, o la ubicación que mande por el chat), en casa, o casa y sus lugares.
   Se guarda en whatsapp_inscritos.json como "hoy": {f, mute, torm, tipos, km, donde}; agente_whatsapp.py lo aplica y
   al día siguiente vuelve todo a lo elegido en Ajustes.
   Costo (Meta, desde el 1/10/2026): cada mensaje entregado se cobra, también las respuestas dentro de las 24 h. Por eso
   cada toque recibe UNA sola respuesta, que confirma y ofrece el paso siguiente en el mismo mensaje, y nada sale sin que
   la persona lo pida. Se cuentan en whatsapp_costos.json (ws_graph).
   Solo para Premium vigente y para menu_para (números de prueba) salvo "menu_todos": true en whatsapp.json. */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/wa_seguir.php';

const WM_TIPOS = ['lluvia', 'lluvia_fuerte', 'granizo', 'viento', 'rayos', 'nieve', 'calor', 'uv'];
const WM_KM = [5, 15, 30];

function wm_hoy() { return (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d'); }
function wm_con_menu($cfg, $tel) {
    if (!empty($cfg['menu_todos'])) return true;
    foreach ((array)($cfg['menu_para'] ?? []) as $t) if (ws_mismo_tel($t, $tel)) return true;
    return false;
}
/* Clave de la persona en whatsapp_inscritos.json (WhatsApp a veces manda los celulares de Brasil sin el 9). */
function wm_clave($d, $de) {
    if (isset($d[$de])) return $de;
    foreach ($d as $k => $_) if (ws_mismo_tel($k, $de)) return (string)$k;
    return null;
}
/* La persona, si es Premium vigente y activa. [clave, inscripción] o null. */
function wm_persona($de) {
    $d = json_decode(@file_get_contents(dir_privado() . '/whatsapp_inscritos.json') ?: '{}', true) ?: [];
    $k = wm_clave($d, $de); if ($k === null || ($d[$k]['estado'] ?? '') !== 'ativo') return null;
    $p = json_decode(@file_get_contents(dir_privado() . '/premium.json') ?: '{}', true) ?: [];
    if ((int)($p[(string)($d[$k]['email'] ?? '')]['hasta'] ?? 0) <= time()) return null;
    return [$k, $d[$k]];
}
/* Cambia las preferencias de hoy. $fn recibe y devuelve el arreglo "hoy". Devuelve la inscripción ya cambiada. */
function wm_cambiar($k, $fn) {
    return con_archivo('whatsapp_inscritos.json', function ($d) use ($k, $fn) {
        if (!isset($d[$k])) return [$d, null];
        $h = $d[$k]['hoy'] ?? []; if (($h['f'] ?? '') !== wm_hoy()) $h = ['f' => wm_hoy()];
        $d[$k]['hoy'] = $fn($h, $d[$k]);
        return [$d, $d[$k]];
    });
}
function wm_enviar($cfg, $cuerpo) { [$cod] = ws_graph($cfg, $cuerpo); return $cod; }   // ws_graph cuenta el mensaje

function wm_nombres($es) {
    return $es ? ['lluvia' => 'lluvia', 'lluvia_fuerte' => 'lluvia fuerte', 'granizo' => 'granizo', 'viento' => 'viento fuerte',
                  'rayos' => 'rayos fuertes', 'nieve' => 'nieve', 'calor' => 'calor extremo', 'uv' => 'rayos UV']
               : ['lluvia' => 'chuva', 'lluvia_fuerte' => 'chuva forte', 'granizo' => 'granizo', 'viento' => 'vento forte',
                  'rayos' => 'raios fortes', 'nieve' => 'neve', 'calor' => 'calor extremo', 'uv' => 'raios UV'];
}
/* Una línea con lo que vale hoy. */
function wm_resumen($h, $es) {
    $n = wm_nombres($es);
    if (($h['mute'] ?? 0) == 2) return $es ? 'Hoy: todo en silencio, también las rojas.' : 'Hoje: tudo em silêncio, inclusive os vermelhos.';
    if (($h['mute'] ?? 0) == 1) return $es ? 'Hoy: en silencio, salvo alertas rojas.' : 'Hoje: em silêncio, exceto alertas vermelhos.';
    $t = !empty($h['tipos']) ? implode(', ', array_map(fn($x) => $n[$x] ?? $x, $h['tipos'])) : ($es ? 'todas las alertas' : 'todos os alertas');
    $km = (int)($h['km'] ?? 0) ?: 5;
    $donde = ['vivo' => $es ? 'donde estés' : 'onde você estiver', 'casa' => $es ? 'en casa' : 'em casa',
              'lugares' => $es ? 'casa y tus lugares' : 'casa e seus lugares'][$h['donde'] ?? ''] ?? ($es ? 'donde estés y tus lugares' : 'onde você estiver e seus lugares');
    return ($es ? 'Hoy: ' : 'Hoje: ') . $t . ' · ' . $km . ' km · ' . $donde . '.';
}
/* Lista "Opciones de hoy": un solo mensaje con todo lo que se puede elegir. */
function wm_lista($cfg, $to, $id, $es, $h) {
    $r = function ($i, $t, $d) use ($id) { return ['id' => "AM|$i|$id", 'title' => mb_substr($t, 0, 24), 'description' => mb_substr($d, 0, 72)]; };
    $sec = $es ? [
        ['title' => 'Silenciar', 'rows' => [$r('M1', 'Silenciar hoy', 'Las alertas rojas te llegan igual'), $r('MT', 'Silenciar esta tormenta', 'Si viene otra, te aviso')]],
        ['title' => 'Qué alertas', 'rows' => [$r('TF', 'Solo tormentas fuertes', 'Granizo, viento fuerte y rayos fuertes'), $r('TL', 'Solo lluvia', 'Lluvia y lluvia fuerte'),
            $r('TA', 'Todas las alertas', 'Lo que elegiste en Ajustes'), $r('TX', 'Elegir escribiendo', 'Ej.: granizo viento calor')]],
        ['title' => 'Distancia y lugar', 'rows' => [$r('KM', 'Distancia', 'A 5, 15 o 30 km'), $r('DO', 'Dónde avisarte', 'Donde estés, en casa o en tus lugares')]],
    ] : [
        ['title' => 'Silenciar', 'rows' => [$r('M1', 'Silenciar hoje', 'Os alertas vermelhos chegam mesmo assim'), $r('MT', 'Silenciar esta tempestade', 'Se vier outra, eu aviso')]],
        ['title' => 'Quais alertas', 'rows' => [$r('TF', 'Só tempestades fortes', 'Granizo, vento forte e raios fortes'), $r('TL', 'Só chuva', 'Chuva e chuva forte'),
            $r('TA', 'Todos os alertas', 'O que você escolheu em Ajustes'), $r('TX', 'Escolher escrevendo', 'Ex.: granizo vento calor')]],
        ['title' => 'Distância e lugar', 'rows' => [$r('KM', 'Distância', 'A 5, 15 ou 30 km'), $r('DO', 'Onde avisar', 'Onde estiver, em casa ou nos seus lugares')]],
    ];
    return wm_enviar($cfg, ['to' => $to, 'type' => 'interactive', 'interactive' => ['type' => 'list',
        'body' => ['text' => wm_resumen($h, $es) . "\n\n" . ($es ? '¿Qué querés para hoy? Mañana vuelve todo a tus Ajustes.' : 'O que você quer para hoje? Amanhã volta tudo aos seus Ajustes.')],
        'action' => ['button' => $es ? 'Opciones de hoy' : 'Opções de hoje', 'sections' => $sec]]]);
}
/* Confirmación con hasta 3 botones (respuesta rápida). $bs: [[clave, título], ...] */
function wm_botones($cfg, $to, $texto, $id, $bs) {
    $b = []; foreach (array_slice($bs, 0, 3) as [$k, $t]) $b[] = ['type' => 'reply', 'reply' => ['id' => "AM|$k|$id", 'title' => mb_substr($t, 0, 20)]];
    return wm_enviar($cfg, ['to' => $to, 'type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => mb_substr($texto, 0, 1024)], 'action' => ['buttons' => $b]]]);
}
function wm_txt($cfg, $to, $texto) { return wm_enviar($cfg, ['to' => $to, 'type' => 'text', 'text' => ['body' => $texto]]); }
/* El aviso con botones más reciente de esta persona (para "esta tormenta" cuando escribe en vez de tocar). */
function wm_ultimo_id($de) {
    $d = json_decode(@file_get_contents(dir_privado() . '/whatsapp_botones.json') ?: '{}', true) ?: [];
    $id = ''; $t = 0; foreach ($d as $k => $b) if (ws_mismo_tel($b['tel'] ?? '', $de) && ($b['t'] ?? 0) > $t) { $id = (string)$k; $t = $b['t']; }
    return $id;
}

/* Aplica una acción y contesta con un solo mensaje. Devuelve true si la usó. */
function wm_accion($cfg, $de, $acc, $id) {
    $per = wm_persona($de); if (!$per || !wm_con_menu($cfg, $de)) return false;
    [$k, $x] = $per; $es = ($x['lang'] ?? 'pt') === 'es';
    $b = ($id !== '') ? (json_decode(@file_get_contents(dir_privado() . '/whatsapp_botones.json') ?: '{}', true)[$id] ?? null) : null;
    if ($b && !ws_mismo_tel($b['tel'] ?? '', $de)) $b = null;
    $opc = [['MENU', $es ? 'Opciones de hoy' : 'Opções de hoje']];
    switch ($acc) {
        case 'MENU':
            wm_lista($cfg, $de, $id, $es, (($x['hoy']['f'] ?? '') === wm_hoy()) ? $x['hoy'] : []);
            return true;
        case 'MUTE': case 'M1':
            wm_cambiar($k, function ($h) { $h['mute'] = 1; return $h; });
            ws_cortar_todo($de);
            wm_botones($cfg, $de, $es ? "🔕 Listo, hoy no te escribo más.\nLas alertas rojas te llegan igual. Si querés silenciar también esas, escribí SILENCIAR TODO.\nMañana vuelve todo a la normalidad."
                                      : "🔕 Pronto, hoje não escrevo mais.\nOs alertas vermelhos chegam mesmo assim. Se quiser silenciar esses também, escreva SILENCIAR TUDO.\nAmanhã volta tudo ao normal.",
                $id, [['UN', $es ? 'Deshacer' : 'Desfazer']]);
            return true;
        case 'MT':
            $hasta = (int)($b['hasta'] ?? 0) ?: time() + 6 * 3600;
            wm_cambiar($k, function ($h) use ($b, $hasta) { $h['torm'] = ['ids' => (array)($b['ids'] ?? []), 'tipos' => (array)($b['tipos'] ?? []), 'hasta' => $hasta]; return $h; });
            ws_cortar_todo($de);
            wm_botones($cfg, $de, ($es ? '🔕 Listo, no te escribo más por esta tormenta' : '🔕 Pronto, não escrevo mais sobre esta tempestade') . (!empty($b['lugar']) ? ' (' . $b['lugar'] . ')' : '') . '. '
                . ($es ? 'Si sale otro aviso o una alerta roja, te llega igual.' : 'Se sair outro aviso ou um alerta vermelho, ele chega normalmente.'), $id, [['UN', $es ? 'Deshacer' : 'Desfazer'], $opc[0]]);
            return true;
        case 'UN':
            $nx = wm_cambiar($k, function ($h) { unset($h['mute'], $h['torm']); return $h; });
            wm_botones($cfg, $de, '🔔 ' . ($es ? 'Listo, volví a avisarte. ' : 'Pronto, voltei a avisar. ') . wm_resumen($nx['hoy'] ?? [], $es), $id, $opc);
            return true;
        case 'TF': case 'TL': case 'TA':
            $tp = ['TF' => ['granizo', 'viento', 'rayos'], 'TL' => ['lluvia', 'lluvia_fuerte'], 'TA' => []][$acc];
            $nx = wm_cambiar($k, function ($h) use ($tp) { if ($tp) $h['tipos'] = $tp; else unset($h['tipos']); unset($h['mute']); return $h; });
            wm_botones($cfg, $de, '👍 ' . wm_resumen($nx['hoy'] ?? [], $es) . "\n" . ($es ? 'Las alertas rojas te llegan siempre.' : 'Os alertas vermelhos chegam sempre.'), $id, $opc);
            return true;
        case 'TX':
            $n = wm_nombres($es);
            wm_txt($cfg, $de, $es ? "Escribime qué alertas querés hoy, en un solo mensaje. Por ejemplo: granizo viento 15 km.\nOpciones: " . implode(', ', $n) . ".\nTambién podés sumar 5, 15 o 30 km, y CASA o ACÁ."
                                  : "Escreva quais alertas você quer hoje, numa só mensagem. Por exemplo: granizo vento 15 km.\nOpções: " . implode(', ', $n) . ".\nTambém pode somar 5, 15 ou 30 km, e CASA ou AQUI.");
            return true;
        case 'KM':
            wm_botones($cfg, $de, $es ? '¿A qué distancia querés que te avise hoy?' : 'A que distância você quer que eu avise hoje?', $id, [['K5', '5 km'], ['K15', '15 km'], ['K30', '30 km']]);
            return true;
        case 'K5': case 'K15': case 'K30':
            $km = (int)substr($acc, 1);
            $nx = wm_cambiar($k, function ($h) use ($km) { $h['km'] = $km; return $h; });
            wm_botones($cfg, $de, '👍 ' . wm_resumen($nx['hoy'] ?? [], $es), $id, $opc);
            return true;
        case 'DO':
            wm_botones($cfg, $de, $es ? '¿Por dónde te aviso hoy?' : 'Por onde eu aviso hoje?', $id,
                [['DV', $es ? 'Donde esté' : 'Onde eu estiver'], ['DC', $es ? 'En casa' : 'Em casa'], ['DL', $es ? 'Casa y mis lugares' : 'Casa e meus lugares']]);
            return true;
        case 'DV':
            wm_cambiar($k, function ($h) { $h['donde'] = 'vivo'; return $h; });
            wm_enviar($cfg, ['to' => $de, 'type' => 'interactive', 'interactive' => ['type' => 'location_request_message',
                'body' => ['text' => $es ? "👍 Hoy te aviso por donde estés. Uso la ubicación de la app (se actualiza cuando la abrís).\nSi querés, mandame tu ubicación ahora y la uso desde ya."
                                         : "👍 Hoje aviso onde você estiver. Uso a localização do app (atualiza quando você abre).\nSe quiser, mande sua localização agora e já começo a usar."],
                'action' => ['name' => 'send_location']]]);
            return true;
        case 'DC': case 'DL':
            $nx = wm_cambiar($k, function ($h) use ($acc) { $h['donde'] = $acc === 'DC' ? 'casa' : 'lugares'; return $h; });
            wm_botones($cfg, $de, '👍 ' . wm_resumen($nx['hoy'] ?? [], $es) . (empty($x['casa']) ? "\n" . ($es ? 'Tomo como casa tu ubicación guardada. Si no es, mandame la ubicación de tu casa y tocá "Es mi casa".' : 'Uso como casa sua localização salva. Se não for, mande a localização da sua casa e toque em "É minha casa".') : ''), $id, $opc);
            return true;
        case 'CASA':
            $r = con_archivo('whatsapp_inscritos.json', function ($d) use ($k) { if (empty($d[$k]['vivo'])) return [$d, false]; $d[$k]['casa'] = ['lat' => $d[$k]['vivo']['lat'], 'lon' => $d[$k]['vivo']['lon'], 't' => time()]; return [$d, true]; });
            wm_txt($cfg, $de, $r ? ($es ? '🏠 Guardé esta ubicación como tu casa.' : '🏠 Salvei esta localização como sua casa.') : ($es ? 'Primero mandame la ubicación (clip > Ubicación).' : 'Primeiro mande a localização (clipe > Localização).'));
            return true;
    }
    return false;
}

/* Botón o fila de la lista: "AS|MENU|id", "AS|MUTE|id" (plantilla del aviso) o "AM|<acción>|id" (mensajes del menú). */
function wm_boton($cfg, $de, $payload) {
    if (preg_match('/^AS\|(MENU|MUTE)\|([a-f0-9]{6,20})$/', (string)$payload, $m) || preg_match('/^AM\|([A-Z0-9]{2,4})\|([a-f0-9]{0,20})$/', (string)$payload, $m)) {
        if (wm_accion($cfg, $de, $m[1], $m[2])) return true;
        ws_texto($cfg, $de, 'Estas opciones son parte de Premium. / Estas opções fazem parte do Premium. https://avisosul.com/app/#premium');
        return true;
    }
    return false;
}

/* Ubicación mandada por el chat: se usa hoy como "donde estoy". */
function wm_ubicacion($cfg, $de, $lat, $lon) {
    $per = wm_persona($de); if (!$per || !wm_con_menu($cfg, $de)) return false;
    [$k, $x] = $per; $es = ($x['lang'] ?? 'pt') === 'es';
    $lat = round((float)$lat, 3); $lon = round((float)$lon, 3);
    if ($lat < -60 || $lat > 15 || $lon < -90 || $lon > -30) { wm_txt($cfg, $de, $es ? 'Esa ubicación está fuera de la zona que cubrimos.' : 'Essa localização está fora da região que cobrimos.'); return true; }
    con_archivo('whatsapp_inscritos.json', function ($d) use ($k, $lat, $lon) { if (isset($d[$k])) $d[$k]['vivo'] = ['lat' => $lat, 'lon' => $lon, 't' => time()]; return [$d, true]; });
    $nx = wm_cambiar($k, function ($h) { $h['donde'] = 'vivo'; return $h; });
    wm_botones($cfg, $de, '📍 ' . ($es ? 'Listo, hoy te aviso por este lugar. ' : 'Pronto, hoje aviso por este lugar. ') . wm_resumen($nx['hoy'] ?? [], $es), wm_ultimo_id($de),
        [['CASA', $es ? 'Es mi casa' : 'É minha casa'], ['MENU', $es ? 'Opciones de hoy' : 'Opções de hoje']]);
    return true;
}

/* Texto con palabras del menú ("granizo viento 15 km", "silenciar", "opciones"). Las preguntas siguen al asistente. */
function wm_comando($txt) {
    $t = mb_strtolower(trim($txt));
    if ($t === '' || mb_strlen($t) > 80 || strpos($t, '?') !== false) return null;
    $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ã' => 'a', 'õ' => 'o', 'ç' => 'c', 'ê' => 'e', 'â' => 'a', 'ô' => 'o']);
    if (preg_match('/^(opciones|opcoes|menu|opciones de hoy|opcoes de hoje)$/', $t)) return ['acc' => 'MENU'];
    if (preg_match('/^silenciar (todo|tudo)$/', $t)) return ['mute' => 2];
    if (preg_match('/^(silenciar|silenciar hoy|silenciar hoje|silencio)$/', $t)) return ['acc' => 'M1'];
    if (preg_match('/^(silenciar (esta|essa) (tormenta|tempestade))$/', $t)) return ['acc' => 'MT'];
    if (preg_match('/^(reanudar|retomar|volver|voltar|deshacer|desfazer)$/', $t)) return ['acc' => 'UN'];
    $map = ['lluvia fuerte' => 'lluvia_fuerte', 'chuva forte' => 'lluvia_fuerte', 'lluvia' => 'lluvia', 'chuva' => 'lluvia', 'granizo' => 'granizo',
            'viento' => 'viento', 'vento' => 'viento', 'rayos' => 'rayos', 'rayo' => 'rayos', 'raios' => 'rayos', 'raio' => 'rayos', 'tormenta' => 'rayos', 'tempestade' => 'rayos',
            'nieve' => 'nieve', 'neve' => 'nieve', 'calor' => 'calor', 'uv' => 'uv', 'ultravioleta' => 'uv'];
    $r = ['tipos' => []]; $resto = ' ' . preg_replace('/[,.;\/+]+/', ' ', $t) . ' ';
    foreach ($map as $w => $tp) if (strpos($resto, " $w ") !== false) { if (!in_array($tp, $r['tipos'], true)) $r['tipos'][] = $tp; $resto = str_replace(" $w ", ' ', $resto); }
    if (preg_match('/\b(5|15|30)\s*(km|kms|kilometros|quilometros)?\b/', $resto, $m)) { $r['km'] = (int)$m[1]; $resto = str_replace($m[0], ' ', $resto); }
    foreach (['casa y mis lugares' => 'lugares', 'casa e meus lugares' => 'lugares', 'mis lugares' => 'lugares', 'meus lugares' => 'lugares', 'casa' => 'casa', 'aca' => 'vivo', 'aqui' => 'vivo', 'donde estoy' => 'vivo', 'onde estou' => 'vivo'] as $w => $dd)
        if (strpos($resto, " $w ") !== false) { $r['donde'] = $dd; $resto = str_replace(" $w ", ' ', $resto); break; }
    foreach (['todas', 'todos', 'todo', 'tudo'] as $w) if (strpos($resto, " $w ") !== false) { $r['todas'] = true; $resto = str_replace(" $w ", ' ', $resto); }
    $resto = trim(preg_replace('/\b(solo|so|y|e|de|a|hoy|hoje|quiero|quero|avisame|me avise|alertas?|km|por favor|y|con|com)\b/', ' ', $resto));
    if ($resto !== '' || (!$r['tipos'] && empty($r['km']) && empty($r['donde']) && empty($r['todas']))) return null;   // no es un comando: va al asistente
    return $r;
}
function wm_texto($cfg, $de, $txt) {
    $c = wm_comando($txt); if ($c === null) return false;
    $per = wm_persona($de); if (!$per || !wm_con_menu($cfg, $de)) return false;
    [$k, $x] = $per; $es = ($x['lang'] ?? 'pt') === 'es'; $id = wm_ultimo_id($de);
    if (isset($c['acc'])) return wm_accion($cfg, $de, $c['acc'], $id);
    if (($c['mute'] ?? 0) == 2) {
        wm_cambiar($k, function ($h) { $h['mute'] = 2; return $h; }); ws_cortar_todo($de);
        wm_botones($cfg, $de, $es ? "🔕 Listo, hoy no te escribo nada, ni las alertas rojas.\nSi cambia algo grave, mirá la app o la Defensa Civil. Mañana vuelve todo a la normalidad."
                                  : "🔕 Pronto, hoje não escrevo nada, nem os alertas vermelhos.\nSe algo grave mudar, veja o app ou a Defesa Civil. Amanhã volta tudo ao normal.", $id, [['UN', $es ? 'Deshacer' : 'Desfazer']]);
        return true;
    }
    $nx = wm_cambiar($k, function ($h) use ($c) {
        if (!empty($c['todas'])) unset($h['tipos']); elseif ($c['tipos']) $h['tipos'] = $c['tipos'];
        if (!empty($c['km'])) $h['km'] = $c['km'];
        if (!empty($c['donde'])) $h['donde'] = $c['donde'];
        unset($h['mute']); return $h;
    });
    wm_botones($cfg, $de, '👍 ' . wm_resumen($nx['hoy'] ?? [], $es) . "\n" . ($es ? 'Las alertas rojas te llegan siempre.' : 'Os alertas vermelhos chegam sempre.'), $id,
        [['MENU', $es ? 'Opciones de hoy' : 'Opções de hoje']]);
    return true;
}
/* Distancia elegida hoy (para "Avisame cerca" del seguimiento). */
function wm_km_hoy($de) {
    $d = json_decode(@file_get_contents(dir_privado() . '/whatsapp_inscritos.json') ?: '{}', true) ?: [];
    $k = wm_clave($d, $de); $h = $k !== null ? ($d[$k]['hoy'] ?? []) : [];
    return (($h['f'] ?? '') === wm_hoy() && in_array((int)($h['km'] ?? 0), WM_KM, true)) ? (int)$h['km'] : 5;
}
