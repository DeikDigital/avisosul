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
    $txt = (string)stream_get_contents($h);
    $datos = trim($txt) !== '' ? json_decode($txt, true) : null;
    if (!is_array($datos)) {
        if (trim($txt) !== '' && trim($txt) !== 'null') {   // archivo roto: se guarda una copia; las cuentas y los pagos no se pisan con una lista vacía
            @copy($ruta, "$ruta.roto");
            if (in_array($nombre, ARCHIVOS_CLAVE, true)) {
                flock($h, LOCK_UN); fclose($h); error_log("Aviso Sul: $nombre no se puede leer, hay copia en $nombre.roto");
                http_response_code(500); echo json_encode(['ok' => false, 'error' => 'almacenamiento']); exit(1);
            }
        }
        $datos = [];
    }
    [$datos, $respuesta] = $fn($datos);
    // primero se arma el texto y recién después se toca el archivo: antes, un texto con caracteres inválidos lo dejaba vacío
    $nuevo = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($nuevo === false) error_log("Aviso Sul: no se pudo guardar $nombre: " . json_last_error_msg());
    elseif ($nuevo !== $txt) {
        rewind($h);
        if (fwrite($h, $nuevo) === strlen($nuevo)) ftruncate($h, strlen($nuevo));
        else { error_log("Aviso Sul: no entró $nombre en el disco"); rewind($h); fwrite($h, $txt); ftruncate($h, strlen($txt)); }
    }
    fflush($h); flock($h, LOCK_UN); fclose($h);
    return $respuesta;
}
const ARCHIVOS_CLAVE = ['cuentas.json', 'cuentas_nv.json', 'premium.json', 'whatsapp_inscritos.json', 'push.json', 'mp_refs.json'];

/* ---- ¿Meta está entregando los WhatsApp? (29/12/2026) ----
   La API acepta el envío (200) y después avisa por el webhook si no lo entregó. Del 23 al 26/12 rechazó todos por un pago
   pendiente (131042) y nadie se enteró. whatsapp_salud.json guarda: ok (último entregado), fallo (último error de NUESTRA cuenta),
   codigo, msg, fallidos {id del mensaje: {t, c}} (los reintenta agente_whatsapp.py) y meta (lo que dice Meta del número). */
const WA_ERR_CUENTA = [131042, 131031, 368, 131045, 133010, 190, 10, 200];   // pago, bloqueo, permisos o token: no sale ninguno
function wa_salud_anotar(array $eventos) {   // [['id', 'estado' => sent|delivered|read|failed, 't', 'codigo', 'msg']]
    con_archivo('whatsapp_salud.json', function ($d) use ($eventos) {
        $f = array_filter((array)($d['fallidos'] ?? []), fn($x) => (int)($x['t'] ?? 0) > time() - 2 * 86400);
        foreach ($eventos as $e) {
            $t = (int)$e['t'];
            if (in_array($e['estado'], ['delivered', 'read'], true)) $d['ok'] = max((int)($d['ok'] ?? 0), $t);
            if ($e['estado'] !== 'failed') continue;
            if ($e['id'] !== '') $f[$e['id']] = ['t' => $t, 'c' => (int)$e['codigo']];
            if (in_array((int)$e['codigo'], WA_ERR_CUENTA, true) && $t >= (int)($d['fallo'] ?? 0)) { $d['fallo'] = $t; $d['codigo'] = (int)$e['codigo']; $d['msg'] = mb_substr((string)$e['msg'], 0, 200); }
        }
        $d['fallidos'] = (object)array_slice($f, -400, null, true);
        return [$d, true];
    });
}
/* null si anda; si no, ['desde','codigo','msg']. Se limpia solo con el primer mensaje entregado o cuando Meta deja de marcar el número como bloqueado. */
function wa_caido() {
    $d = json_decode((string)@file_get_contents(dir_privado() . '/whatsapp_salud.json'), true) ?: [];
    if (($d['meta']['puede'] ?? '') === 'BLOCKED' && (int)($d['meta']['t'] ?? 0) > time() - 6 * 3600) return ['desde' => (int)($d['meta']['desde'] ?? $d['meta']['t']), 'codigo' => (int)($d['meta']['codigo'] ?? 0), 'msg' => (string)($d['meta']['msg'] ?? '')];
    if ((int)($d['fallo'] ?? 0) > (int)($d['ok'] ?? 0)) return ['desde' => (int)$d['fallo'], 'codigo' => (int)($d['codigo'] ?? 0), 'msg' => (string)($d['msg'] ?? '')];
    return null;
}
/* Le pregunta a Meta si el número puede mandar (health_status). Lo corre agentes_control.php, como mucho una vez por hora. */
function wa_revisar_meta() {
    $P = dir_privado(); $c = json_decode((string)@file_get_contents("$P/whatsapp.json"), true) ?: [];
    if (empty($c['activo']) || empty($c['token']) || empty($c['phone_number_id'])) return;
    $s = json_decode((string)@file_get_contents("$P/whatsapp_salud.json"), true) ?: [];
    if (time() - (int)($s['meta']['t'] ?? 0) < (wa_caido() ? 9 : 55) * 60) return;
    $ch = curl_init((getenv('AVISOSUL_GRAPH_URL') ?: 'https://graph.facebook.com/v21.0/') . $c['phone_number_id'] . '?fields=health_status');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['token']]]);
    $j = json_decode((string)curl_exec($ch), true); curl_close($ch);
    if (!is_array($j)) return;   // sin respuesta: no dice nada
    $puede = (string)($j['health_status']['can_send_message'] ?? ''); $er = null;
    foreach ((array)($j['health_status']['entities'] ?? []) as $en) if (($en['can_send_message'] ?? '') === 'BLOCKED' && !empty($en['errors'][0])) { $er = $en['errors'][0]; break; }
    if (!empty($j['error']) && in_array((int)($j['error']['code'] ?? 0), [190, 10, 200], true)) { $puede = 'BLOCKED'; $er = ['error_code' => $j['error']['code'], 'error_description' => $j['error']['message'] ?? '']; }
    con_archivo('whatsapp_salud.json', function ($d) use ($puede, $er) {
        $antes = $d['meta'] ?? [];
        if (isset($d['fallidos'])) $d['fallidos'] = (object)$d['fallidos'];
        if (($antes['puede'] ?? '') === 'BLOCKED' && in_array($puede, ['AVAILABLE', 'LIMITED'], true)) $d['ok'] = max((int)($d['ok'] ?? 0), time());   // se destrabó
        $d['meta'] = ['t' => time(), 'puede' => $puede, 'codigo' => (int)($er['error_code'] ?? 0), 'msg' => mb_substr((string)($er['error_description'] ?? ''), 0, 200),
            'desde' => $puede === 'BLOCKED' ? (($antes['puede'] ?? '') === 'BLOCKED' ? (int)($antes['desde'] ?? time()) : time()) : 0];
        return [$d, true];
    });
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
function enviar_mail($para, $asunto, $texto, $nombre = 'Aviso Sul', $html = null, $remitente = null) {
    $f = dir_privado() . '/smtp.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    $fb = dir_privado() . '/brevo.json'; $b = file_exists($fb) ? (json_decode(file_get_contents($fb), true) ?: []) : [];
    $de = $remitente ?: 'contato@avisosul.com'; $sub = '=?UTF-8?B?' . base64_encode($asunto) . '?=';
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
    // Deik 27/12/2026: los mails de venta, remarketing y recupero frenan hasta 'masivos_hasta' (AAAA-MM-DD, hora UTC; se pone desde
    // /admin/, acao brevo) para que el cupo del mes de Brevo quede para las alertas. Los códigos, la bienvenida y las alertas siguen.
    if (!empty($b['masivos_hasta']) && time() < (int)strtotime($b['masivos_hasta'] . ' 00:00:00 UTC')) return false;
    if (!empty($b['usuario']) && !empty($b['clave']) && empty($b['pausa'])) {
        $u = json_decode((string)@file_get_contents(dir_privado() . '/brevo_uso.json'), true) ?: [];
        $n = (($u['dia'] ?? '') === gmdate('Y-m-d')) ? (int)($u['n'] ?? 0) : 0;
        $nm = (($u['mes'] ?? '') === brevo_ciclo()) ? (int)($u['nm'] ?? 0) : 0;
        [$td, $tm] = brevo_topes();
        $res = $recupero ? 0 : max(0, (int)($b['reserva_recupero'] ?? 30));
        if (alerta_mail_esperando()) return false;   // hay alertas de granizo esperando: primero ellas
        [$ra, $ram] = mail_reserva_alertas($b);
        if ($n < $td - 20 - $res - $ra && $nm < $tm - 50 - $ram) return true;
        // Ojo: enviar_mail() usa Brevo mientras le quede cupo del día, así que caer al cupo de Hostinger acá se comía las
        // reservas de Brevo (lo que pasó el 14/12). Con Brevo cargado y cupo propio, el masivo espera.
        if ($n < $td && $nm < $tm) return false;
    }
    return !alerta_mail_esperando() && mail_cupo()['masivo'] > 0;
}
/* Prioridad de las alertas sobre el marketing (Deik, 15/12/2026: el 14/12 quedaron 30 cuentas sin el mail de granizo en vivo
   porque los mails de venta ya se habían comido el cupo del día). Tres reglas:
   1. Los masivos (ventas, remarketing, recuperos) no tocan una reserva del día ('reserva_alertas' en brevo.json, 60 por defecto)
      ni una del mes ('reserva_alertas_mes', 600 por defecto): eso queda para las alertas.
   2. Mientras granizo_vivo.php tenga mails de alerta en espera (alertas_cola.json de menos de 15 min), los masivos esperan.
   3. Las alertas usan todo el cupo de Brevo salvo 10 del día y 20 del mes, que quedan para los códigos de ingreso. */
function mail_reserva_alertas($b = null) {
    if ($b === null) $b = json_decode((string)@file_get_contents(dir_privado() . '/brevo.json'), true) ?: [];
    return [max(0, (int)($b['reserva_alertas'] ?? 60)), max(0, (int)($b['reserva_alertas_mes'] ?? 600))];
}
function alerta_mail_esperando() {
    $c = json_decode((string)@file_get_contents(dir_privado() . '/alertas_cola.json'), true) ?: [];
    return (int)($c['n'] ?? 0) > 0 && (int)($c['t'] ?? 0) > time() - 15 * 60;
}
function mail_alerta_ok() {
    $fb = dir_privado() . '/brevo.json'; $b = file_exists($fb) ? (json_decode(file_get_contents($fb), true) ?: []) : [];
    if (!empty($b['usuario']) && !empty($b['clave']) && empty($b['pausa'])) {
        $u = json_decode((string)@file_get_contents(dir_privado() . '/brevo_uso.json'), true) ?: [];
        $n = (($u['dia'] ?? '') === gmdate('Y-m-d')) ? (int)($u['n'] ?? 0) : 0;
        $nm = (($u['mes'] ?? '') === brevo_ciclo()) ? (int)($u['nm'] ?? 0) : 0;
        [$td, $tm] = brevo_topes();
        if ($n < $td - 10 && $nm < $tm - 20) return true;
    }
    $q = mail_cupo(); return $q['usados'] < $q['limite'] - 5;
}
/* Registro por episodio de alerta (Deik, 15/12/2026: "no queda registro de cuántos salieron"): cuántos push, mails y WhatsApp
   salieron por cada aviso (granizo en vivo u oficial), más los que quedaron esperando. datos_privados/alertas_registro.json,
   7 días. Lo escriben granizo_vivo.php (mail), push.php (push) y agente_whatsapp.py (WhatsApp); se ve en /admin/ (alertas_registro). */
function alertas_registrar(array $sumas) {   // [clave => ['slug'=>, 'titulo'=>, 'nivel'=>, 'push'=>n, 'mail'=>n, 'wa'=>n, 'mail_espera'=>n (se pisa)]]
    if (!$sumas) return;
    con_archivo('alertas_registro.json', function ($d) use ($sumas) {
        $ahora = time();
        foreach ($sumas as $k => $x) {
            $e = $d[$k] ?? ['slug' => $x['slug'] ?? '', 'titulo' => $x['titulo'] ?? '', 'nivel' => $x['nivel'] ?? '', 'desde' => $ahora, 'push' => 0, 'mail' => 0, 'wa' => 0];
            foreach (['push', 'mail', 'wa'] as $c) $e[$c] = (int)($e[$c] ?? 0) + (int)($x[$c] ?? 0);
            if (isset($x['mail_espera'])) $e['mail_espera'] = (int)$x['mail_espera'];
            foreach (['seguidores', 'cuentas'] as $c) if (isset($x[$c])) $e[$c] = max((int)($e[$c] ?? 0), (int)$x[$c]);
            if (!empty($x['nivel'])) $e['nivel'] = $x['nivel'];
            $e['ult'] = $ahora; $d[$k] = $e;
        }
        foreach ($d as $k => $e) if ((int)($e['ult'] ?? 0) < $ahora - 7 * 86400) unset($d[$k]);
        return [$d, true];
    });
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
