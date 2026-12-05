<?php
/* Aviso Sul / Alerta Sur — cobro de Premium con Paddle (revendedor oficial: cobra, factura y paga los impuestos de cada país).
   Se usa para Brasil (en reales, con Pix, Pix Automático o tarjeta) y para el resto del mundo (en dólares).
   Argentina sigue con Mercado Pago. Mientras no exista datos_privados/paddle.json, Brasil sigue con Hotmart.

   POST {"acao":"checkout","token":<sesión>,"plan":"mensal|temporada|anual","pais":"br|us","ciudad":<slug>}
        -> crea una transacción en Paddle con el precio que calcula este servidor (_precios.php) y devuelve
           {"ok":true,"url":<checkout de Paddle>}. Mensual y anual quedan como suscripción; temporada es un pago único.
   POST ?hook=1 -> webhook de Paddle. Verifica la firma (Paddle-Signature) y activa o quita Premium en premium.json
        por el email de la cuenta, que viaja en custom_data.

   datos_privados/paddle.json (lo completa Deik, nunca va al repositorio):
   { "entorno": "sandbox|live", "api_key": "pdl_...", "webhook_secret": "pdl_ntfset_...", "cliente": "test_… o live_… (token público de Paddle.js)",
     "producto": "pro_...", "paises": ["br","us"] }
   En Paddle hace falta además: un "Default payment link" (Checkout > Checkout settings) apuntando a https://avisosul.com/app/,
   Pix activado para Brasil y el webhook https://avisosul.com/api/paddle.php?hook=1 con los eventos
   transaction.completed, subscription.canceled, subscription.past_due, subscription.updated y adjustment.updated. */
require __DIR__ . '/_comun.php';
require __DIR__ . '/_precios.php';

$PLANES = ['mensal' => ['dias' => 31, 'ciclo' => ['interval' => 'month', 'frequency' => 1], 'pt' => 'Premium mensal', 'es' => 'Premium mensual', 'en' => 'Premium monthly'],
           'anual' => ['dias' => 366, 'ciclo' => ['interval' => 'year', 'frequency' => 1], 'pt' => 'Premium anual', 'es' => 'Premium anual', 'en' => 'Premium yearly'],
           'temporada' => ['hasta' => '03-31', 'ciclo' => null, 'pt' => 'Passe da temporada', 'es' => 'Pase de temporada', 'en' => 'Storm season pass']];
$MONEDA = ['br' => 'BRL', 'us' => 'USD'];

function pd_api($metodo, $ruta, $cfg, $cuerpo = null) {
    $base = $cfg['api_base'] ?? (($cfg['entorno'] ?? 'live') === 'sandbox' ? 'https://sandbox-api.paddle.com' : 'https://api.paddle.com');
    $ch = curl_init($base . $ruta);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cfg['api_key'], 'Content-Type: application/json', 'Paddle-Version: 1']]);
    if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
    $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$code, json_decode($r ?: '', true)];
}
function cuenta_email_pd($tok) {
    $h = hash('sha256', (string)$tok);
    $em = con_archivo('cuentas.json', function ($d) use ($h) { foreach ($d as $em => $c) if (isset($c['ses'][$h])) return [$d, $em]; return [$d, null]; });
    return $em ?: con_archivo('cuentas_nv.json', function ($d) use ($h) { return [$d, $d[$h]['email'] ?? null]; });
}
function fin_temporada($ahora) {
    $y = (int)date('Y', $ahora); $lim = mktime(23, 59, 59, 3, 31, $y);
    return $lim < $ahora ? mktime(23, 59, 59, 3, 31, $y + 1) : $lim;
}

$cfg = cfg_paddle();

/* ---------- webhook ---------- */
if (isset($_GET['hook'])) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(['ok' => false], 405);
    $raw = file_get_contents('php://input');
    $sig = $_SERVER['HTTP_PADDLE_SIGNATURE'] ?? '';
    $ts = ''; $h1 = [];
    foreach (explode(';', $sig) as $p) { [$k, $v] = array_pad(explode('=', $p, 2), 2, ''); if ($k === 'ts') $ts = $v; if ($k === 'h1') $h1[] = $v; }
    $ok = false;
    if (!empty($cfg['webhook_secret']) && $ts && abs(time() - (int)$ts) < 600) {
        $esp = hash_hmac('sha256', $ts . ':' . $raw, $cfg['webhook_secret']);
        foreach ($h1 as $x) if (hash_equals($esp, $x)) $ok = true;
    }
    if (!$ok) salir(['ok' => false, 'error' => 'firma'], 401);
    $j = json_decode($raw, true) ?: []; $ev = (string)($j['event_type'] ?? ''); $d = $j['data'] ?? [];
    $cd = $d['custom_data'] ?? []; $email = strtolower(trim((string)($cd['email'] ?? ''))); $plan = (string)($cd['plan'] ?? '');
    $sub = (string)($d['subscription_id'] ?? (str_starts_with((string)($d['id'] ?? ''), 'sub_') ? $d['id'] : ''));
    $tx = (string)($ev === 'adjustment.updated' || $ev === 'adjustment.created' ? ($d['transaction_id'] ?? '') : (str_starts_with((string)($d['id'] ?? ''), 'txn_') ? $d['id'] : ''));
    // de qué cuenta es: custom_data, o lo que guardamos de la suscripción o del cobro
    $mapa = con_archivo('paddle_mapa.json', function ($m) use ($email, $plan, $sub, $tx) {
        if ($email) { if ($sub) $m['sub'][$sub] = [$email, $plan]; if ($tx) $m['tx'][$tx] = [$email, $plan]; }
        return [$m, $m];
    });
    if (!$email) { $x = ($sub ? ($mapa['sub'][$sub] ?? null) : null) ?: ($tx ? ($mapa['tx'][$tx] ?? null) : null); if ($x) [$email, $plan] = $x; }
    con_archivo('paddle_eventos.json', function ($l) use ($ev, $email, $plan, $sub, $tx) {
        $l[] = ['t' => time(), 'ev' => $ev, 'email' => $email, 'plan' => $plan, 'sub' => $sub, 'tx' => $tx]; return [array_slice($l, -300), true];
    });
    if (!$email || !isset($PLANES[$plan])) salir(['ok' => true, 'nota' => 'sin cuenta o plan']);
    $res = con_archivo('premium.json', function ($p) use ($ev, $d, $email, $plan, $sub, $tx, $PLANES) {
        $x = $p[$email] ?? ['hasta' => 0, 'tx' => []]; $ahora = time(); $marca = 'pd' . substr(hash('sha256', $tx ?: $sub), 0, 20);
        if ($ev === 'transaction.completed') {
            if (in_array($marca, $x['tx'] ?? [], true)) return [$p, 'ya contado'];
            $fin = strtotime((string)($d['billing_period']['ends_at'] ?? '')) ?: 0;
            if ($plan === 'temporada') $x['hasta'] = max($x['hasta'] ?? 0, fin_temporada($ahora));
            else $x['hasta'] = max($x['hasta'] ?? 0, $fin ? $fin + 2 * 86400 : $ahora + ($PLANES[$plan]['dias'] + 2) * 86400);   // 2 días de margen para la renovación
            $x['plan'] = $plan; $x['estado'] = 'activa'; $x['fuente'] = 'paddle'; if ($sub) $x['sub'] = $sub;
            $x['tx'] = array_slice(array_merge($x['tx'] ?? [], [$marca]), -40);
        } elseif ($ev === 'subscription.past_due') {
            $x['estado'] = 'atrasada';
        } elseif ($ev === 'subscription.canceled') {
            $x['estado'] = 'cancelada';   // Paddle lo manda al terminar el período pagado: Premium vence solo
        } elseif ($ev === 'subscription.updated' && ($d['scheduled_change']['action'] ?? '') === 'cancel') {
            $x['estado'] = 'cancela_al_vencer';
        } elseif (str_starts_with($ev, 'adjustment.') && in_array($d['action'] ?? '', ['refund', 'chargeback'], true) && ($d['status'] ?? '') === 'approved') {
            $x['hasta'] = min($x['hasta'] ?? 0, $ahora); $x['estado'] = $d['action'] === 'refund' ? 'reembolsada' : 'contracargo';
        } else return [$p, 'ignorado'];
        $x['act'] = $ahora; $p[$email] = $x;
        return [$p, $x['estado']];
    });
    salir(['ok' => true, 'estado' => $res]);
}

/* ---------- token público para Paddle.js (abre la ventana de pago en la app) ---------- */
if (isset($_GET['cliente'])) salir(['ok' => true, 'token' => $cfg['cliente'] ?? null, 'entorno' => $cfg['entorno'] ?? 'live']);

/* ---------- checkout ---------- */
$e = entrada();
if (($e['acao'] ?? '') !== 'checkout') salir(['ok' => false, 'error' => 'acao'], 400);
$pais = (string)($e['pais'] ?? ''); $plan = (string)($e['plan'] ?? '');
if (!paddle_activo($pais)) salir(['ok' => false, 'error' => 'no_disponible'], 503);
if (!isset($PLANES[$plan])) salir(['ok' => false, 'error' => 'plan'], 400);
$email = cuenta_email_pd($e['token'] ?? '');
if (!$email) salir(['ok' => false, 'error' => 'sesion'], 401);
$pr = precios_para((string)($e['ciudad'] ?? ''));
$px = $pr[$pais][$plan] ?? null; if (!$px) salir(['ok' => false, 'error' => 'precio'], 500);
$idioma = $pais === 'br' ? 'pt' : 'en';
$precio = ['description' => $PLANES[$plan][$idioma], 'name' => $PLANES[$plan][$idioma], 'product_id' => $cfg['producto'],
           'unit_price' => ['amount' => (string)(int)round($px['precio'] * 100), 'currency_code' => $MONEDA[$pais]], 'tax_mode' => 'account_setting'];
if ($PLANES[$plan]['ciclo']) $precio['billing_cycle'] = $PLANES[$plan]['ciclo'];
// prueba gratis en Brasil (mismo número que /admin/ → Hotmart → "Días gratis de prueba"): solo mensual y anual; Paddle pide la tarjeta o Pix Automático y cobra al terminar
$hmc = (function () { $f = dir_privado() . '/hotmart.json'; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; })();
$prDias = max(0, min(14, (int)($hmc['prueba_dias'] ?? 0)));
if ($pais === 'br' && $prDias && $PLANES[$plan]['ciclo']) $precio['trial_period'] = ['interval' => 'day', 'frequency' => $prDias];
$cuerpo = ['items' => [['quantity' => 1, 'price' => $precio]], 'collection_mode' => 'automatic',
           'custom_data' => ['email' => $email, 'plan' => $plan, 'pais' => $pais, 'ciudad' => preg_replace('/[^a-z0-9_-]/', '', (string)($e['ciudad'] ?? ''))]];
[$code, $r] = pd_api('POST', '/transactions', $cfg, $cuerpo);
$url = $r['data']['checkout']['url'] ?? null;
if ($code >= 300 || !$url) {
    con_archivo('paddle_errores.json', function ($l) use ($code, $r) { $l[] = ['t' => time(), 'code' => $code, 'r' => $r['error'] ?? $r]; return [array_slice($l, -100), true]; });
    salir(['ok' => false, 'error' => 'paddle'], 502);
}
con_archivo('paddle_mapa.json', function ($m) use ($r, $email, $plan) { $m['tx'][$r['data']['id']] = [$email, $plan]; if (count($m['tx']) > 5000) $m['tx'] = array_slice($m['tx'], -4000, null, true); return [$m, true]; });
salir(['ok' => true, 'url' => $url]);
