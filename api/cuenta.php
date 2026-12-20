<?php
/* Aviso Sul — cuenta con email (código de 6 dígitos) o con Google, para guardar los ajustes.
   GET  ?cfg=1                         -> {"google": client_id o null}
   GET  ?token=...                     -> {"ok":true,"email":..,"ajustes":{..}}
   POST {"acao":"codigo","email"}      -> manda un código al email (vale 15 min)
   POST {"acao":"verificar","email","codigo"} -> {"ok":true,"token":..}
   POST {"acao":"email","email"}       -> entra sin código: sesión "no verificada" (guarda sus propios ajustes, sin Premium ni pagos)
   POST {"acao":"google","credential"} -> {"ok":true,"token":..}   (credencial de Google Identity Services)
   POST {"acao":"guardar","token","ajustes"} -> guarda los ajustes (máx. 20 KB)
   POST {"acao":"salir","token"}       -> cierra la sesión
   POST {"acao":"borrar","token","confirmar":"BORRAR"} -> borra la cuenta y sus datos
   Datos fuera de public_html. El Client ID de Google va en datos_privados/google.json {"client_id":"..."}. */
require __DIR__ . '/_comun.php';
require __DIR__ . '/_precios.php';
function cfg_google() { $f = dir_privado() . '/google.json'; $c = file_exists($f) ? json_decode(file_get_contents($f), true) : null; return $c['client_id'] ?? GOOGLE_CLIENT_ID; }
function premium_de($em) {
    $f = dir_privado() . '/premium.json'; if (!file_exists($f)) return null;
    $p = json_decode(file_get_contents($f), true); $x = $p[$em] ?? null; if (!$x) return null;
    return ['hasta' => (int)($x['hasta'] ?? 0), 'plan' => $x['plan'] ?? 'premium', 'estado' => $x['estado'] ?? '', 'pendiente' => $x['pendiente'] ?? null, 'tester' => ($x['estado'] ?? '') === 'regalo' && stripos((string)($x['regalo'] ?? ''), 'tester') !== false];
}
function checkout_br() { $f = dir_privado() . '/hotmart.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; $o = []; foreach (($c['checkout'] ?? []) as $k => $u) if (preg_match('#^https://(pay|go)\.hotmart\.com/#', (string)$u)) $o[$k] = $u; return $o ?: null; }
function hm_links($c) { if (!checkout_br()) return null; $p = precios_para($c); $o = []; foreach (PLANES_P as $k) if (!empty($p['br'][$k]['link'])) $o[$k] = $p['br'][$k]['link']; return $o ?: null; }
function mp_ok() { $f = dir_privado() . '/mercadopago.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; return !empty($c['access_token']); }
function revisor() { $f = dir_privado() . '/revisor.json'; $r = file_exists($f) ? json_decode(file_get_contents($f), true) : null; return (!empty($r['email']) && !empty($r['codigo'])) ? $r : null; }
function email_ok($e) { $e = strtolower(trim((string)$e)); return filter_var($e, FILTER_VALIDATE_EMAIL) && strlen($e) <= 120 ? $e : null; }
/* Origen de la visita que manda la app (anuncio, buscador, link): primera y última vez. Solo texto corto, sin datos personales. */
function origen_limpio($o) {
    if (!is_array($o)) return null; $r = [];
    foreach (['pri', 'ult'] as $k) {
        $x = $o[$k] ?? null; if (!is_array($x)) continue; $y = ['t' => (int)($x['t'] ?? 0)];
        foreach (['src', 'med', 'camp', 'ad', 'pag'] as $c) { $v = mb_substr(preg_replace('/[^\p{L}\p{N} ._\/|:+-]/u', '', (string)($x[$c] ?? '')), 0, 80); if ($v !== '') $y[$c] = $v; }
        if (!empty($x['fb'])) $y['fb'] = 1;
        $r[$k] = $y;
    }
    return $r ?: null;
}
/* Referidos (15/12/2026, plan aprobado por Deik): el link de "Avisale a tu familia" lleva utm_content=r<código> del que comparte.
   Cada 2 cuentas NUEVAS que llegan por ese link, el que compartió suma 30 días de Premium de regalo (tope 180 días por referidos).
   datos_privados/referidos.json: cod{código: email}, por{email: [emails que trajo]}, dias{email: días ya regalados}. */
const REF_DIAS = 30; const REF_CADA = 2; const REF_TOPE = 180;
function ref_codigo($em, $tokNv = null) {
    $k = 'r' . ms_cod($em); $h = $tokNv !== null ? hash('sha256', (string)$tokNv) : null;
    con_archivo('referidos.json', function ($d) use ($k, $em, $h) { $d['cod'][$k] = $em; if ($h) $d['nv'][$k] = $h; return [$d, true]; });   // nv: la sesión sin verificar que compartió, para que vea su regalo
    return $k;
}
function ref_estado($em) {
    $f = dir_privado() . '/referidos.json'; $d = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    return ['traidos' => count($d['por'][$em] ?? []), 'dias' => (int)($d['dias'][$em] ?? 0), 'cada' => REF_CADA, 'premio' => REF_DIAS];
}
/* Al crear una cuenta nueva: si llegó por un link de referido, se le anota al que compartió y, cada 2, se regala Premium. */
function ref_anotar($nuevo, $origen) {
    $k = ''; foreach (['pri', 'ult'] as $q) { $a = (string)($origen[$q]['ad'] ?? ''); if (preg_match('/^r[0-9a-f]{12}$/', $a)) { $k = $a; break; } }
    if ($k === '') return;
    $premio = con_archivo('referidos.json', function ($d) use ($k, $nuevo) {
        $quien = $d['cod'][$k] ?? null;
        if (!$quien || $quien === $nuevo) return [$d, null];
        foreach (($d['por'] ?? []) as $lista) if (in_array($nuevo, $lista, true)) return [$d, null];   // cada cuenta cuenta una sola vez
        $d['por'][$quien][] = $nuevo; $n = count($d['por'][$quien]); $ya = (int)($d['dias'][$quien] ?? 0);
        if ($n % REF_CADA !== 0 || $ya >= REF_TOPE) return [$d, null];
        $d['dias'][$quien] = $ya + REF_DIAS; return [$d, [$quien, $d['nv'][$k] ?? null]];
    });
    if (!$premio) return;
    [$premio, $hNv] = $premio;
    if ($hNv) con_archivo('cuentas_nv.json', function ($d) use ($hNv, $premio) {   // la sesión sin verificar que compartió ve el regalo (nv_premium)
        if (($d[$hNv]['email'] ?? '') === $premio) { $d[$hNv]['pago'] = $d[$hNv]['pago'] ?? time(); $d[$hNv]['premium_ok'] = time(); }
        return [$d, true];
    });
    con_archivo('premium.json', function ($p) use ($premio) {
        $x = $p[$premio] ?? []; $base = max(time(), (int)($x['hasta'] ?? 0));
        $p[$premio] = ['hasta' => $base + REF_DIAS * 86400, 'plan' => $x['plan'] ?? 'anual', 'estado' => $x['estado'] ?? 'regalo'] + $x;
        $p[$premio]['hasta'] = $base + REF_DIAS * 86400; if (empty($x)) $p[$premio]['regalo'] = 'referidos';
        return [$p, true];
    });
}
function nueva_sesion($email) {
    $tok = bin2hex(random_bytes(24)); $origen = $GLOBALS['ORIGEN'] ?? null;
    $esNueva = con_archivo('cuentas.json', function ($d) use ($email, $tok, $origen) {
        $nueva = !isset($d[$email]);
        if (!isset($d[$email])) { $d[$email] = ['creado' => time(), 'ajustes' => (object)[], 'ses' => []]; if ($origen) $d[$email]['origen'] = $origen; }
        $d[$email]['ses'][hash('sha256', $tok)] = time();
        $d[$email]['ses'] = array_slice($d[$email]['ses'], -10, null, true);
        $d[$email]['visto'] = time();
        return [$d, $nueva];
    });
    if ($esNueva && $origen) ref_anotar($email, $origen);
    return $tok;
}
function cuenta_de($tok) {
    $h = hash('sha256', (string)$tok);
    return con_archivo('cuentas.json', function ($d) use ($h) {
        foreach ($d as $em => $c) if (isset($c['ses'][$h])) return [$d, [$em, $c]];
        return [$d, null];
    });
}
/* Sesiones sin verificar: archivo aparte, nunca ven ni pisan los datos de una cuenta verificada con el mismo email. */
function nv_de($tok) {
    $h = hash('sha256', (string)$tok);
    return con_archivo('cuentas_nv.json', function ($d) use ($h) { $x = $d[$h] ?? null; if ($x) { $d[$h]['visto'] = time(); } return [$d, $x]; });
}

/* Copia de la sesión en una cookie del servidor (18/12/2026): algunos navegadores borran el localStorage al cerrarse
   (navegador de Instagram/Facebook, Safari tras unos días, limpieza al salir). La cookie la pone el servidor, solo viaja a /api/
   y la app la usa para volver a entrar sola (GET ?sesion=1) si al abrir no encuentra la cuenta guardada. */
function ses_cookie($tok) {
    $o = ['expires' => $tok ? time() + 400 * 86400 : time() - 3600, 'path' => '/api/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax'];
    if (!headers_sent()) setcookie('avs', $tok ?: '', $o);
}
function entro($r) { if (!empty($r['token'])) ses_cookie($r['token']); salir($r); }

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['cfg'])) { $gf = dir_privado() . '/google.json'; $gc = file_exists($gf) ? json_decode(file_get_contents($gf), true) : []; salir(['ok' => true, 'google' => cfg_google(), 'maps' => $gc['maps_key'] ?? null, 'hotmart' => hm_links($_GET['c'] ?? ''), 'hotmart_usd' => (function () { $f = dir_privado() . '/hotmart.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; if (count($c['checkout_usd'] ?? []) !== 3) return null; $o = $c['checkout_usd']; $tu = tormenta_usd($_GET['c'] ?? ''); if ($tu) $o['mensal'] = $tu['link']; return $o; })(), 'hotmart_usd_en' => (function () { $f = dir_privado() . '/hotmart.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; return count($c['checkout_usd_en'] ?? []) === 3 ? $c['checkout_usd_en'] : null; })(), 'hotmart_directo' => (function () { if (!checkout_br()) return null; $f = dir_privado() . '/hotmart.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; if (empty($c['prueba_dias'])) return null; $o = []; foreach (['mensal', 'anual'] as $k) if (!empty($c['checkout'][$k])) $o[$k] = $c['checkout'][$k]; return $o ?: null; })(), 'prueba_br' => (function () { $f = dir_privado() . '/hotmart.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; return (int)($c['prueba_dias'] ?? 0); })(), 'mp' => mp_ok(), 'prueba_ar' => (function () { $f = dir_privado() . '/mercadopago.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; return max(0, min(30, (int)($c['prueba_dias'] ?? 0))); })(), 'mp_cuotas' => (function () { $f = dir_privado() . '/mercadopago.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; return (int)($c['cuotas_sin_interes'] ?? 0); })(), 'paddle' => array_values(array_filter(['br', 'us'], 'paddle_activo'))]); }
    if (isset($_GET['sesion'])) {   // volver a entrar con la cookie cuando el navegador borró el localStorage
        $t = preg_replace('/[^a-f0-9]/', '', (string)($_COOKIE['avs'] ?? ''));
        if (strlen($t) !== 48) salir(['ok' => false]);
        $c = cuenta_de($t); if ($c) entro(['ok' => true, 'token' => $t, 'email' => $c[0]]);
        $n = nv_de($t); if ($n && !empty($n['email'])) entro(['ok' => true, 'token' => $t, 'email' => $n['email'], 'nv' => true]);
        ses_cookie(''); salir(['ok' => false]);
    }
    $tk = (string)($_GET['token'] ?? '');
    if ($tk !== '' && ($_COOKIE['avs'] ?? '') !== $tk && preg_match('/^[a-f0-9]{48}$/', $tk)) { $ck = true; } else $ck = false;
    $c = cuenta_de($_GET['token'] ?? '');
    if ($c && $ck) ses_cookie($tk);
    if (!$c) { $n = nv_de($_GET['token'] ?? ''); if ($n && $ck) ses_cookie($tk); if ($n) salir(['ok' => true, 'email' => $n['email'], 'ajustes' => $n['ajustes'] ?? (object)[], 'premium' => nv_premium($_GET['token'] ?? '', $n), 'nv' => true, 'ref' => ref_codigo($n['email'], $tk), 'referidos' => ref_estado($n['email'])]); }
    if (!$c) salir(['ok' => false, 'error' => 'sesion'], 401);
    salir(['ok' => true, 'email' => $c[0], 'ajustes' => $c[1]['ajustes'] ?? (object)[], 'premium' => premium_de($c[0]), 'ref' => ref_codigo($c[0]), 'referidos' => ref_estado($c[0])]);
}
$e = entrada(); $acao = $e['acao'] ?? ''; $ORIGEN = origen_limpio($e['origen'] ?? null);

if ($acao === 'pago_inicio') {   // la sesión sin verificar que abre el pago queda habilitada para recibir el Premium de esa compra
    $em = nv_marca_pago($e['token'] ?? '');
    // registro de quién abrió el pago (Hotmart o Paddle), para ver en /admin/ los pagos sin terminar y recuperarlos
    $h = hash('sha256', (string)($e['token'] ?? ''));
    $quien = $em ?: con_archivo('cuentas.json', function ($d) use ($h) { foreach ($d as $x => $c) if (isset($c['ses'][$h])) return [$d, $x]; return [$d, null]; });
    if ($quien) {
        $plan = preg_replace('/[^a-z]/', '', (string)($e['plan'] ?? '')); $pais = preg_replace('/[^a-z]/', '', (string)($e['pais'] ?? ''));
        $via = in_array($e['via'] ?? '', ['hotmart', 'paddle'], true) ? $e['via'] : '';
        con_archivo('pagos_inicio.json', function ($l) use ($quien, $plan, $pais, $via, $ORIGEN) {
            $l[] = ['t' => time(), 'e' => $quien, 'plan' => $plan, 'pais' => $pais, 'via' => $via] + ($ORIGEN ? ['o' => $ORIGEN] : []); return [array_slice($l, -1000), true];
        });
    }
    salir(['ok' => true, 'nv' => (bool)$em]);
}

if ($acao === 'codigo') {
    $em = email_ok($e['email'] ?? ''); if (!$em) salir(['ok' => false, 'error' => 'email'], 400);
    $rv = revisor(); if ($rv && $em === $rv['email']) salir(['ok' => true]);   // cuenta de revisión de Google: código fijo, no se manda mail
    $vis = visitante(); $cod = (string)random_int(100000, 999999);
    $r = con_archivo('cuentas_codigos.json', function ($d) use ($em, $cod, $vis) {
        $d = array_filter($d, fn($x) => $x['t'] > time() - 3600);
        $n = 0; foreach ($d as $x) if (($x['v'] ?? '') === $vis) $n++;
        if ($n >= 5) return [$d, false];
        $d[$em] = ['h' => hash('sha256', $em . '|' . $cod), 't' => time(), 'v' => $vis, 'i' => 0];
        return [$d, true];
    });
    if (!$r) salir(['ok' => false, 'error' => 'limite'], 429);
    $asunto = 'Seu código do Aviso Sul / Tu código de Aviso Sul: ' . $cod;
    $txt = "Seu código para entrar no Aviso Sul é: $cod\nTu código para entrar en Aviso Sul es: $cod\n\nVale por 15 minutos. Se não foi você, ignore este e-mail.\nSi no fuiste vos, ignorá este mail.\n\nhttps://avisosul.com";
    $ok = enviar_mail($em, $asunto, $txt);
    salir(['ok' => (bool)$ok, 'error' => $ok ? null : 'envio']);
}
if ($acao === 'email') {
    $em = email_ok($e['email'] ?? ''); if (!$em) salir(['ok' => false, 'error' => 'email'], 400);
    $vis = visitante(); $tok = bin2hex(random_bytes(24));
    $ok = con_archivo('cuentas_nv.json', function ($d) use ($em, $tok, $vis, $ORIGEN) {
        $n = 0; foreach ($d as $x) if (($x['v'] ?? '') === $vis && $x['t'] > time() - 3600) $n++;
        if ($n >= 20) return [$d, false];
        $ya = false; foreach ($d as $x) if (($x['email'] ?? '') === $em) { $ya = true; break; }
        $d[hash('sha256', $tok)] = ['email' => $em, 't' => time(), 'v' => $vis, 'ajustes' => (object)[]] + ($ORIGEN ? ['origen' => $ORIGEN] : []);
        return [$d, $ya ? 'ya' : 'nueva'];
    });
    if (!$ok) salir(['ok' => false, 'error' => 'limite'], 429);
    if ($ORIGEN && $ok === 'nueva') { $cf = dir_privado() . '/cuentas.json'; $cu = file_exists($cf) ? (json_decode(file_get_contents($cf), true) ?: []) : []; if (!isset($cu[$em])) ref_anotar($em, $ORIGEN); }   // ref_anotar ignora a quien ya se anotó
    entro(['ok' => true, 'token' => $tok, 'email' => $em, 'nv' => true]);
}
if ($acao === 'verificar') {
    $em = email_ok($e['email'] ?? ''); $cod = preg_replace('/\D/', '', (string)($e['codigo'] ?? ''));
    if (!$em || strlen($cod) !== 6) salir(['ok' => false, 'error' => 'datos'], 400);
    $rv = revisor();
    if ($rv && $em === $rv['email']) {
        $vis = visitante();
        $bloq = con_archivo('revisor_fallos.json', function ($d) use ($vis) { $d = array_filter($d, fn($t) => max((array)$t) > time() - 3600); return [$d, count((array)($d[$vis] ?? [])) >= 8]; });
        if ($bloq) salir(['ok' => false, 'error' => 'limite'], 429);
        if (!hash_equals((string)$rv['codigo'], $cod)) { con_archivo('revisor_fallos.json', function ($d) use ($vis) { $d[$vis][] = time(); return [$d, true]; }); salir(['ok' => false, 'error' => 'codigo']); } entro(['ok' => true, 'token' => nueva_sesion($em), 'email' => $em, 'premium' => premium_de($em)]); }
    $ok = con_archivo('cuentas_codigos.json', function ($d) use ($em, $cod) {
        $x = $d[$em] ?? null;
        if (!$x || $x['t'] < time() - 900 || $x['i'] >= 5) return [$d, false];
        if (!hash_equals($x['h'], hash('sha256', $em . '|' . $cod))) { $d[$em]['i']++; return [$d, false]; }
        unset($d[$em]); return [$d, true];
    });
    if (!$ok) salir(['ok' => false, 'error' => 'codigo']);
    entro(['ok' => true, 'token' => nueva_sesion($em), 'email' => $em, 'premium' => premium_de($em)]);
}
if ($acao === 'google') {
    $cid = cfg_google(); if (!$cid) salir(['ok' => false, 'error' => 'sin_google'], 400);
    $cred = (string)($e['credential'] ?? '');
    $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($cred));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $j = json_decode(curl_exec($ch) ?: '', true); curl_close($ch);
    if (!$j || ($j['aud'] ?? '') !== $cid || ($j['email_verified'] ?? '') !== 'true' || !in_array($j['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'])) salir(['ok' => false, 'error' => 'google'], 401);
    $em = email_ok($j['email'] ?? ''); if (!$em) salir(['ok' => false, 'error' => 'google'], 401);
    $nom = mb_substr(trim(preg_replace('/[^\p{L}\p{M} \'.-]/u', '', (string)($j['name'] ?? ''))), 0, 80);
    entro(['ok' => true, 'token' => nueva_sesion($em), 'email' => $em, 'premium' => premium_de($em), 'nombre' => $nom]);
}
if ($acao === 'guardar') {
    $aj = $e['ajustes'] ?? null; if (!is_array($aj) || strlen(json_encode($aj)) > 20000) salir(['ok' => false, 'error' => 'ajustes'], 400);
    $h = hash('sha256', (string)($e['token'] ?? ''));
    $r = con_archivo('cuentas.json', function ($d) use ($h, $aj) {
        foreach ($d as $em => $c) if (isset($c['ses'][$h])) { $d[$em]['ajustes'] = $aj; $d[$em]['visto'] = time(); return [$d, true]; }
        return [$d, false];
    });
    if (!$r) $r = con_archivo('cuentas_nv.json', function ($d) use ($h, $aj) { if (!isset($d[$h])) return [$d, false]; $d[$h]['ajustes'] = $aj; $d[$h]['visto'] = time(); return [$d, true]; });
    salir(['ok' => $r], $r ? 200 : 401);
}
if ($acao === 'salir') {
    $h = hash('sha256', (string)($e['token'] ?? ''));
    con_archivo('cuentas.json', function ($d) use ($h) { foreach ($d as $em => $c) unset($d[$em]['ses'][$h]); return [$d, true]; });
    con_archivo('cuentas_nv.json', function ($d) use ($h) { unset($d[$h]); return [$d, true]; });
    ses_cookie(''); salir(['ok' => true]);
}
if ($acao === 'borrar') {   // borra la cuenta y sus datos. Pide confirmar=BORRAR. Se conserva solo el registro de pagos de Premium (obligación contable).
    if (($e['confirmar'] ?? '') !== 'BORRAR') salir(['ok' => false, 'error' => 'confirmar'], 400);
    $h = hash('sha256', (string)($e['token'] ?? ''));
    $em = con_archivo('cuentas.json', function ($d) use ($h) {
        foreach ($d as $em => $c) if (isset($c['ses'][$h])) { unset($d[$em]); return [$d, $em]; }
        return [$d, null];
    });
    $nv = con_archivo('cuentas_nv.json', function ($d) use ($h) { if (!isset($d[$h])) return [$d, false]; unset($d[$h]); return [$d, true]; });
    if (!$em && !$nv) salir(['ok' => false, 'error' => 'sesion'], 401);
    ses_cookie('');
    if ($em) {
        con_archivo('push.json', function ($d) use ($em) { foreach ($d as $id => $x) if (strtolower((string)($x['email'] ?? '')) === $em) unset($d[$id]); return [$d, true]; });
        con_archivo('whatsapp_inscritos.json', function ($d) use ($em) { foreach ($d as $tel => $x) if (strtolower((string)($x['email'] ?? '')) === $em) unset($d[$tel]); return [$d, true]; });
        con_archivo('bienvenida.json', function ($d) use ($em) { unset($d['cuentas'][$em]); return [$d, true]; });
        con_archivo('cuentas_codigos.json', function ($d) use ($em) { unset($d[$em]); return [$d, true]; });
    }
    salir(['ok' => true]);
}
salir(['ok' => false, 'error' => 'acao'], 400);
