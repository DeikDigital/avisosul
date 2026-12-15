<?php
/* Aviso Sul — utilidades comunes de la API.
   Los datos se guardan fuera de public_html (domains/avisosul.com/datos_privados), nunca en la carpeta publica. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/* Client ID público del proyecto "Aviso Sul" en Google Cloud (se puede reemplazar desde /admin/). */
const GOOGLE_CLIENT_ID = '483433790554-bqvpjs90f02q8tnakbg6uj77hf443m1r.apps.googleusercontent.com';
function dir_privado() {
    $d = dirname(__DIR__, 2) . '/datos_privados';
    if (getenv('AVISOSUL_DATOS')) $d = getenv('AVISOSUL_DATOS');   // para pruebas locales
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}
/* Lee y escribe un JSON con bloqueo, para que dos pedidos simultaneos no se pisen. */
function con_archivo($nombre, $fn) {
    $ruta = dir_privado() . '/' . $nombre;
    $h = fopen($ruta, 'c+');
    if (!$h) { http_response_code(500); echo json_encode(['ok' => false, 'error' => 'almacenamiento']); exit; }
    flock($h, LOCK_EX);
    $txt = stream_get_contents($h);
    $datos = $txt ? json_decode($txt, true) : null;
    if (!is_array($datos)) $datos = [];
    [$datos, $respuesta] = $fn($datos);
    ftruncate($h, 0); rewind($h);
    fwrite($h, json_encode($datos, JSON_UNESCAPED_UNICODE));
    fflush($h); flock($h, LOCK_UN); fclose($h);
    return $respuesta;
}
/* Identificador anonimo del visitante: hash de la IP con una sal propia que cambia cada dia. No se guarda la IP. */
function visitante() {
    $sal_f = dir_privado() . '/sal.txt';
    if (!file_exists($sal_f)) file_put_contents($sal_f, bin2hex(random_bytes(16)));
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? '');
    return substr(hash('sha256', trim(file_get_contents($sal_f)) . '|' . $ip . '|' . gmdate('Y-m-d')), 0, 16);
}
function entrada() {
    $j = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($j) ? $j : [];
}
function salir($arr, $codigo = 200) { http_response_code($codigo); echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; }

/* Envío de mails por el buzón contato@avisosul.com (SMTP de Hostinger con usuario y contraseña, firmado por el dominio:
   no cae en spam). La contraseña la carga Deik en /admin/ (datos_privados/smtp.json). Sin ella, usa mail() del servidor. */
/* Manda por SMTP con SSL (puerto 465). Devuelve true si el servidor aceptó el mail. */
function smtp_mandar($host, $usuario, $clave, $de, $para, $msg) {
    $s = @stream_socket_client("ssl://$host:465", $en, $es, 15); if (!$s) return false;
    stream_set_timeout($s, 15);
    $lee = function () use ($s) { $r = ''; while (($l = fgets($s, 515)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $r; };
    $cmd = function ($x, $ok) use ($s, $lee) { fwrite($s, $x . "\r\n"); $r = $lee(); if (strpos($r, (string)$ok) !== 0) $GLOBALS['SMTP_ULT'] = (string)$ok . ' esperado, vino: ' . trim(mb_substr($r, 0, 200)); return strpos($r, (string)$ok) === 0; };
    $ok = strpos($lee(), '220') === 0 && $cmd('EHLO avisosul.com', 250) && $cmd('AUTH LOGIN', 334) && $cmd(base64_encode($usuario), 334)
        && $cmd(base64_encode($clave), 235) && $cmd("MAIL FROM:<$de>", 250) && $cmd("RCPT TO:<$para>", 250) && $cmd('DATA', 354)
        && $cmd($msg . "\r\n.", 250);
    @fwrite($s, "QUIT\r\n"); fclose($s);
    return $ok;
}
/* Brevo (datos_privados/brevo.json {usuario, clave}). Plan Starter desde el 11/12/2026: 5.000 mails por mes, sin tope diario.
   Se cuentan los del día y los del mes (hora UTC): tope diario BREVO_TOPE (o 'tope_dia' en brevo.json) para que una tanda no
   se coma el mes, y tope mensual BREVO_MES (o 'tope_mes'). Pasado cualquiera de los dos, sigue por Hostinger.
   Pedido de Deik (11/12/2026): 250 por día (antes 1.000), para que una tanda no se coma el mes en pocos días (aun usando los 250
   todos los días, los 4.900 duran unos 20 días), y la cuenta del mes se reinicia el día BREVO_CICLO_DIA, igual que el cupo de Brevo
   (del 11 al 11). No subir el tope diario sin preguntarle: si el mes se termina, tampoco salen los códigos de ingreso por Brevo.
   Los masivos frenan con 20 libres en el día y 50 en el mes, que quedan para códigos, bienvenidas y avisos. */
const BREVO_TOPE = 250;
const BREVO_MES = 4900;
const BREVO_CICLO_DIA = 11;
/* Ciclo mensual de Brevo (hora UTC): '2026-12' es del 11/12 al 10/1. */
function brevo_ciclo() {
    $t = time(); if ((int)gmdate('j', $t) < BREVO_CICLO_DIA) $t = strtotime(gmdate('Y-m-01', $t) . ' -1 month');
    return gmdate('Y-m', $t);
}
function brevo_topes() {
    $b = json_decode((string)@file_get_contents(dir_privado() . '/brevo.json'), true) ?: [];
    return [max(1, (int)($b['tope_dia'] ?? BREVO_TOPE)), max(1, (int)($b['tope_mes'] ?? BREVO_MES))];
}
function brevo_cupo() {
    [$td, $tm] = brevo_topes();
    return con_archivo('brevo_uso.json', function ($d) use ($td, $tm) {
        $hoy = gmdate('Y-m-d'); $mes = brevo_ciclo();
        if (($d['dia'] ?? '') !== $hoy) { $d['dia'] = $hoy; $d['n'] = 0; $d['fallos'] = 0; }
        if (($d['mes'] ?? '') !== $mes) { $d['mes'] = $mes; $d['nm'] = 0; }
        if ($d['n'] >= $td || (int)$d['nm'] >= $tm) return [$d, false];
        $d['n']++; $d['nm'] = (int)$d['nm'] + 1; return [$d, true];
    });
}
function enviar_mail($para, $asunto, $texto, $nombre = 'Aviso Sul', $html = null) {
    $f = dir_privado() . '/smtp.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    $fb = dir_privado() . '/brevo.json'; $b = file_exists($fb) ? (json_decode(file_get_contents($fb), true) ?: []) : [];
    $de = 'contato@avisosul.com'; $sub = '=?UTF-8?B?' . base64_encode($asunto) . '?=';
    $nom = '=?UTF-8?B?' . base64_encode($nombre) . '?=';
    $id = bin2hex(random_bytes(8)) . '@avisosul.com';
    $msg = "From: $nom <$de>\r\nTo: <$para>\r\nSubject: $sub\r\nDate: " . date('r') . "\r\nMessage-ID: <$id>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto));
    if ($html !== null) {   // texto + HTML (el HTML lleva el contador de aperturas): multipart/alternative
        $bd = 'as' . bin2hex(random_bytes(8));
        $msg = "From: $nom <$de>\r\nTo: <$para>\r\nSubject: $sub\r\nDate: " . date('r') . "\r\nMessage-ID: <$id>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$bd\"\r\n\r\n"
            . "--$bd\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto))
            . "--$bd\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$bd--\r\n";
    }
    // 1) Brevo, si está cargado y queda cupo del día
    if (!empty($b['usuario']) && !empty($b['clave']) && empty($b['pausa']) && brevo_cupo()) {
        if (smtp_mandar('smtp-relay.brevo.com', $b['usuario'], $b['clave'], $de, $para, $msg)) return true;
        con_archivo('brevo_uso.json', function ($d) { $d['fallos'] = (int)($d['fallos'] ?? 0) + 1; $d['n'] = max(0, (int)($d['n'] ?? 1) - 1); $d['nm'] = max(0, (int)($d['nm'] ?? 1) - 1); return [$d, true]; });
    }
    // 2) el buzón de Hostinger (plan de prueba: 100 por día en 24 h corridas; ver mail_cupo)
    if (!empty($c['pass'])) { $GLOBALS['SMTP_ULT'] = ''; $okh = smtp_mandar('smtp.hostinger.com', $de, $c['pass'], $de, $para, $msg); mail_anotar($okh, $GLOBALS['SMTP_ULT'] ?: 'sin conexión con smtp.hostinger.com'); if ($okh) return true; }
    // 3) mail() del servidor
    return @mail($para, $sub, $texto, "From: $nom <$de>\r\nContent-Type: text/plain; charset=UTF-8");
}

/* Cupo diario del buzón. El plan de prueba de Hostinger Mail deja 100 envíos por buzón en 24 h corridas (Business Starter: 1.000,
   Premium: 3.000). Los mails masivos (prueba 7 días, Premium, ofertas) frenan antes del límite y dejan una reserva para lo que no
   puede esperar: códigos para entrar, bienvenida y avisos al administrador. El límite se cambia en smtp.json ('limite_dia'). */
function mail_cupo() {
    $f = dir_privado() . '/smtp.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    $lim = max(10, (int)($c['limite_dia'] ?? 100)); $res = max(5, (int)round($lim * 0.25));
    $l = json_decode((string)@file_get_contents(dir_privado() . '/smtp_envios.json'), true) ?: [];
    $usados = count(array_filter((array)($l['t'] ?? []), function ($t) { return $t > time() - 86400; }));
    return ['usados' => $usados, 'limite' => $lim, 'reserva' => $res, 'masivo' => max(0, $lim - $res - $usados),
            'ult_error' => $l['error'] ?? null];
}
function mail_masivo_ok($recupero = false) {
    // con Brevo cargado, los masivos usan su cupo diario y frenan con 20 libres; después, el de Hostinger con su reserva.
    // Deik 13/12: los recuperos de pago (mail_abandono, $recupero = true) tienen además una reserva propia del día
    // ('reserva_recupero' en brevo.json, 30 por defecto) que los demás masivos no pueden usar.
    $fb = dir_privado() . '/brevo.json'; $b = file_exists($fb) ? (json_decode(file_get_contents($fb), true) ?: []) : [];
    if (!empty($b['usuario']) && !empty($b['clave']) && empty($b['pausa'])) {
        $u = json_decode((string)@file_get_contents(dir_privado() . '/brevo_uso.json'), true) ?: [];
        $n = (($u['dia'] ?? '') === gmdate('Y-m-d')) ? (int)($u['n'] ?? 0) : 0;
        $nm = (($u['mes'] ?? '') === brevo_ciclo()) ? (int)($u['nm'] ?? 0) : 0;
        [$td, $tm] = brevo_topes();
        $res = $recupero ? 0 : max(0, (int)($b['reserva_recupero'] ?? 30));
        if ($n < $td - 20 - $res && $nm < $tm - 50) return true;
    }
    return mail_cupo()['masivo'] > 0;
}
function mail_anotar($ok, $err) {
    con_archivo('smtp_envios.json', function ($l) use ($ok, $err) {
        $l = is_array($l) ? $l : [];
        $t = array_values(array_filter((array)($l['t'] ?? []), function ($x) { return $x > time() - 86400; }));
        if ($ok) $t[] = time(); else $l['error'] = ['t' => time(), 'txt' => $err];
        $l['t'] = $t; return [$l, true];
    });
}

/* Premium sin código en el mismo celular que inició el pago.
   La sesión sin verificar (cuentas_nv.json) que abre el checkout queda marcada con la hora. Si en las 72 h siguientes llega
   la compra de ese email (Hotmart o Mercado Pago), esa sesión recibe el Premium sin pedir código. Otras sesiones y otros
   celulares siguen necesitando el código del email. */
function nv_marca_pago($tok) {
    $h = hash('sha256', (string)$tok);
    return con_archivo('cuentas_nv.json', function ($d) use ($h) { if (empty($d[$h]['email'])) return [$d, null]; $d[$h]['pago'] = time(); return [$d, $d[$h]['email']]; });
}
function nv_premium($tok, $n) {
    $em = $n['email'] ?? ''; $ini = (int)($n['pago'] ?? 0); if (!$em || !$ini) return null;
    $f = dir_privado() . '/premium.json'; $p = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; $x = $p[$em] ?? null;
    if (!$x || (int)($x['hasta'] ?? 0) <= time()) return null;
    $ok = !empty($n['premium_ok']) || (time() - $ini < 72 * 3600 && (int)($x['act'] ?? 0) >= $ini - 120);
    if (!$ok) return null;
    if (empty($n['premium_ok'])) { $h = hash('sha256', (string)$tok); con_archivo('cuentas_nv.json', function ($d) use ($h) { if (isset($d[$h])) $d[$h]['premium_ok'] = time(); return [$d, true]; }); }
    return ['hasta' => (int)$x['hasta'], 'plan' => $x['plan'] ?? 'premium', 'estado' => $x['estado'] ?? '', 'pendiente' => $x['pendiente'] ?? null];
}

/* ---- Seguimiento de mails masivos (Deik, 10/12/2026): aperturas (imagen invisible) y clics (el link pasa por /api/m.php).
   Cada destinatario lleva un código corto (firma del email), no el email. Registro en datos_privados/mail_stats.json:
   {campaña: {o: {código: [primera, veces]}, c: {código: [primera, veces]}}}. Ojo: Apple Mail precarga las imágenes,
   así que las aperturas cuentan de más; los clics son el dato firme. */
function ms_clave() { $f = dir_privado() . '/mail_stats_clave.txt'; if (!file_exists($f)) file_put_contents($f, bin2hex(random_bytes(16))); return trim(file_get_contents($f)); }
function ms_cod($em) { return substr(hash_hmac('sha256', strtolower(trim($em)), ms_clave()), 0, 12); }
function ms_firma($camp, $k, $u) { return substr(hash_hmac('sha256', "$camp|$k|$u", ms_clave()), 0, 10); }
/* Suma un envío con seguimiento a la campaña (para calcular tasas). */
function ms_enviado($camp) { con_archivo('mail_stats.json', function ($d) use ($camp) { $d[$camp]['e'] = ($d[$camp]['e'] ?? 0) + 1; return [$d, true]; }); }
/* Resumen por campaña: enviados con seguimiento, aperturas y clics únicos y totales. */
function ms_resumen() {
    $d = json_decode(@file_get_contents(dir_privado() . '/mail_stats.json') ?: '{}', true) ?: []; $out = [];
    foreach ($d as $camp => $x) {
        $e = (int)($x['e'] ?? 0); $o = count($x['o'] ?? []); $c = count($x['c'] ?? []);
        $out[$camp] = ['enviados' => $e, 'abrieron' => $o, 'clic' => $c,
            'aperturas_total' => array_sum(array_map(fn($v) => $v[1], $x['o'] ?? [])), 'clics_total' => array_sum(array_map(fn($v) => $v[1], $x['c'] ?? [])),
            'tasa_apertura' => $e ? round(100 * $o / $e, 1) : null, 'tasa_clic' => $e ? round(100 * $c / $e, 1) : null];
    }
    return $out;
}
/* Devuelve [texto, html] con los links de avisosul.com / hailahead.com rastreados (salvo la baja) y la imagen de apertura. */
function ms_preparar($texto, $camp, $em) {
    $camp = preg_replace('/[^a-z0-9_]/', '', strtolower($camp)); $k = ms_cod($em); $B = 'https://avisosul.com/api/m.php';
    $rastro = function ($u) use ($camp, $k, $B) {
        if (strpos($u, 'bienvenida.php?baja=') !== false) return $u;
        $b = rtrim(strtr(base64_encode($u), '+/', '-_'), '=');
        return "$B?c=$camp&k=$k&u=$b&s=" . ms_firma($camp, $k, $u);
    };
    $re = '#https://(?:www\.)?(?:avisosul|hailahead)\.com/[^\s<>"]*#';
    $tx = preg_replace_callback($re, fn($m) => $rastro($m[0]), $texto);
    $h = htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
    $h = preg_replace_callback('#https://(?:www\.)?(?:avisosul|hailahead)\.com/[^\s<>"]*#', function ($m) use ($rastro) {
        $u = html_entity_decode($m[0], ENT_QUOTES, 'UTF-8'); return '<a href="' . htmlspecialchars($rastro($u), ENT_QUOTES) . '">' . $m[0] . '</a>'; }, $h);
    $html = '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1b2430">'
          . nl2br($h) . '<img src="' . "$B?o=$camp&amp;k=$k" . '" width="1" height="1" alt="" style="display:block;border:0"></body></html>';
    return [$tx, $html];
}
/* Convierte en botón la línea "Etiqueta: https://..." del html que arma ms_preparar (el texto plano queda igual).
   Mails de venta cortos con un solo botón (Deik, 14/12/2026): con el link suelto al final no hacía clic nadie. */
function ms_boton($html, $etiqueta, $color = '#e8590c') {
    $q = preg_quote(htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8'), '#');
    return preg_replace_callback("#$q: <a href=\"([^\"]+)\">[^<]*</a>(?:<br />)?#u", function ($m) use ($etiqueta, $color) {
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0"><tr><td style="border-radius:10px;background:' . $color . '">'
             . '<a href="' . $m[1] . '" style="display:inline-block;padding:14px 26px;font-family:Arial,Helvetica,sans-serif;font-size:17px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:10px">'
             . htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') . ' →</a></td></tr></table>';
    }, $html, 1);
}
