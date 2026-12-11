<?php
/* Aviso Sul / Alerta Sur / Hail Ahead — mail único "lo nuevo de Premium" a todas las cuentas que no son Premium,
   en el idioma de cada una (pt Brasil, es Argentina/Uruguay/Paraguay/Bolivia, en Hail Ahead). Pedido de Deik (9/12/2026).
   Arranca APAGADO: se prende desde /admin/ (acao 'mail_premium', {activar:true}) solo con el OK de Deik.
   Prendido, la tarea programada (agentes.sh) manda 4 cada 10 min (límite por hora del correo de Hostinger).
   Registro en datos_privados/mail_premium.json: {activa, enviados:{email:{t,ok}}}. Mismo link de baja que la bienvenida. */
defined('BV_LIB') || define('BV_LIB', 1);
require_once __DIR__ . '/bienvenida.php';

function mp_idioma($pais) { return $pais === 'br' ? 'pt' : (in_array($pais, ['en', 'us', 'au', 'ca', 'za'], true) ? 'en' : 'es'); }

/* Precio del anual que se ofrece en el mail, según cómo se cobra en ese país hoy. null = todavía no se cobra ahí (Premium gratis). */
function mp_oferta($pais) {
    $p = precios_para('');
    if ($pais === 'br') $k = 'br'; elseif ($pais === 'ar') $k = 'ar';
    else {   // dólares: Paddle o, mientras tanto, Hotmart en dólares
        $hm = json_decode(@file_get_contents(dir_privado() . '/hotmart.json') ?: '{}', true) ?: [];
        if (!paddle_activo('us') && count($hm['checkout_usd'] ?? []) !== 3) return null;
        $k = 'us';
    }
    $a = $p[$k]['anual'] ?? null; if (!$a) return null;
    $hm = json_decode(@file_get_contents(dir_privado() . '/hotmart.json') ?: '{}', true) ?: [];
    return ['precio' => $a['fprecio'], 'mes' => $a['fmes'], 'max' => $a['fmax'], 'desc' => $a['desc'], 'prueba' => $k !== 'ar' && !empty($hm['prueba_dias']) ? (int)$hm['prueba_dias'] : 0];
}

function mp_texto($em, $pais) {
    $id = mp_idioma($pais); $o = mp_oferta($pais); $baja = bv_link_baja($em);
    $utm = 'utm_source=mail&utm_medium=email&utm_campaign=premium_dic';
    if ($id === 'pt') {
        $link = "https://avisosul.com/app/?$utm#premium";
        $of = $o ? ($o['prueba'] ? "Teste {$o['prueba']} dias grátis no plano anual. Depois fica {$o['precio']} por ano (" . $o['mes'] . " por mês, {$o['desc']}% off). Se cancelar antes do " . ($o['prueba'] + 1) . "º dia, não paga nada." : "Plano anual: {$o['precio']} ({$o['mes']} por mês, {$o['desc']}% off).") : '';
        return ['O que o Premium do Aviso Sul tem de novo',
"Olá,
Com o Premium do Aviso Sul, o aviso de temporal chega no seu WhatsApp, mesmo com o app fechado. Assim você e a sua família ficam tranquilos: dá para receber o aviso da sua casa, da casa dos seus pais ou do sítio, e compartilhar com eles em 1 toque.

Em dezembro o Premium ganhou também novidades para você se antecipar ao temporal:

• Nimbus, seu assistente do tempo: pergunte \"vai chover granizo hoje?\" ou \"posso viajar amanhã?\" e ele responde sobre o seu lugar.
• Raios perto de você, na distância que você escolher.
• Aviso na noite anterior quando a previsão de amanhã traz tempestade.
• Hora estimada em que a tempestade chega em cada lugar.
• Alertas no WhatsApp para até 10 lugares.
• Localização precisa pelo GPS, alarmes próprios e horário de silêncio, e o histórico da temporada.
• Sem publicidade.

$of
Ver o Premium: $link

Equipe Aviso Sul

—
Aviso Sul · avisosul.com
Você recebe este e-mail porque criou uma conta. Para não receber mais: $baja"];
    }
    if ($id === 'en') {
        $link = "https://hailahead.com/app/?$utm#premium";
        $of = $o ? ($o['prueba'] ? "Try the yearly plan free for {$o['prueba']} days. Then it is {$o['precio']} a year ({$o['mes']} a month, {$o['desc']}% off). Cancel before day " . ($o['prueba'] + 1) . " and you pay nothing." : "Yearly plan: {$o['precio']} ({$o['mes']} a month, {$o['desc']}% off).") : "For a limited time Premium is free: turn it on from the app.";
        return ['What is new in Hail Ahead Premium',
"Hi,
This summer Hail Ahead Premium has new tools to help you get ahead of the storm:

• Nimbus, your weather assistant: ask \"will it hail today?\" or \"can I drive tomorrow?\" and it answers for your place.
• Lightning near you, at the distance you choose.
• A heads-up the night before when tomorrow's forecast brings storms.
• Estimated time the storm reaches each of your places.
• Up to 10 extra places: home, work, your parents' house, the farm.
• Precise GPS location, your own alarms and quiet hours, and the season history.
• No ads.

$of
See Premium: $link

The Hail Ahead team

—
Hail Ahead · hailahead.com
You get this email because you created an account. To stop receiving them: $baja"];
    }
    $marca = 'Alerta Sur'; $link = "https://avisosul.com/app/?$utm#premium";
    $of = $o ? ($o['prueba'] ? "Probá el plan anual {$o['prueba']} días gratis. Después queda en {$o['precio']} por año ({$o['mes']} por mes, {$o['desc']} % off). Si cancelás antes del día " . ($o['prueba'] + 1) . ", no pagás nada." : "Plan anual: {$o['precio']} ({$o['mes']} por mes, {$o['desc']} % off).") : "Por tiempo limitado Premium es gratis: activalo desde la app.";
    if ($pais === 'ar' && ($ofp = mo_parrafo($em))) { $of = $ofp[0]; $link = $ofp[1]; }
    return ["Lo nuevo de Premium en $marca",
"Hola,
Con Premium de $marca, el aviso de tormenta te llega al WhatsApp aunque no abras la app. Así estás tranquilo vos y los tuyos: lo podés recibir para tu casa, la de tu familia o el campo, y compartirlo con ellos en un toque.

En diciembre Premium sumó además novedades para que te adelantes al temporal:

• Nimbus, tu asistente del tiempo: preguntale \"¿va a caer granizo hoy?\" o \"¿puedo viajar mañana?\" y te responde sobre tu lugar.
• Rayos cerca tuyo, a la distancia que elijas.
• Aviso la noche anterior cuando el pronóstico de mañana trae tormenta.
• Hora estimada en que la tormenta llega a cada lugar.
• Alertas por WhatsApp para hasta 10 lugares.
• Ubicación precisa por GPS, alarmas propias y horario de silencio, y el historial de la temporada.
• Sin publicidad.

$of
Ver Premium: $link

Equipo $marca

—
$marca · avisosul.com
Recibís este mail porque creaste una cuenta. Para no recibir más: $baja"];
}

/* ---- Oferta del mail para Argentina (Deik, 9/12/2026): anual a precio especial con link personal (?of=) ----
   Config en oferta_mail.json (ver _precios.php): {activa, precio, hasta, dia}. Las cuentas de Argentina que todavía no
   recibieron "Lo nuevo de Premium" la reciben dentro de ese mail; las creadas el 'dia' que ya lo recibieron, en un mail corto
   aparte (mo_*), una sola vez (registro en mail_oferta.json). */
function mo_activa() { $c = oferta_cfg(); return !empty($c['activa']) && (int)($c['hasta'] ?? 0) > time() ? $c : null; }
function mo_link($em) { return 'https://avisosul.com/app/?utm_source=mail&utm_medium=email&utm_campaign=oferta_ar&of=' . rawurlencode(oferta_codigo($em)) . '#premium'; }
function mo_numeros() {
    $c = mo_activa(); if (!$c) return null;
    $pr = (float)$c['precio']; $max = (float)(precios_cfg()['maximos']['ar']['anual'] ?? 0); $hoy = precios_para('')['ar']['anual'] ?? [];
    $cu = (int)((json_decode(@file_get_contents(dir_privado() . '/mercadopago.json') ?: '{}', true) ?: [])['cuotas_sin_interes'] ?? 0);
    $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $h = new DateTime('@' . (int)$c['hasta']); $h->setTimezone(new DateTimeZone('America/Argentina/Cordoba'));
    return ['precio' => fmt_precio('ar', $pr), 'max' => fmt_precio('ar', $max), 'mes' => fmt_precio('ar', floor($pr / 12)), 'luego' => $hoy['fprecio'] ?? '',
            'cuotas' => $cu > 1 ? "$cu cuotas sin interés de " . fmt_precio('ar', ceil($pr / $cu)) : '', 'hasta' => $dias[(int)$h->format('w')] . ' ' . $h->format('j/n')];
}
function mo_parrafo($em) {
    $n = mo_numeros(); if (!$n) return null;
    return ["Oferta de Navidad para vos, hasta el {$n['hasta']}: el plan anual a {$n['precio']} en vez de {$n['luego']}" . ($n['cuotas'] ? " (o {$n['cuotas']})" : '') . ". Son {$n['mes']} por mes por todo el año.", mo_link($em)];
}
function mo_texto($em) {
    $n = mo_numeros(); $baja = bv_link_baja($em); $link = mo_link($em);
    return ["Oferta de Navidad: Premium anual a {$n['precio']} hasta el {$n['hasta']}",
"Hola,
Hace poco creaste tu cuenta en Alerta Sur. Lo que más valoran los que ya tienen Premium es que el aviso de tormenta les llega al WhatsApp, aunque no abran la app. Así estás tranquilo vos y los tuyos: tu casa, la de tu familia, el campo.

Para que pases el verano cubierto, te guardamos la oferta de Navidad: Premium anual a {$n['precio']} en vez de {$n['luego']}" . ($n['cuotas'] ? ", o {$n['cuotas']}" : '') . ". Son {$n['mes']} por mes.

• Alertas por WhatsApp para hasta 10 lugares, aunque no abras la app.
• Nimbus, tu asistente del tiempo, que te responde sobre tu lugar.
• Rayos cerca tuyo y aviso la noche anterior cuando viene tormenta.
• Sin publicidad.

La oferta vale hasta el {$n['hasta']} y solo con este link: $link

Equipo Alerta Sur

—
Alerta Sur · avisosul.com
Recibís este mail porque creaste una cuenta. Para no recibir más: $baja"];
}
function mo_destinos() {   // Argentina, cuenta creada el 'dia' de la oferta, ya recibió "Lo nuevo de Premium" y todavía no la oferta
    $c = mo_activa(); if (!$c || empty($c['dia'])) return [];
    $dir = dir_privado(); $tz = new DateTimeZone('America/Argentina/Cordoba'); $cand = [];
    $dia = function ($t) use ($tz) { $d = new DateTime('@' . (int)$t); $d->setTimezone($tz); return $d->format('Y-m-d'); };
    foreach ((json_decode(@file_get_contents("$dir/cuentas.json") ?: '{}', true) ?: []) as $em => $x) if ($dia($x['creado'] ?? 0) === $c['dia']) $cand[strtolower($em)] = (array)($x['ajustes'] ?? []);
    foreach ((json_decode(@file_get_contents("$dir/cuentas_nv.json") ?: '{}', true) ?: []) as $x) { $em = strtolower((string)($x['email'] ?? '')); if ($em && !isset($cand[$em]) && $dia($x['t'] ?? 0) === $c['dia']) $cand[$em] = (array)($x['ajustes'] ?? []); }
    $bv = json_decode(@file_get_contents("$dir/bienvenida.json") ?: '{}', true) ?: []; $mp = mp_estado()['enviados'] ?? [];
    $ya = json_decode(@file_get_contents("$dir/mail_oferta.json") ?: '{}', true) ?: []; $out = [];
    foreach ($cand as $em => $aj) {
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || bv_pais($aj) !== 'ar' || empty($mp[$em]['ok'])) continue;
        if (bv_premium($em) || !empty($bv['cuentas'][$em]['baja']) || !empty($ya[$em]['ok'])) continue;
        $out[] = $em;
    }
    sort($out); return $out;
}
function mo_correr($max) {
    $ok = 0; $fallo = 0;
    foreach (array_slice(mo_destinos(), 0, max(1, min(40, (int)$max))) as $em) {
        if (!mail_masivo_ok()) break;   // sin cupo del buzón: sigue en la próxima vuelta
        [$as, $tx] = mo_texto($em); [$tx, $ht] = ms_preparar($tx, 'oferta_ar', $em); $r = (bool)enviar_mail($em, $as, $tx, 'Alerta Sur', $ht); if ($r) ms_enviado('oferta_ar');
        con_archivo('mail_oferta.json', function ($d) use ($em, $r) { $d[$em] = ['t' => time(), 'ok' => $r]; return [$d, true]; });
        $r ? $ok++ : $fallo++; if ($fallo >= 3 && !$ok) break;
    }
    return ['enviados' => $ok, 'fallidos' => $fallo];
}

function mp_estado() { return json_decode(@file_get_contents(dir_privado() . '/mail_premium.json') ?: '{}', true) ?: []; }

/* Cuentas que todavía pueden recibirlo, con su país. */
function mp_destinos() {
    $dir = dir_privado(); $todas = [];
    foreach ((json_decode(@file_get_contents("$dir/cuentas.json") ?: '{}', true) ?: []) as $em => $c) $todas[strtolower($em)] = (array)($c['ajustes'] ?? []);
    foreach ((json_decode(@file_get_contents("$dir/cuentas_nv.json") ?: '{}', true) ?: []) as $x) {
        $em = strtolower((string)($x['email'] ?? '')); if ($em === '') continue; $aj = (array)($x['ajustes'] ?? []);
        if (!isset($todas[$em]) || (empty($todas[$em]['c']) && !empty($aj['c']))) $todas[$em] = $aj;
    }
    $bv = json_decode(@file_get_contents("$dir/bienvenida.json") ?: '{}', true) ?: []; $est = mp_estado(); $ya = $est['enviados'] ?? []; $out = [];
    $pausa = []; foreach (($est['pausa'] ?? []) as $pa => $hasta) if ((int)$hasta > time()) $pausa[$pa] = 1;   // países en espera hasta una fecha (p. ej. Brasil, que recibió otro mail hace poco)
    foreach ($todas as $em => $aj) {
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || preg_match('/@(exemplo|example)\.|@avisosul\.com$/', $em)) continue;
        if (bv_premium($em) || !empty($bv['cuentas'][$em]['baja']) || !empty($ya[$em]['ok'])) continue;
        $pa = bv_pais($aj); if (isset($pausa[$pa])) continue;
        $out[$em] = $pa;
    }
    ksort($out);
    return $out;
}

function mp_correr($enviar, $max) {
    $dest = mp_destinos(); $por = [];
    foreach ($dest as $pa) { $i = mp_idioma($pa); $por[$i] = ($por[$i] ?? 0) + 1; }
    if (!$enviar) return ['ok' => true, 'activa' => !empty(mp_estado()['activa']), 'pendientes' => count($dest), 'por_idioma' => $por, 'enviados_antes' => count(array_filter(mp_estado()['enviados'] ?? [], function ($x) { return !empty($x['ok']); }))];
    $ok = 0; $fallo = 0;
    foreach (array_slice($dest, 0, max(1, min(40, (int)$max)), true) as $em => $pa) {
        if (!mail_masivo_ok()) break;   // sin cupo del buzón: sigue en la próxima vuelta
        if (!empty(mp_estado()['enviados'][$em]['ok'])) continue;
        [$as, $tx] = mp_texto($em, $pa);
        [$tx, $ht] = ms_preparar($tx, 'premium_' . preg_replace('/[^a-z]/', '', $pa), $em);
        $r = (bool)enviar_mail($em, $as, $tx, $pa === 'br' ? 'Aviso Sul' : (mp_idioma($pa) === 'en' ? 'Hail Ahead' : 'Alerta Sur'), $ht);
        if ($r) ms_enviado('premium_' . preg_replace('/[^a-z]/', '', $pa));
        con_archivo('mail_premium.json', function ($d) use ($em, $r) { $d['enviados'][$em] = ['t' => time(), 'ok' => $r]; return [$d, true]; });
        $r ? $ok++ : $fallo++;
        if ($fallo >= 3 && !$ok) break;
    }
    return ['ok' => true, 'enviados' => $ok, 'fallidos' => $fallo, 'pendientes' => count($dest) - $ok];
}

/* CLI (agentes.sh, cada 10 min): solo si Deik lo prendió. */
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    if (($argv[1] ?? '') === 'vista') { foreach (['br', 'ar', 'py', 'en'] as $pa) { [$as, $tx] = mp_texto('ejemplo@correo.com', $pa); echo "===== $pa: $as\n$tx\n\n"; } exit; }
    if (empty(mp_estado()['activa'])) { echo "mail_premium: apagado\n"; exit; }
    if (!mail_masivo_ok()) { $q = mail_cupo(); echo "mail_premium: esperando cupo del buzón ({$q['usados']} de {$q['limite']} en 24 h; reserva {$q['reserva']} para códigos y bienvenida)\n"; exit; }
    if (mo_destinos()) { $r = mo_correr(4); echo "mail_oferta: {$r['enviados']} ok, {$r['fallidos']} fallo\n"; exit(!$r['enviados'] && $r['fallidos'] ? 3 : 0); }   // primero la oferta corta (los registrados del día, los más calientes)
    if (!mp_destinos()) { echo "mail_premium: terminado\n"; exit; }
    $r = mp_correr(true, 4); echo "mail_premium: {$r['enviados']} ok, {$r['fallidos']} fallo, {$r['pendientes']} pendientes\n";
    if (!$r['enviados'] && $r['fallidos'] && $r['pendientes'] > 0) exit(3);   // correo trabado: el control de la tarea lo marca en rojo
}
