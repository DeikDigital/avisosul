<?php
/* Alerta Sur (Argentina) — cobro de Premium con Mercado Pago (Checkout Pro, pago único por período).
   POST {"acao":"checkout","token":<sesion de la cuenta>,"plan":"mensal|temporada|anual"}
        -> crea el cobro y devuelve {"ok":true,"url":<checkout de Mercado Pago>}
        Usa la API de Orders (POST /v1/orders). Si falla, cae a la API de Preferences (se va a discontinuar).
   POST/GET ?hook=1  -> aviso de Mercado Pago (webhook). Acepta los eventos "order" (Orders) y "payment" (Pagos legacy).
        Se consulta el cobro a la API de Mercado Pago (fuente de verdad) y, si está acreditado,
        se activa Premium en datos_privados/premium.json para el email de la cuenta.

   datos_privados/mercadopago.json (lo completa Deik desde /admin/, nunca va al repositorio):
   { "access_token": "APP_USR-...", "webhook_secret": "opcional: clave secreta de Webhooks",
     "precios": { "mensal": 4990, "temporada": 14990, "anual": 29990 }, "api": "orders|preferences (opcional)" }
   Planes: mensal = 31 días, anual = 366 días, temporada = hasta el 31/03. Reembolso o contracargo quitan Premium.
   Un mismo cobro se cuenta una sola vez aunque lleguen avisos de "order" y de "payment": la marca es la referencia externa. */
require __DIR__ . '/_comun.php';
require __DIR__ . '/_precios.php';

function cfg_mp() { $f = dir_privado() . '/mercadopago.json'; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function mp_api($metodo, $ruta, $cfg, $cuerpo = null) {
    $ch = curl_init(($cfg['api_base'] ?? 'https://api.mercadopago.com') . $ruta);   // api_base solo para pruebas locales
    $h = ['Authorization: Bearer ' . $cfg['access_token'], 'Content-Type: application/json'];
    if ($cuerpo !== null) $h[] = 'X-Idempotency-Key: ' . bin2hex(random_bytes(16));
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
    if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
    $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$code, json_decode($r ?: '', true)];
}
function cuenta_email($tok) {
    $h = hash('sha256', (string)$tok);
    $em = con_archivo('cuentas.json', function ($d) use ($h) { foreach ($d as $em => $c) if (isset($c['ses'][$h])) return [$d, $em]; return [$d, null]; });
    return $em ?: con_archivo('cuentas_nv.json', function ($d) use ($h) { return [$d, $d[$h]['email'] ?? null]; });   // sesión sin verificar: puede pagar; el Premium solo llega a esa sesión
}
/* Referencia externa corta (Orders admite hasta 64 caracteres): "as<16 hex>", con el email y el plan guardados aparte.
   Las referencias viejas "email|plan|nonce" se siguen entendiendo. */
function ref_nueva($email, $plan) {
    $ref = 'as' . bin2hex(random_bytes(8));
    con_archivo('mp_refs.json', function ($m) use ($ref, $email, $plan) {
        $m[$ref] = ['e' => $email, 'p' => $plan, 't' => time()];
        if (count($m) > 5000) $m = array_slice($m, -4000, null, true);
        return [$m, true];
    });
    return $ref;
}
function ref_leer($ref) {
    $ref = (string)$ref;
    if (strpos($ref, '|') !== false) { $x = explode('|', $ref); return [strtolower($x[0] ?? ''), $x[1] ?? '']; }
    return con_archivo('mp_refs.json', function ($m) use ($ref) { $x = $m[$ref] ?? null; return [$m, $x ? [$x['e'], $x['p']] : ['', '']]; });
}
$PLANES = ['mensal' => ['dias' => 31, 'nombre' => 'Mensual'], 'anual' => ['dias' => 366, 'nombre' => 'Anual'], 'temporada' => ['hasta' => '03-31', 'nombre' => 'Pase de temporada']];
$cfg = cfg_mp();
/* $vieja: la marca que usaba antes el mismo cobro (hasta el 29/12/2026), para no contarlo dos veces. */
function aplicar($email, $plan, $st, $refExt, $vieja = null) {
    global $PLANES; $pl = $PLANES[$plan]; $mk = fn($r) => 'mr' . substr(hash('sha256', $r), 0, 20); $tx = $mk($refExt);   // una marca por cobro, venga por order, payment o verificación
    $tv = $vieja !== null ? $mk($vieja) : null;
    return con_archivo('premium.json', function ($p) use ($email, $plan, $pl, $st, $tx, $tv) {
        $x = $p[$email] ?? ['hasta' => 0, 'tx' => []]; $ahora = time();
        if ($tv && in_array($tv, $x['tx'] ?? [], true) && !in_array($tx, $x['tx'], true)) $x['tx'][] = $tx;
        if ($st === 'approved') {
            if (in_array($tx, $x['tx'] ?? [], true)) return [$p, 'ya contado'];
            if (!empty($pl['hasta'])) { [$m, $d] = array_map('intval', explode('-', $pl['hasta'])); $y = (int)date('Y'); $lim = mktime(23, 59, 59, $m, $d, $y); if ($lim < $ahora) $lim = mktime(23, 59, 59, $m, $d, $y + 1); $x['hasta'] = max($x['hasta'] ?? 0, $lim); }
            else $x['hasta'] = max($x['hasta'] ?? 0, $ahora) + ($pl['dias'] + 1) * 86400;
            $x['plan'] = $plan; $x['estado'] = 'activa'; $x['fuente'] = 'mercadopago';
            $x['tx'] = array_slice(array_merge($x['tx'] ?? [], [$tx]), -40);
        } elseif (in_array($st, ['refunded', 'charged_back'], true) && in_array($tx, $x['tx'] ?? [], true)) {
            if (($x['estado'] ?? '') === $st) return [$p, $st];
            $x['hasta'] = min($x['hasta'] ?? 0, $ahora); $x['estado'] = $st;
        } else {
            return [$p, $st];
        }
        $x['act'] = $ahora; $p[$email] = $x; return [$p, $x['estado']];
    });
}

/* Cada cobro de una suscripción llega dos veces: como "payment" y como "subscription_authorized_payment". Los dos llevan el mismo
   número de pago, así que la marca es ese número (si no, un cobro sumaba dos años y un reembolso no quitaba el Premium). */
function mp_marca($pago, $ref) { return ($pago['operation_type'] ?? '') === 'recurring_payment' && !empty($pago['id']) ? 'rp#' . $pago['id'] : $ref; }

/* ---------- anual con prueba gratis (suscripción de Mercado Pago con tarjeta) ----------
   Con "prueba_dias" > 0 en mercadopago.json, el plan anual se cobra como suscripción anual (preapproval) con N días gratis:
   la persona carga la tarjeta, recibe Premium por los días de prueba y Mercado Pago cobra solo al terminar la prueba, y
   después cada año, salvo que cancele. El cobro de cada año (authorized_payment) suma 366 días; si cancela, no se suma más. */
function mp_prueba_dias($cfg) { return max(0, min(30, (int)($cfg['prueba_dias'] ?? 0))); }
function aplicar_prueba($email, $refExt, $dias) {
    $tx = 'mt' . substr(hash('sha256', $refExt), 0, 20);
    return con_archivo('premium.json', function ($p) use ($email, $dias, $tx) {
        $x = $p[$email] ?? ['hasta' => 0, 'tx' => []]; $ahora = time();
        if (in_array($tx, $x['tx'] ?? [], true)) return [$p, 'ya contado'];
        $x['hasta'] = max($x['hasta'] ?? 0, $ahora + ($dias + 1) * 86400);
        $x['plan'] = 'anual'; $x['estado'] = 'activa'; $x['fuente'] = 'mercadopago'; $x['prueba'] = $ahora;
        $x['tx'] = array_slice(array_merge($x['tx'] ?? [], [$tx]), -40); $x['act'] = $ahora;
        $p[$email] = $x; return [$p, 'prueba'];
    });
}
/* Estado de una suscripción: si está autorizada da la prueba; anota el evento como los demás cobros. */
function mp_suscripcion($pre, $cfg) {
    $refExt = (string)($pre['external_reference'] ?? ''); [$email, $plan] = ref_leer($refExt); $email = strtolower((string)$email);
    $st = strtolower((string)($pre['status'] ?? ''));
    $dias = (int)($pre['auto_recurring']['free_trial']['frequency'] ?? 0) ?: mp_prueba_dias($cfg);
    con_archivo('mp_eventos.json', function ($l) use ($pre, $email, $st) {
        $l[] = ['t' => time(), 'pago' => 'sus:' . ($pre['id'] ?? ''), 'email' => $email, 'plan' => 'anual', 'estado' => 'suscripcion/' . $st, 'monto' => 0];
        return [array_slice($l, -300), true];
    });
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'sin referencia';
    return $st === 'authorized' ? aplicar_prueba($email, $refExt, $dias) : $st;
}

/* ---------- webhook ---------- */
if (isset($_GET['hook'])) {
    if (empty($cfg['access_token'])) salir(['ok' => false], 503);
    $raw = file_get_contents('php://input'); $j = json_decode($raw ?: '', true) ?: [];
    $tipo = $j['type'] ?? ($_GET['type'] ?? ($_GET['topic'] ?? ''));
    $id = (string)($j['data']['id'] ?? ($_GET['data_id'] ?? ($_GET['data.id'] ?? ($_GET['id'] ?? ''))));
    // firma (x-signature: ts=...,v1=...) si Deik cargó la clave secreta de Webhooks
    if (!empty($cfg['webhook_secret']) && !empty($_SERVER['HTTP_X_SIGNATURE'])) {
        $p = []; foreach (explode(',', $_SERVER['HTTP_X_SIGNATURE']) as $kv) { [$k, $v] = array_pad(explode('=', trim($kv), 2), 2, ''); $p[$k] = $v; }
        $man = 'id:' . strtolower($id) . ';request-id:' . ($_SERVER['HTTP_X_REQUEST_ID'] ?? '') . ';ts:' . ($p['ts'] ?? '') . ';';
        if (!hash_equals(hash_hmac('sha256', $man, $cfg['webhook_secret']), $p['v1'] ?? '')) salir(['ok' => false, 'error' => 'firma'], 401);
    }
    if ($tipo === 'order' && preg_match('/^[A-Za-z0-9_-]{4,64}$/', $id)) {
        [$code, $o] = mp_api('GET', '/v1/orders/' . rawurlencode($id), $cfg);
        if ($code === 404) salir(['ok' => true, 'nota' => 'no existe']);   // avisos de prueba o de otra cuenta: no reintentar
        if ($code !== 200 || !$o) salir(['ok' => false, 'error' => 'consulta'], 502);   // Mercado Pago reintenta
        $s = strtolower((string)($o['status'] ?? '')); $sd = strtolower((string)($o['status_detail'] ?? ''));
        if (in_array($s, ['refunded', 'charged_back'], true) || in_array($sd, ['refunded', 'charged_back'], true)) $st = in_array('charged_back', [$s, $sd], true) ? 'charged_back' : 'refunded';
        elseif ($s === 'processed' && in_array($sd, ['accredited', 'processed', ''], true)) $st = 'approved';
        else $st = $s . ($sd ? '/' . $sd : '');
        $refExt = (string)($o['external_reference'] ?? ''); $monto = $o['total_paid_amount'] ?? ($o['total_amount'] ?? null); $cobro = 'ord:' . $id;
    } elseif ($tipo === 'payment' && preg_match('/^\d+$/', $id)) {
        [$code, $pago] = mp_api('GET', '/v1/payments/' . $id, $cfg);
        if ($code === 404) salir(['ok' => true, 'nota' => 'no existe']);
        if ($code !== 200 || !$pago) salir(['ok' => false, 'error' => 'consulta'], 502);
        $st = (string)($pago['status'] ?? ''); $refExt = (string)($pago['external_reference'] ?? ''); $monto = $pago['transaction_amount'] ?? null; $cobro = 'pago:' . $id; $marca = mp_marca($pago, $refExt);
    } elseif (in_array($tipo, ['subscription_preapproval', 'preapproval'], true) && preg_match('/^[A-Za-z0-9_-]{4,64}$/', $id)) {
        [$code, $pre] = mp_api('GET', '/preapproval/' . rawurlencode($id), $cfg);
        if ($code === 404) salir(['ok' => true, 'nota' => 'no existe']);
        if ($code !== 200 || !$pre) salir(['ok' => false, 'error' => 'consulta'], 502);
        salir(['ok' => true, 'estado' => mp_suscripcion($pre, $cfg)]);
    } elseif (in_array($tipo, ['subscription_authorized_payment', 'authorized_payment'], true) && preg_match('/^\d+$/', $id)) {
        // cobro de la suscripción (al terminar la prueba y después cada año): suma 366 días al Premium
        [$code, $ap] = mp_api('GET', '/authorized_payments/' . $id, $cfg);
        if ($code === 404) salir(['ok' => true, 'nota' => 'no existe']);
        if ($code !== 200 || !$ap) salir(['ok' => false, 'error' => 'consulta'], 502);
        $preId = (string)($ap['preapproval_id'] ?? ''); $refExt = (string)($ap['external_reference'] ?? '');
        if ($refExt === '' && $preId !== '') { [$c2, $pre] = mp_api('GET', '/preapproval/' . rawurlencode($preId), $cfg); $refExt = (string)($pre['external_reference'] ?? ''); }
        $ps = strtolower((string)($ap['payment']['status'] ?? ($ap['status'] ?? '')));
        $st = $ps === 'approved' || $ps === 'processed' ? 'approved' : (in_array($ps, ['refunded', 'charged_back'], true) ? $ps : $ps);
        $monto = $ap['transaction_amount'] ?? null; $cobro = 'cuota:' . $id; $vieja = $refExt . '#' . $id;   // una marca por cada cobro anual
        $marca = !empty($ap['payment']['id']) ? 'rp#' . $ap['payment']['id'] : $vieja;
        [$email, $plan] = ref_leer($refExt); $email = strtolower((string)$email); $plan = 'anual';
        con_archivo('mp_eventos.json', function ($l) use ($cobro, $email, $plan, $st, $monto) {
            $l[] = ['t' => time(), 'pago' => $cobro, 'email' => $email, 'plan' => $plan, 'estado' => $st, 'monto' => $monto];
            return [array_slice($l, -300), true];
        });
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) salir(['ok' => true, 'nota' => 'sin referencia']);
        salir(['ok' => true, 'estado' => aplicar($email, 'anual', $st, $marca, $vieja)]);
    } else {
        salir(['ok' => true, 'nota' => 'ignorado']);
    }
    [$email, $plan] = ref_leer($refExt); $email = strtolower((string)$email);
    con_archivo('mp_eventos.json', function ($l) use ($cobro, $email, $plan, $st, $monto) {
        $l[] = ['t' => time(), 'pago' => $cobro, 'email' => $email, 'plan' => $plan, 'estado' => $st, 'monto' => $monto];
        return [array_slice($l, -300), true];
    });
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !isset($PLANES[$plan])) salir(['ok' => true, 'nota' => 'sin referencia']);
    $res = aplicar($email, $plan, $st, $marca ?? $refExt);
    salir(['ok' => true, 'estado' => $res]);
}

/* ---------- crear el cobro ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(['ok' => false], 405);
$e = entrada();
if (($e['acao'] ?? '') === 'verificar') {   // respaldo del webhook: la app pregunta al volver del pago
    if (empty($cfg['access_token'])) salir(['ok' => false, 'error' => 'sin_config'], 503);
    $email = cuenta_email($e['token'] ?? ''); if (!$email) salir(['ok' => false, 'error' => 'sesion'], 401);
    $refs = con_archivo('mp_refs.json', function ($m) use ($email) {
        $r = []; foreach ($m as $k => $x) if (($x['e'] ?? '') === $email && ($x['t'] ?? 0) > time() - 3 * 86400) $r[$k] = $x['p'];
        return [$m, array_slice($r, -5, null, true)];
    });
    $out = [];
    foreach ($refs as $ref => $pl) {
        if (strpos((string)$pl, 'anual') === 0 && mp_prueba_dias($cfg)) {   // anual con prueba: es una suscripción
            [$c3, $bs] = mp_api('GET', '/preapproval/search?external_reference=' . rawurlencode($ref), $cfg);
            foreach (($c3 === 200 ? ($bs['results'] ?? []) : []) as $pre) if (strtolower((string)($pre['status'] ?? '')) === 'authorized') { $out[] = mp_suscripcion($pre, $cfg); continue 2; }
        }
        [$code, $b] = mp_api('GET', '/v1/payments/search?sort=date_created&criteria=desc&external_reference=' . rawurlencode($ref), $cfg);
        if ($code !== 200) continue;
        foreach (($b['results'] ?? []) as $pg) {
            $st = (string)($pg['status'] ?? '');
            if (in_array($st, ['approved', 'refunded', 'charged_back'], true)) { $out[] = aplicar($email, $pl, $st, mp_marca($pg, $ref)); break; }
        }
    }
    salir(['ok' => true, 'estados' => $out]);
}
if (($e['acao'] ?? '') !== 'checkout') salir(['ok' => false, 'error' => 'acao'], 400);
if (empty($cfg['access_token'])) salir(['ok' => false, 'error' => 'sin_config'], 503);
$plan = (string)($e['plan'] ?? ''); if (!isset($PLANES[$plan])) salir(['ok' => false, 'error' => 'plan'], 400);
$email = cuenta_email($e['token'] ?? ''); if (!$email) salir(['ok' => false, 'error' => 'sesion'], 401);
// Ya tiene Premium pagado o en prueba: no se abre otro cobro (18/12/2026, un cliente de Posadas terminó con 7 suscripciones anuales y la Temporada).
$ya = (json_decode(@file_get_contents(dir_privado() . '/premium.json') ?: '{}', true) ?: [])[strtolower($email)] ?? null;
if ($ya && ($ya['estado'] ?? '') === 'activa' && (int)($ya['hasta'] ?? 0) > time()) salir(['ok' => false, 'error' => 'ya_premium', 'hasta' => (int)$ya['hasta']]);
nv_marca_pago($e['token'] ?? '');
$monto = (float)precios_para((string)($e['ciudad'] ?? ''), (string)($e['of'] ?? ''))['ar'][$plan]['precio'];   // motor de precios: campaña o relámpago por ciudad, nunca bajo el mínimo
$titulo = 'Alerta Sur Premium — ' . $PLANES[$plan]['nombre'];
$ref = ref_nueva($email, $plan);
$OK = 'https://avisosul.com/app/?pago=ok'; $MAL = 'https://avisosul.com/app/#premium';
$url = null; $det = null;

if ($plan === 'anual' && mp_prueba_dias($cfg) && empty($e['directo'])) {
    $dias = mp_prueba_dias($cfg);
    $sus = [
        'reason' => 'Alerta Sur Premium — Anual (' . $dias . ' días gratis)', 'external_reference' => $ref, 'payer_email' => $email,
        'back_url' => $OK, 'status' => 'pending',
        'auto_recurring' => ['frequency' => 12, 'frequency_type' => 'months', 'transaction_amount' => round($monto, 2), 'currency_id' => 'ARS',
                             'free_trial' => ['frequency' => $dias, 'frequency_type' => 'days']],
        'notification_url' => 'https://avisosul.com/api/mercadopago.php?hook=1',
    ];
    [$code, $r] = mp_api('POST', '/preapproval', $cfg, $sus);
    if ($code < 300 && !empty($r['init_point'])) salir(['ok' => true, 'url' => $r['init_point'], 'prueba' => $dias]);
    $det = $r['message'] ?? ('preapproval ' . $code);   // si Mercado Pago no acepta la suscripción, sigue con el pago único de siempre
    con_archivo('mp_eventos.json', function ($l) use ($email, $det) { $l[] = ['t' => time(), 'pago' => 'sus:error', 'email' => $email, 'plan' => 'anual', 'estado' => 'suscripcion/error ' . mb_substr((string)$det, 0, 120), 'monto' => 0]; return [array_slice($l, -300), true]; });
}

if (($cfg['api'] ?? 'orders') !== 'preferences') {
    $m = number_format($monto, 2, '.', '');
    $orden = [
        'type' => 'online', 'processing_mode' => 'manual', 'total_amount' => $m, 'external_reference' => $ref,
        'description' => $titulo, 'expiration_time' => 'P1D',
        'payer' => ['email' => $email],
        'items' => [['external_code' => 'premium-' . $plan, 'title' => $titulo, 'quantity' => 1, 'unit_price' => $m]],
        'config' => ['statement_descriptor' => 'ALERTA SUR',
                     'online' => ['success_url' => $OK, 'pending_url' => $OK, 'failure_url' => $MAL, 'auto_return' => 'approved']],
    ];
    [$code, $r] = mp_api('POST', '/v1/orders', $cfg, $orden);
    if ($code < 300 && !empty($r['checkout_url'])) $url = $r['checkout_url'];
    else $det = $r['message'] ?? ($r['errors'][0]['message'] ?? ('orders ' . $code));
}
if (!$url) {   // respaldo: API de Preferences
    $pref = [
        'items' => [['id' => 'premium-' . $plan, 'title' => $titulo, 'quantity' => 1, 'unit_price' => $monto, 'currency_id' => 'ARS']],
        'payer' => ['email' => $email], 'external_reference' => $ref,
        'back_urls' => ['success' => $OK, 'pending' => $OK, 'failure' => $MAL], 'auto_return' => 'approved',
        'notification_url' => 'https://avisosul.com/api/mercadopago.php?hook=1', 'statement_descriptor' => 'ALERTA SUR',
    ];
    [$code, $r] = mp_api('POST', '/checkout/preferences', $cfg, $pref);
    if ($code < 300 && !empty($r['init_point'])) $url = $r['init_point'];
    else $det = $r['message'] ?? $det;
}
if (!$url) salir(['ok' => false, 'error' => 'mp', 'detalle' => $det], 502);
salir(['ok' => true, 'url' => $url]);
