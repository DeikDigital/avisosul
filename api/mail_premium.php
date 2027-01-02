<?php
/* Aviso Sul / Alerta Sur / Hail Ahead — mail único "lo nuevo de Premium" a todas las cuentas que no son Premium,
   en el idioma de cada una (pt Brasil, es Argentina/Uruguay/Paraguay/Bolivia, en Hail Ahead). Pedido de Deik (9/12/2026).
   Arranca APAGADO: se prende desde /admin/ (acao 'mail_premium', {activar:true}) solo con el OK de Deik.
   Prendido, la tarea programada (agentes.sh) manda 4 cada 10 min (límite por hora del correo de Hostinger).
   Registro en datos_privados/mail_premium.json: {activa, enviados:{email:{t,ok}}}. Mismo link de baja que la bienvenida. */
defined('BV_LIB') || define('BV_LIB', 1);
require_once __DIR__ . '/bienvenida.php';

function mp_idioma($pais) { return $pais === 'br' ? 'pt' : (in_array($pais, ['en', 'us', 'au', 'ca', 'za', 'gb', 'ie', 'zm', 'zw', 'mw'], true) ? 'en' : 'es'); }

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

/* Mail corto con un solo botón y el anual primero (Deik, 13-14/12/2026: el primer texto, largo y con el link al final,
   tuvo ~40 % de apertura y 0 clics). Devuelve [asunto, texto, etiqueta del botón]. */
function mp_texto($em, $pais) {
    $id = mp_idioma($pais); $o = mp_oferta($pais); $baja = bv_link_baja($em);
    $utm = 'utm_source=mail&utm_medium=email&utm_campaign=premium_dic2';
    if ($id === 'pt') {
        $link = "https://avisosul.com/app/?$utm#premium";
        $d = (int)($o['prueba'] ?? 0);
        $of = $o ? ($d ? "Teste $d dias grátis no plano anual. Depois fica {$o['precio']} por ano ({$o['mes']} por mês). Se cancelar antes, não paga nada." : "Plano anual: {$o['precio']} ({$o['mes']} por mês).") : '';
        $bt = $d ? "Testar $d dias grátis" : 'Ver o Premium';
        return [$d ? "Teste $d dias grátis: o aviso de temporal no seu WhatsApp" : 'O aviso de temporal no seu WhatsApp',
"Olá,

Com o Aviso Sul Premium, o aviso de temporal e granizo chega no seu WhatsApp, mesmo com o app fechado. Para a sua casa e para até 10 lugares da família.

$of

$bt: $link

Equipe Aviso Sul

—
Aviso Sul · avisosul.com
Você recebe este e-mail porque criou uma conta. Para não receber mais: $baja", $bt];
    }
    if ($id === 'en') {
        $link = "https://hailahead.com/app/?$utm#premium";
        $d = (int)($o['prueba'] ?? 0);
        $of = $o ? ($d ? "Try the yearly plan free for $d days. Then it is {$o['precio']} a year ({$o['mes']} a month). Cancel before and you pay nothing." : "Yearly plan: {$o['precio']} ({$o['mes']} a month).") : 'For a limited time Premium is free.';
        $bt = !$o ? 'Turn on Premium' : ($d ? "Try $d days free" : 'See Premium');
        return [$d ? "Try Premium free for $d days" : 'Storm warnings before they hit, with Premium',
"Hi,

With Hail Ahead Premium you get a heads-up before hail and storms reach your place, at the distance you choose, for up to 10 places.

$of

$bt: $link

The Hail Ahead team

—
Hail Ahead · hailahead.com
You get this email because you created an account. To stop receiving them: $baja", $bt];
    }
    $marca = 'Alerta Sur'; $link = "https://avisosul.com/app/?$utm#premium";
    $d = (int)($o['prueba'] ?? 0);
    $of = $o ? ($d ? "Probá el plan anual $d días gratis. Después queda en {$o['precio']} por año ({$o['mes']} por mes). Si cancelás antes, no pagás nada." : "Plan anual: {$o['precio']} ({$o['mes']} por mes).") : 'Por tiempo limitado Premium es gratis.';
    $bt = !$o ? 'Activar Premium gratis' : ($d ? "Probar $d días gratis" : 'Quiero Premium anual');
    $as = $d ? "Probá Premium $d días gratis: el aviso de tormenta en tu WhatsApp" : ($o ? 'El aviso de tormenta en tu WhatsApp, con Premium' : 'Premium gratis por tiempo limitado');
    if ($pais === 'ar' && ($n = mo_numeros())) { $of = mo_linea($n); $link = mo_link($em); $bt = 'Quiero el anual a ' . $n['precio']; $as = "Premium anual a {$n['precio']} hasta el {$n['hasta']}"; }
    return [$as,
"Hola,

Con $marca Premium, el aviso de tormenta y granizo te llega al WhatsApp aunque no abras la app. Para tu casa y hasta 10 lugares de tu familia.

$of

$bt: $link

Equipo $marca

—
$marca · avisosul.com
Recibís este mail porque creaste una cuenta. Para no recibir más: $baja", $bt];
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
function mo_linea($n) { return "Oferta de Navidad hasta el {$n['hasta']}: el plan anual a {$n['precio']} en vez de {$n['luego']}" . ($n['cuotas'] ? " (o {$n['cuotas']})" : '') . ". Son {$n['mes']} por mes."; }
function mo_texto($em) {
    $n = mo_numeros(); $baja = bv_link_baja($em); $link = mo_link($em); $bt = 'Quiero el anual a ' . $n['precio'];
    return ["Premium anual a {$n['precio']} hasta el {$n['hasta']}",
"Hola,

Con Alerta Sur Premium, el aviso de tormenta y granizo te llega al WhatsApp aunque no abras la app. Para tu casa y hasta 10 lugares de tu familia.

" . mo_linea($n) . "

$bt: $link

Equipo Alerta Sur

—
Alerta Sur · avisosul.com
Recibís este mail porque creaste una cuenta. Para no recibir más: $baja", $bt];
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
        [$as, $tx, $bt] = mo_texto($em); [$tx, $ht] = ms_preparar($tx, 'oferta2_ar', $em); $ht = ms_boton($ht, $bt); $r = (bool)enviar_mail($em, $as, $tx, 'Alerta Sur', $ht); if ($r) ms_enviado('oferta2_ar');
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
        [$as, $tx, $bt] = mp_texto($em, $pa);
        [$tx, $ht] = ms_preparar($tx, 'premium2_' . preg_replace('/[^a-z]/', '', $pa), $em); $ht = ms_boton($ht, $bt);   // premium2_*: el texto corto, para comparar con el primero
        $r = (bool)enviar_mail($em, $as, $tx, $pa === 'br' ? 'Aviso Sul' : (mp_idioma($pa) === 'en' ? 'Hail Ahead' : 'Alerta Sur'), $ht);
        if ($r) ms_enviado('premium2_' . preg_replace('/[^a-z]/', '', $pa));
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
