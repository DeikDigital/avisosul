<?php
/* Aviso Sul / Alerta Sur — configuración de cobros (solo administradores).
   Entra solo una sesión de cuenta (api/cuenta.php) cuyo email esté en ADMINS.
   POST {"acao":"estado","token"}                       -> qué está configurado (sin mostrar secretos) y últimos avisos de pago
   POST {"acao":"hotmart","token","hottok","checkout":{mensal,temporada,anual},"extra":{codigo:plan}}  -> guarda hotmart.json
   POST {"acao":"precios","token","precios":{…}}  -> guarda precios.json (máximos, piso, campañas, relámpago, ofertas de Hotmart)
   POST {"acao":"google","token","client_id"}  -> guarda el Client ID de Google (ingreso con Google en la app)
   POST {"acao":"mp","token","access_token","webhook_secret"}                                          -> verifica y guarda mercadopago.json
   POST {"acao":"paddle","token","entorno","api_key","webhook_secret","producto","paises"}              -> verifica y guarda paddle.json
   Un campo secreto vacío conserva el valor guardado. */
require __DIR__ . '/_comun.php';
require __DIR__ . '/_precios.php';
require_once __DIR__ . '/_admins.php';

function sesion_admin($tok) {
    $h = hash('sha256', (string)$tok);
    $em = con_archivo('cuentas.json', function ($d) use ($h) { foreach ($d as $em => $c) if (isset($c['ses'][$h])) return [$d, $em]; return [$d, null]; });
    return $em && in_array($em, ADMINS, true) ? $em : null;
}
function leer($n) { $f = dir_privado() . '/' . $n; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function escribir($n, $d) { $f = dir_privado() . '/' . $n; $j = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); if ($j === false) return; file_put_contents($f, $j, LOCK_EX); @chmod($f, 0600); }
function cola($s) { $s = (string)$s; return $s === '' ? null : '…' . substr($s, -4); }
/* Windy Webcams (API v3): webcams públicas cerca de un punto, ordenadas por distancia. null si Windy rechaza el pedido.
   En el plan gratis las imágenes vencen a los 10 minutos: por eso la sala las pide de nuevo cada 8. */
function windy_cams($clave, $lat, $lon, $km, $n) {
    $u = 'https://api.windy.com/webcams/api/v3/webcams?nearby=' . round($lat, 4) . ',' . round($lon, 4) . ',' . (int)$km . '&limit=' . (int)$n . '&include=images,player,location,urls&lang=es';
    $ch = curl_init($u); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_HTTPHEADER => ['X-WINDY-API-KEY: ' . $clave]]);
    $r = curl_exec($ch); $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200; curl_close($ch);
    $j = $ok ? json_decode((string)$r, true) : null; if (!is_array($j) || !isset($j['webcams'])) return null;
    $o = [];
    foreach ($j['webcams'] as $w) {
        if (($w['status'] ?? 'active') !== 'active') continue;
        $p = $w['player'] ?? []; $ver = (string)($p['live'] ?? '') ?: (string)($p['day'] ?? ''); if ($ver === '') continue;
        $im = $w['images']['current'] ?? []; $lo = $w['location'] ?? [];
        $la = (float)($lo['latitude'] ?? $lat); $ln = (float)($lo['longitude'] ?? $lon);
        $d = 6371 * 2 * asin(sqrt(sin(deg2rad($la - $lat) / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($la)) * sin(deg2rad($ln - $lon) / 2) ** 2));
        $o[] = ['id' => (string)($w['webcamId'] ?? ''), 't' => (string)($w['title'] ?? 'Webcam'), 'img' => (string)($im['preview'] ?? ($im['thumbnail'] ?? ($im['icon'] ?? ''))),
                'ver' => $ver, 'vivo' => !empty($p['live']), 'url' => (string)($w['urls']['detail'] ?? ''), 'ciu' => (string)($lo['city'] ?? ''), 'km' => (int)round($d)];
    }
    usort($o, function ($a, $b) { return $a['km'] <=> $b['km']; });
    return $o;
}
function oferta($url) { $q = []; parse_str((string)parse_url($url, PHP_URL_QUERY), $q); return preg_replace('/[^A-Za-z0-9]/', '', (string)($q['off'] ?? '')); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(['ok' => false], 405);
$e = entrada();
$admin = sesion_admin($e['token'] ?? '');
if (!$admin) salir(['ok' => false, 'error' => 'no_admin'], 403);
$acao = $e['acao'] ?? '';

if ($acao === 'windy') {   // clave de Windy Webcams (cámaras públicas cerca de cada ciudad en la sala). Nunca se devuelve la clave, solo si está cargada.
    $w = leer('windy.json'); $nueva = trim((string)($e['clave'] ?? ''));
    if (!empty($e['borrar'])) { escribir('windy.json', []); salir(['ok' => true, 'cargada' => false, 'msg' => 'Clave borrada del servidor.']); }
    if ($nueva !== '') {
        $r = windy_cams($nueva, -31.42, -64.5, 60, 10);   // prueba con Villa Carlos Paz
        if ($r === null) salir(['ok' => false, 'error' => 'Windy no aceptó la clave. Revisá que esté bien copiada.', 'cargada' => !empty($w['clave'])]);
        $w = ['clave' => $nueva, 'desde' => time()]; escribir('windy.json', $w);
        salir(['ok' => true, 'cargada' => true, 'desde' => $w['desde'], 'msg' => 'Clave guardada. Prueba: ' . count($r) . ' cámaras a menos de 60 km de Villa Carlos Paz.']);
    }
    salir(['ok' => true, 'cargada' => !empty($w['clave']), 'desde' => $w['desde'] ?? null]);
}

if ($acao === 'camaras_mano') {   // cámaras cargadas a mano por ciudad (cualquier servicio). Listar, agregar {slug,nombre,url} o borrar {borrar:id}.
    $l = leer('camaras.json'); if (!isset($l['lista'])) $l = ['lista' => []];
    if (!empty($e['borrar'])) { $l['lista'] = array_values(array_filter($l['lista'], function ($x) use ($e) { return $x['id'] !== (string)$e['borrar']; })); escribir('camaras.json', $l); }
    $u = trim((string)($e['url'] ?? ''));
    if ($u !== '') {
        if (preg_match('/<iframe[^>]+src=["\']([^"\']+)["\']/i', $u, $m)) { $u = html_entity_decode($m[1]); $tipo = 'embed'; } else $tipo = null;
        if (strpos($u, '//') === 0) $u = 'https:' . $u;
        if (!preg_match('#^https?://#i', $u) || strlen($u) > 600) salir(['ok' => false, 'error' => 'El link tiene que empezar con https://']);
        $s = preg_replace('/[^a-z0-9_-]/', '', (string)($e['slug'] ?? '')); $ok = false;
        foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $x) if ($x['slug'] === $s) $ok = true;
        if (!$ok) salir(['ok' => false, 'error' => 'Elegí la ciudad.']);
        $yt = preg_match('#(?:youtube\.com/(?:watch\?v=|live/|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $u, $m) ? $m[1] : null;
        if (!$tipo) $tipo = $yt ? 'yt' : (preg_match('#/embed|player|iframe|webcams\.windy\.com#i', $u) ? 'embed' : 'link');
        $l['lista'][] = ['id' => bin2hex(random_bytes(4)), 's' => $s, 'n' => mb_substr(trim((string)($e['nombre'] ?? '')) ?: 'Cámara', 0, 80), 'url' => $u, 'yt' => $yt, 'tipo' => $tipo, 'desde' => time()];
        escribir('camaras.json', $l);
    }
    salir(['ok' => true, 'lista' => $l['lista']]);
}

if ($acao === 'sala_webcams') {   // webcams de Windy cerca de una ciudad (ventana Cámaras de la sala). Sin clave cargada devuelve lista vacía.
    $s = preg_replace('/[^a-z0-9_-]/', '', (string)($e['slug'] ?? ''));
    $mano = array_values(array_filter(leer('camaras.json')['lista'] ?? [], function ($x) use ($s) { return $x['s'] === $s; }));
    $w = leer('windy.json'); if (empty($w['clave'])) salir(['ok' => true, 'sin_clave' => true, 'cams' => [], 'mano' => $mano]);
    $c = null;
    foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $x) if ($x['slug'] === $s) $c = $x;
    if (!$c) salir(['ok' => false], 404);
    $dc = dir_privado() . '/sala_cache'; if (!is_dir($dc)) @mkdir($dc, 0750, true); $f = "$dc/windy_$s.json";
    if (file_exists($f) && filemtime($f) > time() - 480) salir(['ok' => true, 'cams' => json_decode(file_get_contents($f), true) ?: [], 'mano' => $mano]);
    $l = windy_cams($w['clave'], $c['lat'], $c['lon'], 80, 12);
    if ($l === null) salir(['ok' => true, 'error' => 'windy', 'cams' => [], 'mano' => $mano]);
    file_put_contents($f, json_encode($l, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    salir(['ok' => true, 'cams' => $l, 'mano' => $mano]);
}

if ($acao === 'rayos_gh') {   // permiso de GitHub para lanzar la tarea de rayos del satélite. Nunca se devuelve el permiso, solo si está cargado.
    require_once __DIR__ . '/rayos_disparo.php';
    $g = leer('github.json'); $msg = '';
    $nuevo = trim((string)($e['permiso'] ?? ''));
    if ($nuevo !== '') {
        [$ok, $msg] = rd_probar($nuevo);
        if (!$ok) salir(['ok' => false, 'error' => $msg, 'cargado' => !empty($g['token'])]);
        $g = ['token' => $nuevo, 'desde' => time()]; escribir('github.json', $g);
    }
    if (!empty($e['borrar'])) { $g = []; escribir('github.json', $g); $msg = 'Permiso borrado del servidor.'; }
    if (!empty($e['lanzar']) && !empty($g['token'])) { [$ok, $c] = rd_disparar($g['token']); $msg = $ok ? 'Tarea lanzada: en un minuto hay rayos nuevos.' : "GitHub no la lanzó (respuesta $c)."; }
    $ry = leer('rayos.json');
    salir(['ok' => true, 'cargado' => !empty($g['token']), 'desde' => $g['desde'] ?? null, 'msg' => $msg, 'ultimo_disparo' => leer('rayos_disparo.json') ?: null,
        'dato' => $ry ? ['ultimo' => $ry['ultimo'] ?? null, 'total' => $ry['total'] ?? null] : null]);
}
if ($acao === 'origenes') {   // de dónde vienen las cuentas (anuncio, buscador, link) y cuántas abrieron el pago o pagaron. {dias:N}
    $dias = max(1, min(180, (int)($e['dias'] ?? 30))); $desde = time() - $dias * 86400;
    $prem = leer('premium.json'); $ini = [];
    foreach (leer('pagos_inicio.json') as $x) if (($x['t'] ?? 0) >= $desde) $ini[$x['e'] ?? ''] = true;
    $clave = function ($o) {
        $x = $o['ult'] ?? ($o['pri'] ?? null); if (!$x) return 'sin dato (cuentas viejas)';
        $s = $x['src'] ?? 'directo'; $c = $x['camp'] ?? ''; $p = trim((string)($x['pag'] ?? ''), '/');
        // la página de entrada (/rosario, /londrina…) separa las ciudades aunque los anuncios compartan el mismo utm_campaign
        // utm_content = nombre del anuncio (url_tags de Meta: utm_content={{ad.name}})
        $a = trim((string)($x['ad'] ?? ''));
        return $s . ($c ? ' · ' . $c : '') . ($a ? ' · ' . $a : '') . ($p && $p !== 'app' && $p !== 'app.html' ? ' · /' . $p : '');
    };
    $g = []; $vistos = [];
    $sumar = function ($em, $t, $o) use (&$g, &$vistos, $clave, $prem, $ini, $desde) {
        if ($t < $desde || isset($vistos[$em])) return; $vistos[$em] = 1; $k = $clave($o);
        $q = $g[$k] ?? ['origen' => $k, 'cuentas' => 0, 'pago_abierto' => 0, 'pagaron' => 0];
        $q['cuentas']++; if (!empty($ini[$em])) $q['pago_abierto']++;
        $p = $prem[$em] ?? null; if ($p && ($p['estado'] ?? '') === 'activa' && empty($p['regalo'])) $q['pagaron']++;
        $g[$k] = $q;
    };
    foreach (leer('cuentas.json') as $em => $c) $sumar($em, (int)($c['creado'] ?? 0), $c['origen'] ?? null);
    foreach (leer('cuentas_nv.json') as $c) $sumar(strtolower((string)($c['email'] ?? '')), (int)($c['t'] ?? 0), $c['origen'] ?? null);
    usort($g, function ($a, $b) { return $b['cuentas'] <=> $a['cuentas']; });
    salir(['ok' => true, 'dias' => $dias, 'lista' => array_values($g)]);
}
if ($acao === 'uso') {   // uso de la app: activos, quién vuelve, por dónde entra, funciones y embudo, por país, ciudad y origen (api/_uso.php)
    require_once __DIR__ . '/_uso.php'; salir(uso_reporte($e));
}
if ($acao === 'servidor') {   // estado de la tarea del servidor (cada 10 min) y copias de seguridad. {hacer:1} fuerza una copia ahora.
    require_once __DIR__ . '/agentes_control.php'; require_once __DIR__ . '/respaldo.php';
    $msg = ''; if (!empty($e['hacer'])) { [$ok, $m] = rs_hacer(); $msg = ($ok ? 'Copia hecha: ' : 'No se pudo: ') . $m; }
    salir(['ok' => true, 'tareas' => ag_resumen(), 'respaldos' => rs_lista(), 'msg' => $msg, 'aviso' => leer('agentes_estado.json')['aviso'] ?? null, 'correo' => mail_cupo()]);
}
if ($acao === 'respaldo_bajar') {   // baja una copia (la última si no se pide otra) como .zip
    require_once __DIR__ . '/respaldo.php';
    $l = rs_lista(); $a = basename((string)($e['archivo'] ?? ($l[0]['archivo'] ?? '')));
    $f = rs_dir() . '/' . $a;
    if (!preg_match('/^respaldo-[0-9-]+\.zip$/', $a) || !is_file($f)) salir(['ok' => false, 'error' => 'no hay copia'], 404);
    header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="avisosul-' . $a . '"'); header('Content-Length: ' . filesize($f));
    readfile($f); exit;
}
if ($acao === 'pagos_pendientes') {   // quién abrió el pago y no lo terminó (últimos 30 días), para recuperarlo a mano. Solo administrador.
    $desde = time() - 30 * 86400; $prem = leer('premium.json'); $l = [];
    $pago = function ($em, $t) use ($prem) { $x = $prem[$em] ?? null; return $x && ($x['act'] ?? 0) >= $t && ($x['estado'] ?? '') === 'activa'; };
    foreach (leer('pagos_inicio.json') as $x) if (($x['t'] ?? 0) >= $desde) $l[] = ['t' => $x['t'], 'email' => $x['e'], 'via' => $x['via'] ?: 'hotmart', 'plan' => $x['plan'], 'paso' => 'abrió el pago', 'pago' => $pago($x['e'], $x['t'])] + (isset($x['o']) ? ['origen' => trim(($x['o']['ult']['src'] ?? '') . ' ' . ($x['o']['ult']['camp'] ?? ($x['o']['ult']['pag'] ?? '')))] : []);
    foreach (leer('mp_refs.json') as $x) if (($x['t'] ?? 0) >= $desde) $l[] = ['t' => $x['t'], 'email' => $x['e'], 'via' => 'mercadopago', 'plan' => $x['p'], 'paso' => 'abrió el pago', 'pago' => $pago($x['e'], $x['t'])];
    $PASO = ['PURCHASE_OUT_OF_SHOPPING_CART' => 'dejó sus datos y no pagó', 'PURCHASE_BILLET_PRINTED' => 'generó Pix o boleto', 'PURCHASE_WAITING_PAYMENT' => 'generó Pix o boleto', 'PURCHASE_EXPIRED' => 'se le venció el Pix o boleto', 'PURCHASE_CANCELED' => 'pago rechazado o cancelado'];
    foreach (leer('hotmart_eventos.json') as $x) if (($x['t'] ?? 0) >= $desde && isset($PASO[$x['ev'] ?? ''])) {
        $r = $x['raw']['data'] ?? []; $em = $x['email'] ?: strtolower((string)($r['buyer']['email'] ?? ''));
        $l[] = ['t' => $x['t'], 'email' => $em, 'via' => 'hotmart', 'plan' => $x['off'] ?: '', 'paso' => $PASO[$x['ev']], 'nombre' => (string)($r['buyer']['name'] ?? ''), 'tel' => (string)($r['buyer']['phone'] ?? ($r['buyer']['checkout_phone'] ?? '')), 'pago' => $em ? $pago($em, $x['t']) : false];
    }
    usort($l, fn($a, $b) => $b['t'] <=> $a['t']);
    salir(['ok' => true, 'lista' => array_slice($l, 0, 200)]);
}

if ($acao === 'estado') {
    $hm = leer('hotmart.json'); $mp = leer('mercadopago.json');
    $ev = array_slice(leer('hotmart_eventos.json'), -8); $evm = array_slice(leer('mp_eventos.json'), -8);
    $sin = [];   // ofertas que llegaron en avisos y no tienen plan asignado
    foreach (leer('premium.json') as $em => $x) if (!empty($x['pendiente'])) $sin[] = substr($x['pendiente'], strrpos($x['pendiente'], ':') + 1);
    salir(['ok' => true, 'admin' => $admin,
        'hotmart' => ['hottok' => cola($hm['hottok'] ?? ''), 'checkout' => $hm['checkout'] ?? (object)[], 'planes' => $hm['planes'] ?? (object)[], 'prueba_dias' => (int)($hm['prueba_dias'] ?? 0)],
        'mp' => ['access_token' => cola($mp['access_token'] ?? ''), 'webhook_secret' => cola($mp['webhook_secret'] ?? ''), 'cuenta' => $mp['cuenta'] ?? null],
        'paddle' => (function () { $p = leer('paddle.json'); return ['entorno' => $p['entorno'] ?? 'sandbox', 'api_key' => cola($p['api_key'] ?? ''), 'webhook_secret' => cola($p['webhook_secret'] ?? ''),
            'producto' => $p['producto'] ?? '', 'producto_nombre' => $p['producto_nombre'] ?? '', 'paises' => $p['paises'] ?? [], 'cliente' => $p['cliente'] ?? '',
            'eventos' => array_map(fn($x) => ['t' => $x['t'], 'ev' => $x['ev'], 'plan' => $x['plan'] ?? ''], array_slice(leer('paddle_eventos.json'), -8))]; })(),
        'google' => (leer('google.json')['client_id'] ?? GOOGLE_CLIENT_ID),
        'precios' => precios_cfg(), 'precios_hoy' => precios_para(''),
        'smtp' => !empty(leer('smtp.json')['pass']),
        'whatsapp' => (function () { $w = leer('whatsapp.json'); if (empty($w['verify_token'])) { $w['verify_token'] = bin2hex(random_bytes(12)); escribir('whatsapp.json', $w); }
            return ['activo' => !empty($w['activo']), 'phone_number_id' => $w['phone_number_id'] ?? '', 'numero_publico' => $w['numero_publico'] ?? '', 'plantilla' => $w['plantilla'] ?? 'aviso_clima',
                    'token' => cola($w['token'] ?? ''), 'app_secret' => cola($w['app_secret'] ?? ''), 'verify_token' => $w['verify_token'],
                    'plantilla_botones' => $w['plantilla_botones'] ?? 'aviso_clima_botones', 'botones_para' => implode(', ', (array)($w['botones_para'] ?? [])), 'botones_todos' => !empty($w['botones_todos'])]; })(),
        'pixel' => (leer('meta.json')['pixel'] ?? ''), 'capi' => ['token' => cola(leer('meta.json')['capi_token'] ?? '') ?: (!empty(leer('meta_ads.json')['token']) ? 'el de anuncios' : ''), 'log' => array_slice(leer('capi_log.json'), -6)], 'embudo' => array_slice(leer('embudo.json'), -14, null, true),
        'ofertas_sin_plan' => array_values(array_unique(array_map('trim', $sin))),
        'eventos_hotmart' => array_map(fn($x) => ['t' => $x['t'], 'ev' => $x['ev'], 'off' => $x['off'], 'prod' => $x['prod'], 'email' => $x['email'] ? substr($x['email'], 0, 3) . '…' : ''], $ev),
        'eventos_mp' => array_map(fn($x) => ['t' => $x['t'], 'estado' => $x['estado'], 'plan' => $x['plan'], 'monto' => $x['monto']], $evm)]);
}

if ($acao === 'hotmart') {
    $hm = leer('hotmart.json');
    $hot = trim((string)($e['hottok'] ?? '')); if ($hot !== '') $hm['hottok'] = $hot;
    $DIAS = ['mensal' => ['plan' => 'mensal', 'dias' => 31], 'anual' => ['plan' => 'anual', 'dias' => 366], 'temporada' => ['plan' => 'temporada', 'hasta' => '03-31']];
    $planes = [];
    foreach (['mensal', 'temporada', 'anual'] as $p) {
        $u = trim((string)($e['checkout'][$p] ?? ''));
        if ($u === '') { unset($hm['checkout'][$p]); continue; }
        if (!preg_match('#^https://(pay|go)\.hotmart\.com/[A-Za-z0-9]+#', $u)) salir(['ok' => false, 'error' => 'url_' . $p], 400);
        $hm['checkout'][$p] = $u;
        $off = oferta($u); if ($off) $planes[$off] = $DIAS[$p];
        if (preg_match('#hotmart\.com/([A-Za-z0-9]+)#', $u, $m)) $planes[$m[1]] = $planes[$m[1]] ?? $DIAS[$p];   // código del producto
    }
    foreach ((array)($e['extra'] ?? []) as $cod => $p) { $cod = preg_replace('/[^A-Za-z0-9]/', '', (string)$cod); if ($cod && isset($DIAS[$p])) $planes[$cod] = $DIAS[$p]; }
    // conserva asignaciones manuales previas que no choquen
    foreach (($hm['planes'] ?? []) as $k => $v) if (!isset($planes[$k])) $planes[$k] = $v;
    $hm['planes'] = $planes;
    if (isset($e['prueba_dias'])) $hm['prueba_dias'] = max(0, min(14, (int)$e['prueba_dias']));   // días gratis de los planes de Hotmart (0 = sin prueba). La prueba se configura en cada plan de Hotmart.
    if (empty($hm['hottok'])) salir(['ok' => false, 'error' => 'falta_hottok'], 400);
    escribir('hotmart.json', $hm);
    salir(['ok' => true, 'planes' => $planes]);
}

if ($acao === 'mp') {
    $mp = leer('mercadopago.json');
    $at = trim((string)($e['access_token'] ?? '')); $ws = trim((string)($e['webhook_secret'] ?? ''));
    if ($at !== '') {
        if (!preg_match('/^APP_USR-[A-Za-z0-9-]+$/', $at)) salir(['ok' => false, 'error' => 'formato_token'], 400);
        $ch = curl_init('https://api.mercadopago.com/users/me');
        curl_setopt_array($ch, [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $at], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
        $r = json_decode(curl_exec($ch) ?: '', true); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200 || empty($r['id'])) salir(['ok' => false, 'error' => 'token_invalido'], 400);
        $mp['access_token'] = $at; $mp['cuenta'] = trim(($r['nickname'] ?? '') . ' · ' . ($r['site_id'] ?? ''));
    }
    if ($ws !== '') $mp['webhook_secret'] = $ws;
    if (empty($mp['access_token'])) salir(['ok' => false, 'error' => 'falta_token'], 400);
    $mp['precios'] = $mp['precios'] ?? ['mensal' => 4990, 'temporada' => 14990, 'anual' => 29990];
    $mp['promo_hasta'] = $mp['promo_hasta'] ?? '2026-12-25';
    escribir('mercadopago.json', $mp);
    salir(['ok' => true, 'cuenta' => $mp['cuenta'] ?? null]);
}
if ($acao === 'paddle') {
    $pd = leer('paddle.json');
    $ent = ($e['entorno'] ?? '') === 'live' ? 'live' : 'sandbox';
    $key = trim((string)($e['api_key'] ?? '')); $ws = trim((string)($e['webhook_secret'] ?? '')); $pro = trim((string)($e['producto'] ?? ''));
    if ($key !== '' && !preg_match('/^pdl_(sdbx|live)_apikey_[A-Za-z0-9_]+$/', $key)) salir(['ok' => false, 'error' => 'pd_formato_key'], 400);
    if ($key !== '' && strpos($key, $ent === 'live' ? 'pdl_live_' : 'pdl_sdbx_') !== 0) salir(['ok' => false, 'error' => 'pd_entorno'], 400);
    if ($pro !== '' && !preg_match('/^pro_[a-z0-9]+$/', $pro)) salir(['ok' => false, 'error' => 'pd_producto'], 400);
    $cli = trim((string)($e['cliente'] ?? ''));
    if ($cli !== '' && !preg_match('/^(test|live)_[A-Za-z0-9]+$/', $cli)) salir(['ok' => false, 'error' => 'pd_cliente'], 400);
    if ($cli !== '' && strpos($cli, $ent === 'live' ? 'live_' : 'test_') !== 0) salir(['ok' => false, 'error' => 'pd_entorno'], 400);
    $n = $pd; $n['entorno'] = $ent; if ($cli !== '') $n['cliente'] = $cli; if ($key !== '') $n['api_key'] = $key; if ($ws !== '') $n['webhook_secret'] = $ws; if ($pro !== '') $n['producto'] = $pro;
    $n['paises'] = array_values(array_intersect(['br', 'us'], (array)($e['paises'] ?? [])));
    if (empty($n['api_key']) || empty($n['producto'])) salir(['ok' => false, 'error' => 'pd_faltan'], 400);
    $ch = curl_init(($ent === 'live' ? 'https://api.paddle.com' : 'https://sandbox-api.paddle.com') . '/products/' . rawurlencode($n['producto']));
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $n['api_key'], 'Paddle-Version: 1'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $r = json_decode(curl_exec($ch) ?: '', true); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code === 401 || $code === 403) salir(['ok' => false, 'error' => 'pd_key_invalida'], 400);
    if ($code !== 200) salir(['ok' => false, 'error' => 'pd_producto_no'], 400);
    $n['producto_nombre'] = $r['data']['name'] ?? '';
    escribir('paddle.json', $n);
    salir(['ok' => true, 'producto' => $n['producto_nombre'], 'entorno' => $ent, 'paises' => $n['paises']]);
}
if ($acao === 'precios') {
    $in = $e['precios'] ?? null; if (!is_array($in)) salir(['ok' => false, 'error' => 'datos'], 400);
    $num = fn($x, $a, $b) => is_numeric($x) && $x >= $a && $x <= $b;
    $c = ['maximos' => [], 'piso' => (int)($in['piso'] ?? 0)];
    if (!$num($c['piso'], 0, 90)) salir(['ok' => false, 'error' => 'piso'], 400);
    foreach (['ar' => [500, 10000000], 'br' => [1, 100000]] as $pa => $lim) foreach (PLANES_P as $p) {
        $v = $in['maximos'][$pa][$p] ?? null; if (!$num($v, $lim[0], $lim[1])) salir(['ok' => false, 'error' => "maximo_{$pa}_{$p}"], 400);
        $c['maximos'][$pa][$p] = $pa === 'ar' ? (int)$v : round((float)$v, 2);
    }
    $r = $in['relampago'] ?? [];
    $c['relampago'] = ['activa' => !empty($r['activa']), 'descuento' => (int)($r['descuento'] ?? 0), 'radio_km' => (int)($r['radio_km'] ?? 50), 'horas' => (int)($r['horas'] ?? 6), 'min_vecinos' => (int)($r['min_vecinos'] ?? 2)];
    if (!$num($c['relampago']['descuento'], 0, $c['piso']) || !$num($c['relampago']['radio_km'], 5, 300) || !$num($c['relampago']['horas'], 1, 48) || !$num($c['relampago']['min_vecinos'], 1, 20)) salir(['ok' => false, 'error' => 'relampago'], 400);
    $c['campanas'] = [];
    foreach (array_slice((array)($in['campanas'] ?? []), 0, 12) as $i => $x) {
        $f = fn($d) => preg_match('/^\d{4}-\d\d-\d\d$/', (string)$d) ? $d : null;
        $k = ['id' => preg_replace('/[^a-z0-9]/', '', strtolower((string)($x['id'] ?? ''))) ?: 'c' . $i, 'es' => mb_substr(trim((string)($x['es'] ?? '')), 0, 60), 'pt' => mb_substr(trim((string)($x['pt'] ?? '')), 0, 60),
              'descuento' => (int)($x['descuento'] ?? 0), 'desde' => $f($x['desde'] ?? ''), 'hasta' => $f($x['hasta'] ?? ''), 'activa' => !empty($x['activa']),
              'pais' => in_array($x['pais'] ?? '', ['ar', 'br', 'us'], true) ? $x['pais'] : ''];   // '' = todos los países
        if ($k['es'] === '' || $k['pt'] === '' || !$k['desde'] || !$k['hasta'] || $k['desde'] > $k['hasta'] || !$num($k['descuento'], 1, $c['piso'])) salir(['ok' => false, 'error' => 'campana_' . ($i + 1)], 400);
        $c['campanas'][] = $k;
    }
    $c['br_ofertas'] = []; $hm = leer('hotmart.json');
    $DIAS = ['mensal' => ['plan' => 'mensal', 'dias' => 31], 'anual' => ['plan' => 'anual', 'dias' => 366], 'temporada' => ['plan' => 'temporada', 'hasta' => '03-31']];
    foreach ((array)($in['br_ofertas'] ?? []) as $d => $pls) foreach (PLANES_P as $p) {
        $o = $pls[$p] ?? null; if (!$o || trim((string)($o['link'] ?? '')) === '') continue;
        $u = trim((string)$o['link']); $d = (int)$d;
        if (!$num($d, 1, $c['piso']) || !preg_match('#^https://(pay|go)\.hotmart\.com/[A-Za-z0-9]+\?(.*&)?off=([A-Za-z0-9]+)#', $u, $m) || !$num($o['precio'] ?? null, 1, 100000)) salir(['ok' => false, 'error' => "oferta_{$d}_{$p}"], 400);
        $c['br_ofertas'][(string)$d][$p] = ['link' => $u, 'precio' => round((float)$o['precio'], 2)];
        $hm['planes'][$m[3]] = $DIAS[$p];   // el aviso de Hotmart de esta oferta activa el plan correcto
    }
    if (!$c['br_ofertas']) $c['br_ofertas'] = (object)[];
    escribir('precios.json', $c); escribir('hotmart.json', $hm);
    salir(['ok' => true, 'precios_hoy' => precios_para('')]);
}
if ($acao === 'whatsapp') {   // datos de WhatsApp Business (Cloud API). Token y clave secreta: los pega Deik; vacío = conservar
    $w = leer('whatsapp.json');
    foreach (['phone_number_id' => '/^\d{6,25}$/', 'numero_publico' => '/^\d{10,15}$/', 'plantilla' => '/^[a-z0-9_]{1,60}$/'] as $k => $re) {
        $v = preg_replace('/\s+/', '', (string)($e[$k] ?? '')); if ($k === 'numero_publico') $v = preg_replace('/\D/', '', $v);
        if ($v === '') continue; if (!preg_match($re, $v)) salir(['ok' => false, 'error' => $k], 400); $w[$k] = $v;
    }
    foreach (['wa_token' => 'token', 'app_secret' => 'app_secret'] as $in => $k) { $v = trim((string)($e[$in] ?? '')); if ($v !== '') { if (strlen($v) > 600) salir(['ok' => false, 'error' => $k], 400); $w[$k] = $v; } }
    if (empty($w['phone_number_id']) && !empty($w['token'])) {   // busca solo el numero de la cuenta de WhatsApp de Aviso Sul
        $waba = $w['waba_id'] ?? '2181588913236388';
        $ch = curl_init('https://graph.facebook.com/v21.0/' . $waba . '/phone_numbers?fields=id,display_phone_number,verified_name');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $w['token']]]);
        $j = json_decode((string)curl_exec($ch), true) ?: []; curl_close($ch);
        if (!empty($j['data'][0]['id'])) { $w['phone_number_id'] = $j['data'][0]['id']; $w['numero_publico'] = $w['numero_publico'] ?? preg_replace('/\D/', '', $j['data'][0]['display_phone_number'] ?? ''); }
        else $w['error_api'] = $j['error']['message'] ?? 'sin_numero';
    }
    $w['activo'] = !empty($e['activo']) && !empty($w['token']) && !empty($w['phone_number_id']);
    // aviso con botones de seguimiento: nombre de la plantilla y números que lo reciben (prueba); botones_todos = a todos
    $v = preg_replace('/\s+/', '', (string)($e['plantilla_botones'] ?? '')); if ($v !== '') { if (!preg_match('/^[a-z0-9_]{1,60}$/', $v)) salir(['ok' => false, 'error' => 'plantilla'], 400); $w['plantilla_botones'] = $v; }
    if (array_key_exists('botones_para', $e)) $w['botones_para'] = array_values(array_filter(array_map(fn($t) => preg_replace('/\D/', '', $t), preg_split('/[,;\n]+/', (string)$e['botones_para'])), fn($t) => strlen($t) >= 10 && strlen($t) <= 15));
    if (array_key_exists('botones_todos', $e)) $w['botones_todos'] = !empty($e['botones_todos']);
    escribir('whatsapp.json', $w);
    salir(['ok' => true, 'activo' => $w['activo'], 'phone_number_id' => $w['phone_number_id'] ?? '', 'numero_publico' => $w['numero_publico'] ?? '', 'error_api' => $w['error_api'] ?? null]);
}
if ($acao === 'wa_prueba') {   // manda UNA plantilla de prueba al numero que escribe Deik (cuesta como un aviso real)
    $w = leer('whatsapp.json');
    if (empty($w['token']) || empty($w['phone_number_id'])) salir(['ok' => false, 'error' => 'falta_config'], 400);
    $to = preg_replace('/\D/', '', (string)($e['tel'] ?? '')); if (strlen($to) < 12 || strlen($to) > 15) salir(['ok' => false, 'error' => 'tel'], 400);
    $es = strpos($to, '54') === 0;
    $cuerpo = ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template',
        'template' => ['name' => $w['plantilla'] ?? 'aviso_clima', 'language' => ['code' => $es ? 'es' : 'pt_BR'],
            'components' => [['type' => 'body', 'parameters' => [
                ['type' => 'text', 'text' => $es ? 'PRUEBA: tormentas fuertes' : 'TESTE: tempestade forte'],
                ['type' => 'text', 'text' => (new DateTime('+3 hours', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('d/m H:i')],
                ['type' => 'text', 'text' => 'https://avisosul.com/' . ($es ? 'cordoba' : 'app') . '/']]]]]];
    $ch = curl_init('https://graph.facebook.com/v21.0/' . $w['phone_number_id'] . '/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $w['token'], 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($cuerpo)]);
    $res = curl_exec($ch); $cod = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode((string)$res, true) ?: [];
    salir(['ok' => $cod === 200, 'http' => $cod, 'id' => $j['messages'][0]['id'] ?? null, 'error' => $j['error']['message'] ?? null]);
}
if ($acao === 'wa_crear_botones') {   // crea en Meta la plantilla del aviso con 3 botones de seguimiento, en español y portugués
    $w = leer('whatsapp.json'); if (empty($w['token'])) salir(['ok' => false, 'error' => 'falta_config'], 400);
    $waba = $w['waba_id'] ?? '2181588913236388'; $nom = $w['plantilla_botones'] ?? 'aviso_clima_botones'; $out = [];
    $txt = ['es' => ["⚠️ {{1}}\nVigente hasta {{2}}.\nMás info: {{3}}\n\n¿Querés que la sigamos de cerca? Tocá una opción.", ['Avisame a 5 km', 'Contame cada 20 min', 'Apagar este aviso'], ['Alerta naranja por tormentas fuertes', '10/12 21:00', 'https://avisosul.com/cordoba/']],
            'pt_BR' => ["⚠️ {{1}}\nVálido até {{2}}.\nMais info: {{3}}\n\nQuer que a gente acompanhe de perto? Toque em uma opção.", ['Me avise a 5 km', 'Conte a cada 20 min', 'Desligar este aviso'], ['Alerta laranja de tempestades', '10/12 21:00', 'https://avisosul.com/portoalegre/']],
            // Hail Ahead (14/12): inglés para EE.UU., Canadá y Sudáfrica; francés para Montréal y Québec
            'en' => ["⚠️ {{1}}\nIn effect until {{2}}.\nMore info: {{3}}\n\nWant us to keep a close eye on it? Tap an option.", ['Alert me within 5 km', 'Updates every 20 min', 'Turn off this alert'], ['Winter Storm Warning', 'Dec 15, 6:00 PM CST', 'https://hailahead.com/chicago/']],
            'fr' => ["⚠️ {{1}}\nEn vigueur jusqu'au {{2}}.\nPlus d'infos : {{3}}\n\nVoulez-vous qu'on la suive de près ? Touchez une option.", ['Prévenez-moi à 5 km', 'Le point aux 20 min', 'Couper cette alerte'], ['Avertissement de neige', '15/12 09:00 EST', 'https://hailahead.com/montreal/']]];
    // con {idiomas:['en','fr']} crea solo esos; además crea la plantilla simple (sin botones) en esos idiomas
    $pide = array_values(array_intersect((array)($e['idiomas'] ?? []), array_keys($txt))); if ($pide) $txt = array_intersect_key($txt, array_flip($pide));
    $simples = [];
    foreach ($txt as $lg => [$body, $bs, $ej]) if (in_array($lg, ['en', 'fr'], true)) $simples[$lg] = [explode("\n\n", $body)[0] . "\n\nHail Ahead", $ej];   // Meta no acepta una variable al final
    foreach ($simples as $lg => [$body, $ej]) {
        $ch = curl_init('https://graph.facebook.com/v21.0/' . $waba . '/message_templates');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $w['token'], 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['name' => $w['plantilla'] ?? 'aviso_clima', 'category' => 'UTILITY', 'language' => $lg, 'components' => [
                ['type' => 'BODY', 'text' => $body, 'example' => ['body_text' => [$ej]]]]], JSON_UNESCAPED_UNICODE)]);
        $j = json_decode((string)curl_exec($ch), true) ?: []; curl_close($ch);
        $out['simple_' . $lg] = isset($j['error']) ? ['ok' => false, 'error' => $j['error']['error_user_msg'] ?? ($j['error']['message'] ?? 'error')] : ['ok' => true, 'estado' => $j['status'] ?? '', 'categoria' => $j['category'] ?? ''];
    }
    foreach ($txt as $lg => [$body, $bs, $ej]) {
        $ch = curl_init('https://graph.facebook.com/v21.0/' . $waba . '/message_templates');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $w['token'], 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['name' => $nom, 'category' => 'UTILITY', 'language' => $lg, 'components' => [
                ['type' => 'BODY', 'text' => $body, 'example' => ['body_text' => [$ej]]],
                ['type' => 'BUTTONS', 'buttons' => array_map(fn($b) => ['type' => 'QUICK_REPLY', 'text' => $b], $bs)]]], JSON_UNESCAPED_UNICODE)]);
        $j = json_decode((string)curl_exec($ch), true) ?: []; curl_close($ch);
        $out[$lg] = isset($j['error']) ? ['ok' => false, 'error' => $j['error']['error_user_msg'] ?? ($j['error']['message'] ?? 'error')] : ['ok' => true, 'estado' => $j['status'] ?? '', 'categoria' => $j['category'] ?? ''];
    }
    salir(['ok' => true, 'nombre' => $nom, 'r' => $out]);
}
if ($acao === 'wa_prueba_botones') {   // aviso de prueba CON botones a un número, para probar el seguimiento de punta a punta
    require_once __DIR__ . '/wa_seguir.php';
    $w = leer('whatsapp.json'); if (empty($w['token']) || empty($w['phone_number_id'])) salir(['ok' => false, 'error' => 'falta_config'], 400);
    $to = preg_replace('/\D/', '', (string)($e['tel'] ?? '')); if (strlen($to) < 12 || strlen($to) > 15) salir(['ok' => false, 'error' => 'tel'], 400);
    $s = preg_replace('/[^a-z0-9]/', '', (string)($e['ciudad'] ?? '')) ?: (strpos($to, '55') === 0 ? 'portoalegre' : 'cordoba'); $cc = null;
    foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $c) if ($c['slug'] === $s) $cc = $c;
    if (!$cc) salir(['ok' => false, 'error' => 'ciudad'], 400);
    $es = strpos($to, '55') !== 0; $hasta = time() + 3 * 3600;
    $tit = $es ? 'PRUEBA: tormentas fuertes en ' . $cc['nombre'] : 'TESTE: tempestade forte em ' . $cc['nombre'];
    $h = (new DateTime('@' . $hasta))->setTimezone(new DateTimeZone('America/Argentina/Buenos_Aires'))->format('d/m H:i');
    $id = ws_registrar($to, $cc['lat'], $cc['lon'], $cc['nombre'], $tit, $hasta, $es ? 'es' : 'pt');
    [$cod, $j] = ws_graph($w, ['to' => $to, 'type' => 'template', 'template' => ['name' => $w['plantilla_botones'] ?? 'aviso_clima_botones', 'language' => ['code' => $es ? 'es' : 'pt_BR'],
        'components' => array_merge([['type' => 'body', 'parameters' => array_map(fn($p) => ['type' => 'text', 'text' => $p], [$tit, $h, 'https://avisosul.com/' . $s . '/'])]], ws_comp_botones($id))]]);
    $via = 'plantilla';
    if ($cod !== 200) {   // plantilla sin aprobar: si la persona le escribió al número en las últimas 24 h, sale como mensaje con botones
        $err1 = $j['error']['message'] ?? ('HTTP ' . $cod);
        [$cod, $j] = ws_mandar_botones($w, $to, '⚠️ ' . $tit . "\n" . ($es ? 'Vigente hasta ' : 'Válido até ') . $h . "\n" . ($es ? '¿Querés que la sigamos de cerca?' : 'Quer que a gente acompanhe de perto?'), $id, $es, ['S5', 'S20', 'OFF']);
        $via = 'mensaje'; if ($cod !== 200) salir(['ok' => false, 'error' => 'Plantilla: ' . $err1 . ' · Mensaje: ' . ($j['error']['message'] ?? ('HTTP ' . $cod))]);
    }
    salir(['ok' => true, 'via' => $via, 'id' => $j['messages'][0]['id'] ?? null, 'ciudad' => $cc['nombre']]);
}
if ($acao === 'wa_seguimientos') {   // seguimientos activos (para ver en /admin que el botón quedó registrado)
    $d = json_decode(@file_get_contents(dir_privado() . '/whatsapp_seguimientos.json') ?: '{}', true) ?: [];
    salir(['ok' => true, 'lista' => array_values(array_map(fn($t, $x) => ['tel' => '…' . substr($t, -4), 'modo' => $x['modo'], 'lugar' => $x['lugar'], 'n' => $x['n'], 'hasta' => $x['hasta']], array_keys($d), $d))]);
}
if ($acao === 'wa_plantillas') {   // lista las plantillas de la cuenta de WhatsApp; con {crear:{name,category,language,body}} crea una
    $w = leer('whatsapp.json'); if (empty($w['token'])) salir(['ok' => false, 'error' => 'falta_config'], 400);
    $waba = $w['waba_id'] ?? '2181588913236388'; $cr = $e['crear'] ?? null;
    $ch = curl_init('https://graph.facebook.com/v21.0/' . $waba . '/message_templates' . ($cr ? '' : '?fields=name,status,category,language,rejected_reason&limit=50'));
    $op = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $w['token'], 'Content-Type: application/json']];
    if ($cr) {
        $comp = [['type' => 'BODY', 'text' => mb_substr((string)($cr['body'] ?? ''), 0, 1024)]];
        if (!empty($cr['ejemplo'])) $comp[0]['example'] = ['body_text' => [array_map('strval', (array)$cr['ejemplo'])]];
        $op[CURLOPT_POST] = true; $op[CURLOPT_POSTFIELDS] = json_encode(['name' => preg_replace('/[^a-z0-9_]/', '', strtolower((string)($cr['name'] ?? ''))),
            'category' => in_array($cr['category'] ?? '', ['MARKETING', 'UTILITY'], true) ? $cr['category'] : 'MARKETING', 'language' => (string)($cr['language'] ?? 'pt_BR'), 'components' => $comp]);
    }
    curl_setopt_array($ch, $op); $j = json_decode((string)curl_exec($ch), true) ?: []; curl_close($ch);
    salir(['ok' => !isset($j['error']), 'r' => $j]);
}
if ($acao === 'wa_mandar') {   // manda UNA plantilla aprobada a un número: {tel, plantilla, idioma, params:[...]}
    $w = leer('whatsapp.json'); if (empty($w['token']) || empty($w['phone_number_id'])) salir(['ok' => false, 'error' => 'falta_config'], 400);
    $to = preg_replace('/\D/', '', (string)($e['tel'] ?? '')); if (strlen($to) < 12 || strlen($to) > 15) salir(['ok' => false, 'error' => 'tel'], 400);
    $tp = ['name' => preg_replace('/[^a-z0-9_]/', '', (string)($e['plantilla'] ?? '')), 'language' => ['code' => (string)($e['idioma'] ?? 'pt_BR')]];
    $ps = array_map(function ($v) { return ['type' => 'text', 'text' => (string)$v]; }, (array)($e['params'] ?? []));
    if ($ps) $tp['components'] = [['type' => 'body', 'parameters' => $ps]];
    $ch = curl_init('https://graph.facebook.com/v21.0/' . $w['phone_number_id'] . '/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $w['token'], 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template', 'template' => $tp])]);
    $res = curl_exec($ch); $cod = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); $j = json_decode((string)$res, true) ?: [];
    salir(['ok' => $cod === 200, 'http' => $cod, 'id' => $j['messages'][0]['id'] ?? null, 'error' => $j['error']['message'] ?? null]);
}
if ($acao === 'wa_estado') {   // estados de entrega que mando Meta al webhook + salud del numero
    $w = leer('whatsapp.json'); $num = null;
    if (!empty($w['token']) && !empty($w['phone_number_id'])) {
        $ch = curl_init('https://graph.facebook.com/v21.0/' . $w['phone_number_id'] . '?fields=display_phone_number,verified_name,status,name_status,quality_rating,account_mode,messaging_limit_tier');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $w['token']]]);
        $num = json_decode((string)curl_exec($ch), true); curl_close($ch);
        if (isset($num['error'])) $num = ['error' => $num['error']['message'] ?? 'error'];
    }
    $apps = null;
    if (!empty($w['token'])) {
        $waba = '2181588913236388';
        if (!empty($e['suscribir'])) {   // conecta la app del token a la cuenta de WhatsApp para recibir webhooks
            $ch = curl_init('https://graph.facebook.com/v21.0/' . $waba . '/subscribed_apps');
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $w['token']]]);
            curl_exec($ch); curl_close($ch);
        }
        $ch = curl_init('https://graph.facebook.com/v21.0/' . $waba . '/subscribed_apps');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $w['token']]]);
        $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
        $apps = isset($r['error']) ? ('error: ' . ($r['error']['message'] ?? '')) : implode(', ', array_map(function ($a) { return ($a['whatsapp_business_api_data']['name'] ?? '?') . ' (' . ($a['whatsapp_business_api_data']['id'] ?? '') . ')'; }, $r['data'] ?? []));
    }
    salir(['ok' => true, 'apps' => $apps, 'numero' => $num, 'estados' => array_slice(leer('whatsapp_estados.json') ?: [], 0, 10), 'hits' => array_slice(leer('whatsapp_hits.json') ?: [], 0, 5)]);
}
if ($acao === 'bienvenida' || $acao === 'bv_prueba') {   // secuencia de bienvenida por mail (api/bienvenida.php)
    define('BV_LIB', 1); require __DIR__ . '/bienvenida.php';
    if ($acao === 'bienvenida') {
        if (isset($e['activa'])) { escribir('bienvenida_cfg.json', ['activa' => (bool)$e['activa']]); if ($e['activa']) con_archivo('bienvenida.json', function ($d) { if (empty($d['desde'])) $d['desde'] = time(); return [$d, true]; }); }
        $st = leer('bienvenida.json'); $n = ['enviados' => 0, 'bajas' => 0, 'cuentas' => 0];
        foreach (($st['cuentas'] ?? []) as $x) { $n['cuentas']++; $n['enviados'] += count($x['p'] ?? []); if (!empty($x['baja'])) $n['bajas']++; }
        salir(['ok' => true, 'activa' => bv_activa(), 'desde' => $st['desde'] ?? null, 'stats' => $n]);
    }
    $em = strtolower(trim((string)($e['email'] ?? ''))); if (!filter_var($em, FILTER_VALIDATE_EMAIL)) salir(['ok' => false, 'error' => 'email'], 400);
    $pais = ($e['lang'] ?? 'es') === 'pt' ? 'br' : 'ar'; $r = [];
    foreach ([0, 1, 2] as $p) { [$as, $tx] = bv_mail($p, $pais, $em); $r[] = (bool)enviar_mail($em, $as, $tx, $pais === 'ar' ? 'Alerta Sur' : 'Aviso Sul'); }
    salir(['ok' => !in_array(false, $r, true), 'enviados' => $r]);
}
if ($acao === 'calendario') {   // países y temporadas (rotación para tener 1 o 2 campañas prendidas por día). Solo lectura.
    require_once __DIR__ . '/anuncios_auto.php'; require_once __DIR__ . '/_calendario.php'; require_once __DIR__ . '/rayos.php'; require_once __DIR__ . '/_pauta_vivo.php';
    $mca = null; try { $mca = meta_campanas_activas(); } catch (Throwable $x) { }
    $real = $mca && !isset($mca['error']) ? $mca['lista'] : null;
    $fu = []; try { $fu = ciudades_fuertes($mca['lista'] ?? []); } catch (Throwable $x) { }
    salir(['ok' => true] + calendario_paises(null, $real) + ['campanas' => $mca, 'fuertes' => $fu]);
}
if ($acao === 'sala' || $acao === 'sala_cmd') {   // Sala de control (/admin/sala/): todo en un solo pedido. Solo lectura, salvo sala_cmd (orden del panel táctil a la pantalla grande)
    if ($acao === 'sala_cmd') {
        $c = ['id' => time() . '-' . mt_rand(100, 999), 't' => time(), 'cmd' => preg_replace('/[^a-z_]/', '', (string)($e['cmd'] ?? '')), 'arg' => mb_substr((string)($e['arg'] ?? ''), 0, 140)];
        if ($c['cmd'] === '') salir(['ok' => false], 400);
        escribir('sala_cmd.json', $c); salir(['ok' => true, 'cmd' => $c]);
    }
    $raiz = dirname(__DIR__); $dd = is_dir("$raiz/vivo/datos") ? "$raiz/vivo/datos" : "$raiz/datos";
    $ahora = time(); $tz = new DateTimeZone('America/Argentina/Cordoba');
    $hoy0 = (new DateTime('today', $tz))->getTimestamp();
    $ORD = ['' => 1, 'amarillo' => 1, 'naranja' => 2, 'rojo' => 3];
    $ciu = []; $pais_de = [];
    foreach (json_decode(@file_get_contents("$raiz/ciudades.json") ?: '[]', true) ?: [] as $c) {
        $a = json_decode(@file_get_contents("$dd/{$c['slug']}.json") ?: '', true) ?: [];
        $w = json_decode(@file_get_contents("$dd/{$c['slug']}_tiempo.json") ?: '', true) ?: [];
        $av = []; $niv = 0; $prox = 0; $proxD = 0;
        foreach ((array)($a['avisos'] ?? []) as $x) {
            $h = strtotime((string)($x['hasta'] ?? '')) ?: 0; if ($h && $h < $ahora) continue;
            $d = strtotime((string)($x['desde'] ?? '')) ?: 0;
            // "con aviso" = vigente AHORA; los que empiezan en las próximas 6 h van aparte, para no inflar la cuenta
            $n = $ORD[$x['nivel'] ?? ''] ?? 1;
            if (!$d || $d <= $ahora) $niv = max($niv, $n);
            elseif ($d <= $ahora + 6 * 3600) { if ($n > $prox || ($n === $prox && $d < $proxD)) $proxD = $d; $prox = max($prox, $n); }
            $av[] = ['t' => $x['titulo_es'] ?? ($x['titulo_pt'] ?? ''), 'n' => $x['nivel'] ?? '', 'd' => $d, 'h' => $h, 'u' => $x['url'] ?? ''];
        }
        $pais_de[$c['slug']] = $c['pais'];
        $ciu[$c['slug']] = ['s' => $c['slug'], 'n' => $c['nombre'], 'p' => $c['pais'], 'lat' => $c['lat'], 'lon' => $c['lon'], 'niv' => $niv, 'prox' => $prox, 'proxD' => $proxD, 'av' => $av,
            'act' => strtotime((string)($a['actualizado'] ?? '')) ?: 0, 'wact' => strtotime((string)($w['actualizado'] ?? '')) ?: 0, 'temp' => $w['temp'] ?? null, 'ico' => $w['ahora']['ico'] ?? '', 'viento' => $w['viento_kmh'] ?? null,
            'vdir' => $w['viento_dir'] ?? null, 'racha' => $w['horas'][0]['racha'] ?? null,   // para la capa de viento: la sala no baja un archivo por ciudad
            'reg' => 0, 'reg24' => 0, 'prem' => 0,
            // horas con tormenta eléctrica en el pronóstico de las próximas 6 h (MET Norway), solo con dato fresco
            'torm' => (time() - (strtotime((string)($w['actualizado'] ?? '')) ?: 0) < 5400) ? count((array)($w['tormenta'] ?? [])) : 0];
    }
    // cuentas: totales, por ciudad y altas por hora (últimas 48 h). Sin emails.
    $prem = leer('premium.json'); $cu = leer('cuentas.json');
    $tot = ['cuentas' => 0, 'hoy' => 0, 'h24' => 0, 'd7' => 0, 'premium' => 0, 'activos24' => 0, 'ar' => 0, 'br' => 0, 'au' => 0, 'us' => 0, 'ca' => 0, 'za' => 0, 'gb' => 0, 'ie' => 0, 'uy' => 0, 'py' => 0, 'bo' => 0, 'cl' => 0, 'pe' => 0, 'ec' => 0, 'zm' => 0, 'zw' => 0, 'mw' => 0, 'mz' => 0, 'ao' => 0];
    $pp = [];   // por país: cuentas, Premium, altas de hoy y de 24 h (gráfico comparativo de la sala)
    foreach (['ar', 'br', 'uy', 'py', 'bo', 'cl', 'pe', 'ec', 'au', 'us', 'ca', 'za', 'gb', 'ie', 'zm', 'zw', 'mw', 'mz', 'ao'] as $p0) $pp[$p0] = ['cuentas' => 0, 'premium' => 0, 'hoy' => 0, 'h24' => 0];
    $horas = array_fill(0, 48, 0); $altas = [];
    // Las cuentas creadas con email sin código viven en cuentas_nv.json (una entrada por dispositivo): se suman una vez por email.
    $tot['sinverif'] = 0;
    foreach (leer('cuentas_nv.json') as $x) {
        $em = strtolower((string)($x['email'] ?? '')); if ($em === '' || isset($cu[$em])) continue;
        $t0 = (int)($x['t'] ?? 0); $v0 = (int)($x['visto'] ?? $t0); $aj0 = (array)($x['ajustes'] ?? []);
        if (!isset($nvv[$em])) { $nvv[$em] = ['creado' => $t0, 'ajustes' => $aj0, 'visto' => $v0]; continue; }
        $nvv[$em]['creado'] = min($nvv[$em]['creado'], $t0); $nvv[$em]['visto'] = max($nvv[$em]['visto'], $v0);
        if (empty($nvv[$em]['ajustes']['c']) && !empty($aj0['c'])) $nvv[$em]['ajustes'] = $aj0;
    }
    $tot['sinverif'] = count($nvv ?? []);
    foreach ($cu + ($nvv ?? []) as $em => $c) {
        $t = (int)($c['creado'] ?? 0); $aj = (array)($c['ajustes'] ?? []); $s = (string)($aj['c'] ?? '');
        $lg = (string)($aj['lang'] ?? ''); $p = $pais_de[$s] ?? ($lg === 'es' ? 'ar' : ($lg === 'en' ? 'au' : 'br'));
        if (!isset($pp[$p])) $pp[$p] = ['cuentas' => 0, 'premium' => 0, 'hoy' => 0, 'h24' => 0];
        $tot['cuentas']++; $tot[$p] = ($tot[$p] ?? 0) + 1; $pp[$p]['cuentas']++;
        if ($t >= $hoy0) $pp[$p]['hoy']++; if ($t > $ahora - 86400) $pp[$p]['h24']++;
        if ((int)($prem[$em]['hasta'] ?? 0) > $ahora) $pp[$p]['premium']++;
        if ($t >= $hoy0) $tot['hoy']++; if ($t > $ahora - 86400) $tot['h24']++; if ($t > $ahora - 7 * 86400) $tot['d7']++;
        if ((int)($c['visto'] ?? 0) > $ahora - 86400) $tot['activos24']++;
        $k = (int)floor(($ahora - $t) / 3600); if ($k >= 0 && $k < 48) $horas[47 - $k]++;
        $esP = (int)($prem[$em]['hasta'] ?? 0) > $ahora; if ($esP) $tot['premium']++;
        if (isset($ciu[$s])) { $ciu[$s]['reg']++; if ($t > $ahora - 86400) $ciu[$s]['reg24']++; if ($esP) $ciu[$s]['prem']++; }
        if ($t > $ahora - 3 * 86400) $altas[] = ['t' => $t, 'c' => $ciu[$s]['n'] ?? '', 'p' => $p];
    }
    // ventas (sin emails)
    $ventas = [];
    foreach (array_slice(leer('hotmart_eventos.json'), -60) as $x) if (in_array($x['ev'] ?? '', ['PURCHASE_APPROVED', 'PURCHASE_COMPLETE'], true))
        $ventas[] = ['t' => (int)$x['t'], 'p' => 'br', 'plan' => (string)((leer('hotmart.json')['planes'][$x['off'] ?? '']['plan'] ?? '') ?: 'premium'), 'monto' => null];
    foreach (array_slice(leer('mp_eventos.json'), -60) as $x) if (($x['estado'] ?? '') === 'approved')
        $ventas[] = ['t' => (int)$x['t'], 'p' => 'ar', 'plan' => (string)($x['plan'] ?? ''), 'monto' => $x['monto'] ?? null];
    usort($ventas, fn($a, $b) => $b['t'] <=> $a['t']);
    // reportes de vecinos (72 h)
    $vec = [];
    foreach (leer('vecinos.json') as $x) if (is_array($x) && ($x['t'] ?? 0) > $ahora - 72 * 3600)
        $vec[] = ['t' => (int)$x['t'], 'tipo' => $x['tipo'] ?? '', 'tam' => $x['tam'] ?? null, 'tx' => mb_substr((string)($x['tx'] ?? ''), 0, 120), 'lat' => $x['lat'] ?? null, 'lon' => $x['lon'] ?? null, 'conf' => count($x['c'] ?? []), 'media' => !empty($x['media'])];
    usort($vec, fn($a, $b) => $b['t'] <=> $a['t']);
    // embudo (7 días) y precios
    $emb = leer('embudo.json'); ksort($emb);
    // histórico desde el lanzamiento (1/12/2026): visitas y vistas de Premium del embudo, registros por fecha de alta, compras aprobadas
    $L0 = '2026-12-01'; $lanz = strtotime('2026-12-01 00:00:00 America/Argentina/Cordoba');
    $hist = ['desde' => $L0, 'visitas' => 0, 'premium_ver' => 0, 'registros' => 0, 'compras' => 0, 'premium_activos' => $tot['premium'], 'por_dia' => []];
    foreach ($emb as $d => $x) if ($d >= $L0) {
        $sm = fn($k) => array_sum(array_map('intval', (array)($x[$k] ?? [])));
        $hist['visitas'] += $sm('visita'); $hist['premium_ver'] += $sm('premium_ver');
        $hist['por_dia'][$d] = ['visitas' => $sm('visita'), 'registros' => 0, 'compras' => 0];
    }
    foreach ($cu + ($nvv ?? []) as $c) { $t = (int)($c['creado'] ?? 0); if ($t >= $lanz) { $hist['registros']++; $d = (new DateTime('@' . $t))->setTimezone($tz)->format('Y-m-d'); if (isset($hist['por_dia'][$d])) $hist['por_dia'][$d]['registros']++; } }
    $compra = function ($t) use (&$hist, $lanz, $tz) { if ($t < $lanz) return; $hist['compras']++; $d = (new DateTime('@' . $t))->setTimezone($tz)->format('Y-m-d'); if (isset($hist['por_dia'][$d])) $hist['por_dia'][$d]['compras']++; };
    // Solo cobros reales: Hotmart PURCHASE_APPROVED con precio > 0 y sin prueba gratis (COMPLETE es el fin de la garantía, no un cobro);
    // Mercado Pago aprobado con monto > 0. Cada cobro se cuenta una vez aunque el aviso llegue repetido.
    $cobrados = []; $vistos = [];
    foreach (leer('hotmart_eventos.json') as $x) {
        if (($x['ev'] ?? '') !== 'PURCHASE_APPROVED') continue;
        $dd = (array)($x['raw']['data'] ?? ($x['raw'] ?? [])); $pu = (array)($dd['purchase'] ?? []);
        $val = $pu['price']['value'] ?? ($pu['full_price']['value'] ?? null);
        if (!empty($pu['is_free_trial']) || !empty($dd['subscription']['is_free_trial']) || $val === null || (float)$val <= 0) continue;
        $k = 'h:' . ($x['tx'] ?? ''); if (($x['tx'] ?? '') !== '' && isset($vistos[$k])) continue; $vistos[$k] = 1;
        $compra((int)($x['t'] ?? 0)); $cobrados[strtolower((string)($x['email'] ?? ''))] = 1;
    }
    foreach (leer('mp_eventos.json') as $x) {
        if (($x['estado'] ?? '') !== 'approved' || (float)($x['monto'] ?? 0) <= 0) continue;
        $k = 'm:' . ($x['pago'] ?? ''); if (($x['pago'] ?? '') !== '' && isset($vistos[$k])) continue; $vistos[$k] = 1;
        $compra((int)($x['t'] ?? 0)); $cobrados[strtolower((string)($x['email'] ?? ''))] = 1;
    }
    // el registro de Mercado Pago guarda solo los últimos 300 avisos: un cobro viejo que ya salió de ahí se toma de premium.json
    // (marca "mr…" = cobro aprobado con plan válido), fechado en su última actualización
    foreach ($prem as $em => $x) { $em = strtolower((string)$em); if (isset($cobrados[$em])) continue;
        $n = count(array_filter((array)($x['tx'] ?? []), fn($v) => strncmp((string)$v, 'mr', 2) === 0));
        for ($i = 0; $i < $n; $i++) $compra((int)($x['act'] ?? 0)); if ($n) $cobrados[$em] = 1; }
    // pruebas gratis en curso (todavía sin ningún cobro): activas o con el cobro atrasado
    $hist['pruebas'] = 0;
    // suscripciones de Mercado Pago: estado del último aviso por email (una prueba con la suscripción cancelada ya no va a cobrar)
    $sus = []; foreach (leer('mp_eventos.json') as $x) if (strncmp((string)($x['estado'] ?? ''), 'suscripcion/', 12) === 0) $sus[strtolower((string)($x['email'] ?? ''))] = substr($x['estado'], 12);
    foreach ($prem as $em => $x) if (!empty($x['prueba']) && !isset($cobrados[strtolower((string)$em)]) && !(($x['fuente'] ?? '') === 'mercadopago' && in_array($sus[strtolower((string)$em)] ?? '', ['cancelled', 'paused'], true)) && in_array($x['estado'] ?? '', ['activa', 'atrasada'], true)) { $hist['pruebas']++;
        $hist['pruebas_lista'][] = ['q' => substr((string)$em, 0, 3), 'fuente' => $x['fuente'] ?? 'hotmart', 'plan' => $x['plan'] ?? '', 'estado' => $x['estado'] ?? '', 'desde' => (int)$x['prueba'], 'hasta' => (int)($x['hasta'] ?? 0)]; }
    $emb = array_slice($emb, -7, null, true);
    $pc = precios_cfg(); $ph = precios_para('');
    $relamp = []; if (!empty($pc['relampago']['activa'])) foreach ($ciu as $s => $c) if ($c['niv'] >= 1 && hay_temporal($s, $pc)) $relamp[] = $s;
    // pauta: agente de anuncios + gasto de hoy en Meta (se consulta como mucho cada 10 min)
    $ads = null; $gasto = null;
    try {
        require_once __DIR__ . '/anuncios_auto.php'; $mc = ma_cfg();
        $ads = ['prueba' => !empty($mc['prueba']), 'plan' => plan($mc), 'log' => array_slice(leer('meta_ads_log.json'), -6)];
        $g = leer('sala_meta.json');
        if ($mc['token'] && (int)($g['t'] ?? 0) < $ahora - 600) {
            $g = ['t' => $ahora, 'hoy' => null, 'total' => null];
            foreach (['hoy' => 'today', 'total' => 'maximum'] as $k => $pre) {
                try { $r = graph($mc, 'GET', 'act_1946856972962522/insights', ['fields' => 'spend,impressions,clicks,reach', 'date_preset' => $pre]); $g[$k] = $r['data'][0] ?? ['spend' => 0, 'impressions' => 0, 'clicks' => 0]; }
                catch (Exception $x) { $g['error'] = mb_substr($x->getMessage(), 0, 160); }
            }
            escribir('sala_meta.json', $g);
        }
        $gasto = $g ?: null;
    } catch (Throwable $x) { $ads = ['error' => mb_substr($x->getMessage(), 0, 160)]; }
    usort($altas, fn($a, $b) => $b['t'] <=> $a['t']);
    // pasos de la tarea del servidor que están fallando (correo trabado, avisos, etc.): la sala los muestra en rojo
    $sist = []; try { require_once __DIR__ . '/agentes_control.php'; $ag = ag_resumen();
        if (!empty($ag['parada'])) $sist[] = 'La tarea del servidor no corre hace más de 30 min';
        foreach ($ag['pasos'] as $q) if (!empty($q['mal'])) $sist[] = $q['nombre'] . ' sin funcionar desde ' . ($q['ok'] ? date('H:i', $q['ok'] - 3 * 3600) : 'hace rato');
    } catch (Throwable $x) { }
    // campañas ACTIVAS de verdad en Meta y ciudades con granizo en vivo o rayos fuertes encima (con o sin aviso oficial)
    $mca = null; $fu = [];
    try { require_once __DIR__ . '/rayos.php'; require_once __DIR__ . '/_pauta_vivo.php'; $mca = meta_campanas_activas(); $fu = ciudades_fuertes($mca['lista'] ?? []); }
    catch (Throwable $x) { $mca = ['lista' => [], 'error' => mb_substr($x->getMessage(), 0, 160)]; }
    $cal = null; try { require_once __DIR__ . '/_calendario.php'; $cal = calendario_paises($ahora, $mca && !isset($mca['error']) ? $mca['lista'] : null); } catch (Throwable $x) { $cal = ['error' => mb_substr($x->getMessage(), 0, 160)]; }
    salir(['ok' => true, 'ahora' => $ahora, 'calendario' => $cal, 'ciudades' => array_values($ciu),'tot' => $tot, 'paises' => $pp, 'horas' => $horas, 'altas' => array_slice($altas, 0, 25),
        'ventas' => array_slice($ventas, 0, 15), 'vecinos' => array_slice($vec, 0, 40), 'embudo' => $emb, 'historico' => $hist,
        'precio' => ['desc' => $ph['descuento'], 'campana' => $ph['campana']['es'] ?? null, 'relampago' => $relamp],
        'ads' => $ads, 'gasto' => $gasto, 'campanas' => $mca, 'fuertes' => $fu, 'tope' => 195000, 'seguimiento' => array_values(array_filter(leer('sala_seguimiento.json'), fn($x) => ($x['t'] ?? 0) > $ahora - 3 * 3600)), 'cmd' => leer('sala_cmd.json') ?: null, 'sistema' => $sist]);
}
if ($acao === 'sala_vivo') {   // transmisiones EN VIVO de YouTube para una búsqueda (canales locales y cámaras de la ciudad). Solo lectura, guardado 20 min.
    $canal = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($e['canal'] ?? ''));
    if ($canal !== '') {   // video que el canal está transmitiendo ahora (el reproductor por canal de YouTube falla seguido)
        $ch = curl_init('https://www.youtube.com/channel/' . $canal . '/live');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true, CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Safari/537.36', 'Accept-Language: es-AR,es;q=0.9', 'Cookie: CONSENT=YES+cb; SOCS=CAI']]);
        $h = (string)curl_exec($ch); curl_close($ch);
        $id = null;
        foreach (['#<link rel="canonical" href="https://www\.youtube\.com/watch\?v=([A-Za-z0-9_-]{11})"#', '#"videoDetails":\{"videoId":"([A-Za-z0-9_-]{11})"#', '#og:url" content="https://www\.youtube\.com/watch\?v=([A-Za-z0-9_-]{11})"#'] as $re)
            if (preg_match($re, $h, $m)) { $id = $m[1]; break; }
        salir(['ok' => true, 'video' => $id, 'vivo' => $id && strpos($h, '"isLiveNow":true') !== false]);
    }
    $q = mb_substr(trim(preg_replace('/\s+/', ' ', (string)($e['q'] ?? ''))), 0, 80); if ($q === '') salir(['ok' => false], 400);
    $cache = leer('vivo_cache.json'); $k = md5(mb_strtolower($q));
    if (isset($cache[$k]) && ($cache[$k]['t'] ?? 0) > time() - 1200) salir(['ok' => true, 'items' => $cache[$k]['items'], 'cache' => true]);
    $ch = curl_init('https://www.youtube.com/results?search_query=' . rawurlencode($q) . '&sp=EgJAAQ%3D%3D');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true, CURLOPT_ENCODING => '',
        CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Safari/537.36', 'Accept-Language: es-AR,es;q=0.9,pt-BR;q=0.8', 'Cookie: CONSENT=YES+cb; SOCS=CAI']]);
    $h = (string)curl_exec($ch); curl_close($ch);
    $items = [];
    if (preg_match('/var ytInitialData = (\{.*?\});<\/script>/s', $h, $m)) {
        $d = json_decode($m[1], true);
        $walk = function ($o) use (&$walk, &$items) {
            if (!is_array($o) || count($items) >= 16) return;
            if (isset($o['videoRenderer']['videoId'])) { $v = $o['videoRenderer'];
                $tx = fn($x) => implode('', array_map(fn($r) => (string)($r['text'] ?? ''), (array)($x['runs'] ?? [])));
                $items[] = ['id' => $v['videoId'], 't' => mb_substr($tx($v['title'] ?? []), 0, 110), 'ch' => mb_substr($tx($v['ownerText'] ?? []), 0, 60)]; }
            foreach ($o as $x) if (is_array($x)) $walk($x);
        };
        $walk($d);
    }
    if (!$items) salir(['ok' => true, 'items' => []]);   // una respuesta vacía de YouTube no se guarda: se reintenta en el próximo pedido
    $cache[$k] = ['t' => time(), 'items' => $items];
    if (count($cache) > 80) { uasort($cache, fn($a, $b) => $b['t'] <=> $a['t']); $cache = array_slice($cache, 0, 60, true); }
    escribir('vivo_cache.json', $cache);
    salir(['ok' => true, 'items' => $items]);
}
if ($acao === 'sala_seguir') {   // marca (o desmarca) un día de una ciudad para darle seguimiento; la sala avisa cuando faltan pocas horas
    $s = preg_replace('/[^a-z0-9_-]/', '', (string)($e['slug'] ?? '')); $f = (string)($e['fecha'] ?? '');
    if ($s === '' || !preg_match('/^\d{4}-\d\d-\d\d$/', $f)) salir(['ok' => false], 400);
    $sg = leer('sala_seguimiento.json'); $k = "$s|$f";
    if (!empty($e['quitar']) || (isset($sg[$k]) && empty($e['poner']))) unset($sg[$k]);
    else $sg[$k] = ['s' => $s, 'f' => $f, 'n' => mb_substr((string)($e['nombre'] ?? $s), 0, 60), 't' => (int)($e['t'] ?? 0) ?: strtotime("$f 15:00:00 America/Argentina/Cordoba"), 'txt' => mb_substr((string)($e['txt'] ?? ''), 0, 80), 'creado' => time()];
    foreach ($sg as $kk => $x) if (($x['t'] ?? 0) < time() - 86400) unset($sg[$kk]);
    escribir('sala_seguimiento.json', $sg); salir(['ok' => true, 'seguimiento' => array_values($sg)]);
}
if ($acao === 'sala_ciudad') {   // cuadros de una ciudad: pronóstico 7 días (MET Norway), noticias (RSS de Google Noticias), avisos anteriores y reportes de vecinos
    require_once __DIR__ . '/_sala_ua.php';
    $s = preg_replace('/[^a-z0-9_-]/', '', (string)($e['slug'] ?? '')); $raiz = dirname(__DIR__); $c = null;
    foreach (json_decode(@file_get_contents("$raiz/ciudades.json") ?: '[]', true) ?: [] as $x) if ($x['slug'] === $s) $c = $x;
    if (!$c) salir(['ok' => false], 404);
    $dc = dir_privado() . '/sala_cache'; if (!is_dir($dc)) @mkdir($dc, 0750, true);
    $bajar = function ($url, $ua) { $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => $ua]); $r = curl_exec($ch); $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200; curl_close($ch); return $ok ? $r : null; };
    $cache = function ($n, $seg, $fn) use ($dc) { $f = "$dc/$n.json"; if (file_exists($f) && filemtime($f) > time() - $seg) return json_decode(file_get_contents($f), true);
        $d = $fn(); if ($d !== null) { file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE)); return $d; } return file_exists($f) ? json_decode(file_get_contents($f), true) : null; };
    $tz = new DateTimeZone($c['tz'] ?? 'America/Argentina/Cordoba');   // días con la fecha local de la ciudad (Australia va 13-14 h adelante)
    $dias = $cache("pron_$s", 3600, function () use ($c, $bajar, $tz) {
        $r = $bajar('https://api.met.no/weatherapi/locationforecast/2.0/compact?lat=' . round($c['lat'], 4) . '&lon=' . round($c['lon'], 4), SALA_UA_MET);
        $j = json_decode((string)$r, true); if (empty($j['properties']['timeseries'])) return null; $d = [];
        foreach ($j['properties']['timeseries'] as $p) {
            $t = strtotime($p['time']); $k = (new DateTime("@$t"))->setTimezone($tz)->format('Y-m-d'); $x = $p['data'];
            if (!isset($d[$k])) $d[$k] = ['f' => $k, 'max' => -99, 'min' => 99, 'mm' => 0, 'viento' => 0, 'tormenta' => false, 'fuerte' => false, 't' => 0, 'sim' => []];
            $te = $x['instant']['details']['air_temperature'] ?? null; if ($te !== null) { $d[$k]['max'] = max($d[$k]['max'], $te); $d[$k]['min'] = min($d[$k]['min'], $te); }
            $d[$k]['viento'] = max($d[$k]['viento'], ($x['instant']['details']['wind_speed'] ?? 0) * 3.6);
            $b = $x['next_1_hours'] ?? ($x['next_6_hours'] ?? null); if (!$b) continue;
            $d[$k]['mm'] += $b['details']['precipitation_amount'] ?? 0; $sc = (string)($b['summary']['symbol_code'] ?? ''); $d[$k]['sim'][] = $sc;
            if (strpos($sc, 'thunder') !== false) { $d[$k]['tormenta'] = true; if (!$d[$k]['t']) $d[$k]['t'] = $t; }
            if (strpos($sc, 'heavy') !== false) $d[$k]['fuerte'] = true;
        }
        $o = [];
        foreach (array_slice(array_values($d), 0, 8) as $x) {
            $cu = array_count_values($x['sim']); arsort($cu); $pr = (string)(key($cu) ?? '');
            $ico = $x['tormenta'] ? '⛈️' : ($x['mm'] >= 10 ? '🌧️' : ($x['mm'] >= 1 ? '🌦️' : (strpos($pr, 'cloudy') !== false && strpos($pr, 'partly') === false ? '☁️' : (strpos($pr, 'partly') !== false || strpos($pr, 'fair') !== false ? '⛅' : '☀️'))));
            $riesgo = ($x['tormenta'] && ($x['fuerte'] || $x['mm'] >= 10)) ? 2 : (($x['tormenta'] || $x['mm'] >= 20 || $x['viento'] >= 55) ? 1 : 0);
            $o[] = ['f' => $x['f'], 'max' => (int)round($x['max']), 'min' => (int)round($x['min']), 'mm' => round($x['mm'], 1), 'viento' => (int)round($x['viento']), 'tormenta' => $x['tormenta'], 'riesgo' => $riesgo, 't' => $x['t'], 'ico' => $ico];
        }
        return $o;
    });
    $br = $c['pais'] === 'br'; $en = in_array($c['pais'], ['au', 'us', 'ca', 'za', 'gb', 'ie', 'zm', 'zw', 'mw'], true);
    $not = $cache("not_$s", 1800, function () use ($c, $br, $en, $bajar) {
        $q = '"' . $c['nombre'] . '" ' . ($en ? '(storm OR hail OR flood)' : ($br ? '(temporal OR granizo OR tempestade OR vendaval)' : '(temporal OR granizo OR tormenta)'));
        $loc = $en ? (['au' => '&hl=en-AU&gl=AU&ceid=AU:en', 'ca' => '&hl=en-CA&gl=CA&ceid=CA:en', 'za' => '&hl=en-ZA&gl=ZA&ceid=ZA:en', 'gb' => '&hl=en-GB&gl=GB&ceid=GB:en', 'ie' => '&hl=en-IE&gl=IE&ceid=IE:en'][$c['pais']] ?? '&hl=en-US&gl=US&ceid=US:en') : ($br ? '&hl=pt-BR&gl=BR&ceid=BR:pt-419' : '&hl=es-419&gl=AR&ceid=AR:es-419');
        $r = $bajar('https://news.google.com/rss/search?q=' . rawurlencode($q . ' when:14d') . $loc, SALA_UA_RSS);
        if (!$r) return null; $x = @simplexml_load_string($r); if (!$x) return null; $o = [];
        foreach ($x->channel->item as $it) { $o[] = ['t' => strtotime((string)$it->pubDate) ?: 0, 'tit' => mb_substr((string)$it->title, 0, 180), 'url' => (string)$it->link, 'medio' => (string)$it->source]; if (count($o) >= 40) break; }
        usort($o, fn($a, $b) => $b['t'] <=> $a['t']); return array_slice($o, 0, 12);
    });
    $hist = []; $hd = is_dir("$raiz/vivo/historial/$s") ? "$raiz/vivo/historial/$s" : "$raiz/historial/$s";
    $fs = glob("$hd/*.json") ?: []; rsort($fs);
    foreach (array_slice($fs, 0, 60) as $f) { $h = json_decode(@file_get_contents($f) ?: '', true) ?: []; $av = [];
        foreach ((array)($h['avisos'] ?? []) as $id => $a) $av[] = is_array($a) ? ['t' => $a['titulo_es'] ?? ($a['titulo_pt'] ?? ($a['titulo'] ?? (string)$id)), 'n' => $a['nivel'] ?? ''] : ['t' => (string)$a, 'n' => ''];
        if ($av) $hist[] = ['f' => basename($f, '.json'), 'av' => $av]; if (count($hist) >= 14) break; }
    $vec = []; $R = 6371;
    foreach (leer('vecinos.json') as $x) { if (!is_array($x) || ($x['t'] ?? 0) < time() - 72 * 3600) continue;
        $d1 = deg2rad($x['lat'] - $c['lat']); $d2 = deg2rad($x['lon'] - $c['lon']); $h = sin($d1 / 2) ** 2 + cos(deg2rad($c['lat'])) * cos(deg2rad($x['lat'])) * sin($d2 / 2) ** 2; $km = 2 * $R * asin(min(1, sqrt($h)));
        if ($km <= 80) $vec[] = ['t' => (int)$x['t'], 'tipo' => $x['tipo'] ?? '', 'tx' => mb_substr((string)($x['tx'] ?? ''), 0, 160), 'km' => round($km), 'lat' => $x['lat'], 'lon' => $x['lon'], 'conf' => count($x['c'] ?? []),
            'media' => empty($x['m']) ? null : ['id' => $x['id'], 'video' => (bool)preg_match('/\.(mp4|webm|mov)$/', $x['m'])]]; }
    usort($vec, fn($a, $b) => $b['t'] <=> $a['t']);
    salir(['ok' => true, 'slug' => $s, 'dias' => $dias ?: [], 'noticias' => $not ?: [], 'historial' => $hist, 'vecinos' => $vec]);
}
if ($acao === 'smtp') {   // contraseña del buzón contato@avisosul.com (la escribe Deik; nunca se devuelve)
    $pw = (string)($e['pass'] ?? '');
    if ($pw !== '') { if (strlen($pw) > 200) salir(['ok' => false], 400); escribir('smtp.json', ['pass' => $pw]); }
    $ok = enviar_mail($admin, 'Prueba de envío · Aviso Sul', "Si ves este mail en la bandeja de entrada (no en spam), el envío por contato@avisosul.com funciona.\n\nhttps://avisosul.com");
    salir(['ok' => $ok]);
}
if ($acao === 'brevo') {   // envío por Brevo (300 por día gratis). {usuario, clave} guarda y prueba; {pausa:bool}; {borrar:1}. La clave nunca se devuelve.
    $b = leer('brevo.json'); $msg = '';
    if (!empty($e['borrar'])) { $b = []; escribir('brevo.json', $b); $msg = 'Brevo borrado: los mails vuelven a salir por Hostinger.'; }
    if (isset($e['pausa'])) { $b['pausa'] = (bool)$e['pausa']; escribir('brevo.json', $b); }
    if (array_key_exists('masivos_hasta', $e)) {   // {masivos_hasta:'AAAA-MM-DD'} frena los mails de venta hasta ese día (UTC); '' o null lo saca
        $mh = trim((string)($e['masivos_hasta'] ?? ''));
        if ($mh !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $mh)) salir(['ok' => false, 'error' => 'masivos_hasta: AAAA-MM-DD']);
        if ($mh === '') unset($b['masivos_hasta']); else $b['masivos_hasta'] = $mh;
        escribir('brevo.json', $b);
    }
    $u = trim((string)($e['usuario'] ?? '')); $k = trim((string)($e['clave'] ?? ''));
    if ($u !== '' || $k !== '') {
        if ($u === '' || strlen($u) > 200 || strlen($k) > 300) salir(['ok' => false, 'error' => 'Falta el usuario (login SMTP) de Brevo.']);
        if ($k === '') $k = (string)($b['clave'] ?? ''); if ($k === '') salir(['ok' => false, 'error' => 'Falta la clave SMTP de Brevo.']);
        $id = bin2hex(random_bytes(8)) . '@avisosul.com';
        $m = "From: Aviso Sul <contato@avisosul.com>\r\nTo: <$admin>\r\nSubject: Prueba de Brevo - Aviso Sul\r\nDate: " . date('r') . "\r\nMessage-ID: <$id>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nSi ves este mail en la bandeja de entrada, los mails de Aviso Sul ya pueden salir por Brevo.\r\n";
        if (!smtp_mandar('smtp-relay.brevo.com', $u, $k, 'contato@avisosul.com', $admin, $m)) salir(['ok' => false, 'error' => 'Brevo no aceptó el usuario y la clave, o el remitente contato@avisosul.com todavía no está verificado en Brevo.']);
        $b = ['usuario' => $u, 'clave' => $k, 'desde' => time(), 'pausa' => false]; escribir('brevo.json', $b);
        $msg = 'Guardado. Te mandé un mail de prueba por Brevo.';
    }
    $uso = leer('brevo_uso.json');
    salir(['ok' => true, 'cargado' => !empty($b['clave']), 'usuario' => $b['usuario'] ?? '', 'pausa' => !empty($b['pausa']), 'masivos_hasta' => $b['masivos_hasta'] ?? null, 'desde' => $b['desde'] ?? null, 'msg' => $msg,
        'hoy' => ($uso['dia'] ?? '') === gmdate('Y-m-d') ? (int)$uso['n'] : 0, 'fallos_hoy' => ($uso['dia'] ?? '') === gmdate('Y-m-d') ? (int)($uso['fallos'] ?? 0) : 0, 'tope' => brevo_topes()[0], 'mes' => ($uso['mes'] ?? '') === brevo_ciclo() ? (int)($uso['nm'] ?? 0) : 0, 'tope_mes' => brevo_topes()[1]]);
}
if ($acao === 'asistente') {   // asistente con IA: clave de la API de Anthropic (la pega Deik; nunca se devuelve), encendido y topes. Devuelve el uso.
    require_once __DIR__ . '/asistente.php';
    $c = as_cfg(); $msg = '';
    $k = trim((string)($e['api_key'] ?? ''));
    if ($k !== '') {
        if (!preg_match('/^sk-ant-[A-Za-z0-9_-]{20,200}$/', $k)) salir(['ok' => false, 'error' => 'formato_clave'], 400);
        $ch = curl_init('https://api.anthropic.com/v1/models/' . AS_MODELO);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['x-api-key: ' . $k, 'anthropic-version: 2026-10-21']]);
        curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code === 401 || $code === 403) salir(['ok' => false, 'error' => 'clave_invalida'], 400);
        if ($code !== 200) salir(['ok' => false, 'error' => 'anthropic_' . $code], 400);
        $c['api_key'] = $k; $c['desde'] = time(); $msg = 'Clave válida y guardada.';
    }
    if (!empty($e['borrar'])) { unset($c['api_key']); $c['activo'] = false; $msg = 'Clave borrada del servidor.'; }
    if (isset($e['activo'])) $c['activo'] = (bool)$e['activo'] && !empty($c['api_key']);
    if (isset($e['tope_usuario'])) $c['tope_usuario'] = max(1, min(100, (int)$e['tope_usuario']));
    if (isset($e['tope_dia'])) $c['tope_dia'] = max(1, min(20000, (int)$e['tope_dia']));
    if (isset($e['api_key']) || isset($e['activo']) || isset($e['borrar']) || isset($e['tope_usuario'])) escribir('anthropic.json', $c);
    $resp = null;
    $pq = trim((string)($e['probar'] ?? ''));
    if ($pq !== '' && !empty($c['api_key'])) {   // pregunta de prueba de Deik: no cuenta en su tope, sí en el costo
        [$txt, $err, $uso] = as_preguntar($c, mb_substr($pq, 0, 500), preg_replace('/[^a-z0-9]/', '', (string)($e['c'] ?? 'portoalegre')), in_array($e['lang'] ?? '', ['es', 'pt', 'en'], true) ? $e['lang'] : 'es', '', []);
        as_registrar(null, $uso, $err && $err !== 'refusal' ? $err : null);
        $resp = $txt ?? ('Sin respuesta (' . $err . ').');
    }
    $u = leer('asistente_uso.json'); $dias = $u['dias'] ?? []; $hoy = as_hoy(); $mes = substr($hoy, 0, 7);
    $usd = fn($x) => round(($x['in'] ?? 0) / 1e6 * AS_USD_IN + ($x['out'] ?? 0) / 1e6 * AS_USD_OUT, 4);
    $m = ['n' => 0, 'usd' => 0.0]; foreach ($dias as $f => $x) if (substr($f, 0, 7) === $mes) { $m['n'] += $x['n'] ?? 0; $m['usd'] += $usd($x); }
    $h = $dias[$hoy] ?? [];
    salir(['ok' => true, 'msg' => $msg, 'respuesta' => $resp, 'clave' => cola($c['api_key'] ?? ''), 'desde' => $c['desde'] ?? null, 'activo' => as_activo($c),
        'tope_usuario' => as_tope_usuario($c), 'tope_dia' => as_tope_dia($c), 'modelo' => AS_MODELO,
        'hoy' => ['n' => $h['n'] ?? 0, 'usuarios' => count($h['u'] ?? []), 'usd' => $usd($h), 'err' => $h['err'] ?? 0],
        'mes' => ['n' => $m['n'], 'usd' => round($m['usd'], 3)], 'ultimo_error' => $u['ultimo_error'] ?? null]);
}
if ($acao === 'pixel') {
    $px = preg_replace('/\D/', '', (string)($e['pixel'] ?? ''));
    if ($px !== '' && (strlen($px) < 10 || strlen($px) > 20)) salir(['ok' => false, 'error' => 'formato_pixel'], 400);
    $m = leer('meta.json'); $m['pixel'] = $px ?: null; escribir('meta.json', $m);
    salir(['ok' => true]);
}
if ($acao === 'capi') {   // token de la API de conversiones: lo pega Deik; vacío = conservar. Después manda un evento de prueba.
    $tk = trim((string)($e['token_capi'] ?? '')); $tc = preg_replace('/[^A-Za-z0-9]/', '', (string)($e['test_code'] ?? ''));
    if (strlen($tk) > 600) salir(['ok' => false], 400);
    $m = leer('meta.json'); if ($tk !== '') $m['capi_token'] = $tk; escribir('meta.json', $m);
    if (empty($m['pixel'])) salir(['ok' => false, 'error' => 'sin_pixel']);
    if (empty($m['capi_token']) && empty(leer('meta_ads.json')['token'])) salir(['ok' => false, 'error' => 'sin_token']);
    require_once __DIR__ . '/capi.php';
    [$ok, $det] = capi_enviar(capi_armar('ViewContent', 'prueba-' . bin2hex(random_bytes(6)), 'https://avisosul.com/admin/', ['content_name' => 'Prueba desde admin']), $tc ?: null);
    salir(['ok' => $ok, 'detalle' => $det, 'prueba' => $tc !== '']);
}
if ($acao === 'metaads_probar') {   // comprueba el token contra Meta sin cambiar nada
    require_once __DIR__ . '/anuncios_auto.php'; $c = ma_cfg();
    if (!$c['token']) salir(['ok' => false, 'error' => 'sin_token']);
    try { $me = graph($c, 'GET', 'me', ['fields' => 'id,name']); $ok = ['ok' => true, 'quien' => $me['name'] ?? $me['id'] ?? '']; if ($c['paises']['br']['adset']) { $as = graph($c, 'GET', $c['paises']['br']['adset'], ['fields' => 'name,status,effective_status']); $ok['adset_br'] = ($as['name'] ?? '') . ' · ' . ($as['effective_status'] ?? $as['status'] ?? ''); } salir($ok); }
    catch (Exception $x) { salir(['ok' => false, 'error' => 'meta', 'detalle' => $x->getMessage()]); }
}
if ($acao === 'metaads' || $acao === 'metaads_ver') {   // anuncios que se prenden con temporal (api/anuncios_auto.php)
    require_once __DIR__ . '/anuncios_auto.php';
    $c = ma_cfg();
    if ($acao === 'metaads') {
        $tk = trim((string)($e['token_meta'] ?? '')); if ($tk !== '') { if (strlen($tk) > 600 || preg_match('/\s/', $tk)) salir(['ok' => false, 'error' => 'formato_token'], 400); $c['token'] = $tk; }
        foreach (['br', 'ar'] as $p) { $v = preg_replace('/\D/', '', (string)($e['adset_' . $p] ?? '')); if ($v !== '' || isset($e['adset_' . $p])) $c['paises'][$p]['adset'] = $v; }
        if (isset($e['hasta']) && preg_match('/^\d{4}-\d\d-\d\d$/', $e['hasta'])) $c['hasta'] = $e['hasta'];
        if ((int)($e['radio_km'] ?? 0) > 0) $c['radio_km'] = max(10, min(80, (int)$e['radio_km']));
        $c['prueba'] = !empty($e['prueba']);
        ma_guardar($c);
        if ($c['token'] && !$c['prueba']) { try { graph($c, 'GET', 'me', ['fields' => 'id,name']); } catch (Exception $x) { salir(['ok' => false, 'error' => 'meta', 'detalle' => $x->getMessage()]); } }
    }
    $log = leer('meta_ads_log.json');
    salir(['ok' => true, 'token' => cola($c['token']), 'adset_br' => $c['paises']['br']['adset'], 'adset_ar' => $c['paises']['ar']['adset'],
        'hasta' => $c['hasta'], 'radio_km' => $c['radio_km'], 'prueba' => $c['prueba'], 'modo' => $c['modo'] ?? 'rayos', 'plan' => plan($c),
        'rayos' => (($c['modo'] ?? 'rayos') === 'rayos') ? rayos_plan($c) : null, 'log' => array_slice($log, -15)]);
}
if ($acao === 'regalar') {   // Premium de regalo (testers, socios): email + días; 0 días = quitar
    $em = strtolower(trim((string)($e['email'] ?? ''))); $dias = (int)($e['dias'] ?? 365);
    if (!filter_var($em, FILTER_VALIDATE_EMAIL) || $dias < 0 || $dias > 3650) salir(['ok' => false, 'error' => 'datos'], 400);
    $p = leer('premium.json');
    if ($dias === 0) { if (($p[$em]['estado'] ?? '') === 'regalo') unset($p[$em]); }
    else { $base = max(time(), (int)($p[$em]['hasta'] ?? 0)); $p[$em] = ['hasta' => $base + $dias * 86400, 'plan' => $p[$em]['plan'] ?? 'anual', 'estado' => $p[$em]['estado'] ?? 'regalo', 'regalo' => trim(mb_substr((string)($e['nota'] ?? ''), 0, 80))]; }
    escribir('premium.json', $p);
    salir(['ok' => true, 'email' => $em, 'hasta' => $p[$em]['hasta'] ?? null]);
}
if ($acao === 'mp_cuotas') {   // cuántas cuotas sin interés ofrece Mercado Pago (las activa Deik en su cuenta); 0 = no mostrar
    $n = (int)($e['cuotas'] ?? 0); if ($n < 0 || $n > 12) salir(['ok' => false, 'error' => 'cuotas'], 400);
    $c = leer('mercadopago.json'); $c['cuotas_sin_interes'] = $n; escribir('mercadopago.json', $c);
    salir(['ok' => true, 'cuotas' => $n]);
}
if ($acao === 'mp_prueba') {   // días gratis del anual en Argentina (suscripción con tarjeta de Mercado Pago); 0 = apagado, el anual vuelve a ser pago único
    $n = (int)($e['dias'] ?? -1);
    if ($n >= 0) { if ($n > 30) salir(['ok' => false, 'error' => 'dias'], 400); $c = leer('mercadopago.json'); $c['prueba_dias'] = $n; escribir('mercadopago.json', $c); }
    salir(['ok' => true, 'dias' => (int)(leer('mercadopago.json')['prueba_dias'] ?? 0)]);
}
if ($acao === 'oferta_mail') {   // oferta del anual AR por mail: {config:{activa,precio,hasta:'2026-12-12T23:59:59-03:00',dia:'2026-12-09'}} la guarda; sin config, muestra cuántos y los textos
    require_once __DIR__ . '/mail_premium.php';
    if (isset($e['config'])) {
        $c = oferta_cfg(); $n = (array)$e['config'];
        if (isset($n['activa'])) $c['activa'] = (bool)$n['activa'];
        if (isset($n['precio'])) $c['precio'] = max(1000, (float)$n['precio']);
        if (isset($n['hasta'])) $c['hasta'] = (int)strtotime((string)$n['hasta']);
        if (isset($n['dia'])) $c['dia'] = preg_replace('/[^0-9-]/', '', (string)$n['dia']);
        escribir('oferta_mail.json', $c); oferta_codigo('x@x.com');   // crea la clave si falta
        $c = oferta_cfg(); unset($c['clave']); salir(['ok' => true, 'oferta' => $c]);
    }
    $c = oferta_cfg(); unset($c['clave']); $ar = array_keys(array_filter(mp_destinos(), fn($pa) => $pa === 'ar'));
    salir(['ok' => true, 'oferta' => $c, 'activa' => (bool)mo_activa(), 'corto' => count(mo_destinos()), 'novedades_ar' => count($ar),
           'texto_corto' => mo_activa() ? mo_texto('ejemplo@correo.com') : null, 'texto_novedades' => mo_activa() ? mp_texto('ejemplo@correo.com', 'ar') : null]);
}
if ($acao === 'mail_abandono') {   // "plan tormenta próxima": quién recibiría qué ahora, enviados y textos de ejemplo (no manda nada)
    require_once __DIR__ . '/mail_abandono.php';
    if (!empty($e['datos'])) salir(ab_datos_correr(!empty($e['enviar'])));   // {datos:true}: los que dejaron sus datos en Hotmart, sin esperar 7 días; {datos:true,enviar:true} manda (Deik 13/12)
    salir(ab_vista());
}
if ($acao === 'mail_retener') {   // mail a los que están en la prueba gratis, 2 días antes del cobro: {} quién está en prueba y su texto; {enviar:true} manda ahora a los que están en la ventana (Deik 14/12)
    require_once __DIR__ . '/mail_retener.php';
    salir(!empty($e['enviar']) ? rt_correr(true) : rt_vista());
}
if ($acao === 'push_oferta') {   // push de oferta Premium a quienes vieron Premium en los últimos días: {} vista; {enviar:true} manda una vez por dispositivo (22/12, OK de Deik)
    require_once __DIR__ . '/push_oferta.php';
    salir(push_oferta($e));
}
if ($acao === 'mail_recuperar') {   // mail a los que abrieron Mercado Pago y no pagaron: {emails:[…], enviar:false} muestra el texto; enviar:true lo manda (una vez por email)
    require_once __DIR__ . '/mail_premium.php';
    $cu = (int)(leer('mercadopago.json')['cuotas_sin_interes'] ?? 0); $dir = dir_privado();
    $ctas = json_decode(@file_get_contents("$dir/cuentas.json") ?: '{}', true) ?: []; $nvs = [];
    foreach ((json_decode(@file_get_contents("$dir/cuentas_nv.json") ?: '{}', true) ?: []) as $x) if (!empty($x['email'])) $nvs[strtolower($x['email'])] = $x;
    $texto = function ($em) use ($cu, $ctas, $nvs) {   // precio de hoy en la ciudad de la cuenta: con temporal ahí, el del relámpago
        $aj = (array)(($ctas[$em] ?? $nvs[$em] ?? [])['ajustes'] ?? []); $slug = is_string($aj['c'] ?? null) ? trim($aj['c'], "\" \t\n") : '';
        $p = precios_para($slug); $a = $p['ar']['anual'] ?? []; $m = $p['ar']['mensal'] ?? []; $rel = !empty($p['por_pais']['ar']['relampago']);
        $c = $cu > 1 ? " o en $cu cuotas sin interés de $ " . number_format(ceil(($a['precio'] ?? 0) / $cu), 0, ',', '.') : '';
        return ['Tu Premium de Alerta Sur quedó a un paso', "Hola,\nAyer empezaste a pasarte a Premium en Alerta Sur y el pago quedó sin terminar.\n\nSi querés retomarlo, el plan anual está a " . ($a['fprecio'] ?? '') . $c . ($rel ? " (oferta por el temporal en tu zona, vale mientras dure el aviso)" : '') . ": un año entero de alertas por WhatsApp, Nimbus, rayos cerca tuyo y hasta 10 lugares.\nSi preferís ir mes a mes, el mensual está a " . ($m['fprecio'] ?? '') . ".\n\nRetomar el pago: https://avisosul.com/app/?utm_source=mail&utm_medium=email&utm_campaign=recupero#premium\n\nSi tuviste algún problema con el pago, respondé este mail y te ayudamos.\n\nEquipo Alerta Sur\n\n—\nAlerta Sur · avisosul.com\nRecibís este mail porque creaste una cuenta. Para no recibir más: " . bv_link_baja($em)];
    };
    if (!empty($e['oferta']) && mo_activa()) $texto = fn($em) => mo_texto($em);   // {oferta:true}: el mail de la oferta del anual (link personal) en vez del de recupero
    $ems = array_values(array_filter(array_map(fn($x) => strtolower(trim((string)$x)), (array)($e['emails'] ?? [])), fn($x) => filter_var($x, FILTER_VALIDATE_EMAIL)));
    /* {prueba_q:'abc'} (Deik 27/12/2026, prueba anual de Esperanza): a quien terminó la prueba gratis de Mercado Pago sin que se
       pudiera cobrar (tarjeta rechazada, suscripción cancelada), un mail para volver a suscribirse con otra tarjeta. Se elige por
       las 3 primeras letras que muestra la sala (pruebas_lista), para no pasar el email entero. */
    $pq = strtolower(trim((string)($e['prueba_q'] ?? '')));
    if ($pq !== '') {
        foreach ((leer('premium.json') ?: []) as $em => $x)
            if (is_array($x) && str_starts_with(strtolower((string)$em), $pq) && ($x['fuente'] ?? '') === 'mercadopago' && !empty($x['prueba']) && (int)($x['hasta'] ?? 0) < time())
                $ems[] = strtolower((string)$em);
        $ems = array_values(array_unique($ems));
        $texto = function ($em) {   // sin precio: el de la app cambia con las campañas y el relámpago
            return ['Tu Premium de Alerta Sur: no pudimos cobrar con tu tarjeta', "Hola,\nTerminó tu semana gratis de Premium en Alerta Sur. Mercado Pago intentó cobrar el plan anual con la tarjeta que cargaste, el banco lo rechazó y la suscripción se dio de baja sola.\n\nSi querés seguir con las alertas por WhatsApp, Nimbus y los rayos cerca tuyo, podés volver a suscribirte con otra tarjeta o con dinero en tu cuenta de Mercado Pago.\n\nVolver a Premium: https://avisosul.com/app/?utm_source=mail&utm_medium=email&utm_campaign=prueba_caida#premium\n\nSi tuviste algún problema con el pago, respondé este mail y te ayudamos.\n\nEquipo Alerta Sur\n\n—\nAlerta Sur · avisosul.com\nRecibís este mail porque creaste una cuenta. Para no recibir más: " . bv_link_baja($em)];
        };
        /* {prueba_q, mensual:true} (Deik "ok", 31/12/2026): segundo mail a quien volvió a intentar el anual y el banco lo rechazó otra vez:
           el mensual (monto más chico) u otra tarjeta. Se registra aparte, así no lo frena el primero. */
        if (!empty($e['mensual'])) {
            $clave_reg = '|mensual';
            $texto = function ($em) use ($ctas, $nvs) {
                $aj = (array)(($ctas[$em] ?? $nvs[$em] ?? [])['ajustes'] ?? []); $slug = is_string($aj['c'] ?? null) ? trim($aj['c'], "\" \t\n") : '';
                $p = precios_para($slug); $m = $p['ar']['mensal'] ?? [];
                return ['Alerta Sur: otra forma de seguir con Premium', "Hola,\nVimos que volviste a intentar el plan anual de Premium y el banco rechazó otra vez la tarjeta. Gracias por insistir.\n\nDos opciones que suelen funcionar:\n• El plan mensual, a " . ($m['fprecio'] ?? '') . " por mes: es un monto más chico y muchas tarjetas lo aceptan sin problema. Lo podés pasar al anual cuando quieras.\n• Otra tarjeta, o dinero en tu cuenta de Mercado Pago.\n\nSeguir con Premium: https://avisosul.com/app/?utm_source=mail&utm_medium=email&utm_campaign=prueba_mensual#premium\n\nSi querés, respondé este mail y te ayudamos con el pago.\n\nEquipo Alerta Sur\n\n—\nAlerta Sur · avisosul.com\nRecibís este mail porque creaste una cuenta. Para no recibir más: " . bv_link_baja($em)];
            };
        }
    }
    if (empty($e['enviar'])) {   // vista: el texto de cada destino (sin mostrar el email entero)
        $vs = array_map(fn($em) => ['quien' => substr($em, 0, 3) . '…', 'texto' => $texto($em)[1]], $ems ?: ['ejemplo@correo.com']);
        salir(['ok' => true, 'asunto' => $texto($ems[0] ?? 'ejemplo@correo.com')[0], 'textos' => $vs, 'n' => count($ems)]);
    }
    $reg = leer('mail_recuperar.json'); $out = [];
    foreach (array_slice($ems, 0, 20) as $em) {
        $kr = $em . ($clave_reg ?? '');
        if (!empty($reg[$kr]['ok']) || bv_premium($em)) { $out[] = 'ya'; continue; }
        [$as, $tx] = $texto($em); $r = (bool)enviar_mail($em, $as, $tx, 'Alerta Sur'); $reg[$kr] = ['t' => time(), 'ok' => $r]; $out[] = $r ? 'ok' : 'fallo';
    }
    escribir('mail_recuperar.json', $reg);
    salir(['ok' => true, 'resultado' => $out]);
}
if ($acao === 'mail_tarjeta') {   // Hotmart no pudo cobrar (PURCHASE_DELAYED, estado 'atrasada' en premium.json, últimos 5 días): mail corto con un botón para actualizar la tarjeta.
    // {} muestra a quién y el texto; {enviar:true} lo manda (una vez por email y por atraso). Pedido de Deik 18/12/2026 ("dale"), primer caso: prueba anual de Asunción.
    require_once __DIR__ . '/mail_retener.php';
    $reg = leer('mail_tarjeta.json'); $ahora = time(); $dest = [];
    foreach (leer('premium.json') as $em => $x) {
        $em = strtolower($em); $act = (int)($x['act'] ?? 0);
        if (($x['estado'] ?? '') !== 'atrasada' || $act < $ahora - 5 * 86400) continue;
        if ((int)($x['hasta'] ?? 0) > $ahora + 20 * 86400) continue;   // ya pagó después del atraso (Hotmart no siempre manda APPROVED; el COMPLETE extiende hasta)
        if (!empty($e['quien']) && !in_array(substr($em, 0, 3), (array)$e['quien'], true)) continue;   // {quien:['abc']}: solo esos (3 primeras letras)
        if (($reg[$em]['act'] ?? 0) === $act && !empty($reg[$em]['ok'])) continue;   // ya avisado por este atraso
        $dest[$em] = ['plan' => (string)($x['plan'] ?? ''), 'act' => $act];
    }
    $texto = function ($em, $d) {
        $pt = rt_pais($em, rt_ciudades($em)) === 'br'; $url = 'https://consumer.hotmart.com/'; $anual = stripos($d['plan'], 'anual') !== false;
        if ($pt) { $as = 'Seu Premium do Aviso Sul: não conseguimos cobrar o cartão'; $bt = 'Atualizar cartão na Hotmart';
            $tx = "Olá,\nSeu teste grátis do Premium terminou e a Hotmart não conseguiu cobrar o plano " . ($anual ? 'anual' : 'mensal') . " no cartão cadastrado. Pode ser limite, saldo, cartão vencido ou bloqueio para compras internacionais.\n\nPara continuar com os alertas no WhatsApp, o Nimbus e os raios perto de você, atualize o cartão na Hotmart (Minhas compras → Assinaturas):\n\n$bt: $url\n\nSe tiver algum problema, responda este e-mail que ajudamos.\n\nEquipe Aviso Sul\n\n—\nAviso Sul · avisosul.com\nPara não receber mais: " . bv_link_baja($em); }
        else { $as = 'Tu Premium de Alerta Sur: no pudimos cobrar la tarjeta'; $bt = 'Actualizar tarjeta en Hotmart';
            $tx = "Hola,\nTerminó tu semana gratis de Premium y Hotmart no pudo cobrar el plan " . ($anual ? 'anual' : 'mensual') . " con la tarjeta que cargaste. Puede ser el límite, el saldo, una tarjeta vencida o un bloqueo para compras internacionales.\n\nPara seguir con las alertas por WhatsApp, Nimbus y los rayos cerca tuyo, actualizá la tarjeta en Hotmart (Mis compras → Suscripciones):\n\n$bt: $url\n\nSi tenés algún problema, respondé este mail y te ayudamos.\n\nEquipo Alerta Sur\n\n—\nAlerta Sur · avisosul.com\nPara no recibir más: " . bv_link_baja($em); }
        $h = nl2br(htmlspecialchars($tx, ENT_QUOTES, 'UTF-8'));
        $boton = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0"><tr><td style="border-radius:10px;background:#1f6feb">'
               . '<a href="' . $url . '" style="display:inline-block;padding:14px 26px;font-family:Arial,Helvetica,sans-serif;font-size:17px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:10px">' . htmlspecialchars($bt, ENT_QUOTES, 'UTF-8') . ' →</a></td></tr></table>';
        $h = str_replace(htmlspecialchars("$bt: $url", ENT_QUOTES, 'UTF-8') . '<br />', $boton, $h);
        $h = '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1b2430">' . $h . '</body></html>';
        return [$as, $tx, $h, $pt ? 'Aviso Sul' : 'Alerta Sur'];
    };
    if (empty($e['enviar'])) salir(['ok' => true, 'n' => count($dest), 'destinos' => array_map(fn($em) => ['quien' => substr($em, 0, 3) . '…', 'plan' => $dest[$em]['plan'], 'asunto' => $texto($em, $dest[$em])[0], 'texto' => $texto($em, $dest[$em])[1]], array_keys($dest))]);
    $out = [];
    foreach (array_slice($dest, 0, 10, true) as $em => $d) {
        [$as, $tx, $h, $nom] = $texto($em, $d); $r = (bool)enviar_mail($em, $as, $tx, $nom, $h);
        $reg[$em] = ['t' => $ahora, 'act' => $d['act'], 'ok' => $r]; $out[] = substr($em, 0, 3) . '… ' . ($r ? 'ok' : 'fallo');
    }
    escribir('mail_tarjeta.json', $reg);
    salir(['ok' => true, 'resultado' => $out]);
}
if ($acao === 'mail_premium') {   // mail "lo nuevo de Premium" a registrados: {} cuenta por idioma; {vista:'br'|'ar'|'py'|'en'} texto; {activar:true|false} prende o apaga el envío por la tarea programada
    require_once __DIR__ . '/mail_premium.php';
    if (isset($e['activar'])) con_archivo('mail_premium.json', function ($d) use ($e) { $d['activa'] = !empty($e['activar']); return [$d, true]; });
    if (isset($e['pausa'])) con_archivo('mail_premium.json', function ($d) use ($e) { $d['pausa'] = []; foreach ((array)$e['pausa'] as $pa => $hasta) if (preg_match('/^[a-z]{2}$/', (string)$pa) && strtotime((string)$hasta)) $d['pausa'][$pa] = strtotime((string)$hasta); return [$d, true]; });   // {pausa:{br:'2026-12-12T12:00:00-03:00'}}
    if (!empty($e['vista'])) { [$as, $tx] = mp_texto('ejemplo@correo.com', (string)$e['vista']); salir(['ok' => true, 'asunto' => $as, 'texto' => $tx]); }
    salir(mp_correr(false, 0));
}
if ($acao === 'mail_stats') {   // aperturas y clics de los mails masivos con seguimiento (desde el 10/12/2026), por campaña
    salir(['ok' => true, 'campanas' => ms_resumen(), 'nota' => 'Las aperturas cuentan de más (Apple Mail precarga las imágenes) o de menos (Gmail a veces las bloquea); los clics son el dato firme.']);
}
if ($acao === 'alertas_registro') {   // cuántos push, mails y WhatsApp salieron por cada alerta (últimos 7 días), más nuevos primero (15/12/2026)
    $r = leer('alertas_registro.json'); $l = [];
    foreach ($r as $id => $x) $l[] = ['id' => $id] + $x;
    usort($l, fn($a, $b) => ($b['desde'] ?? 0) <=> ($a['desde'] ?? 0));
    $cola = leer('alertas_cola.json'); [$ra, $ram] = mail_reserva_alertas();
    salir(['ok' => true, 'lista' => array_slice($l, 0, 200), 'mails_en_espera' => (int)($cola['n'] ?? 0),
           'reserva_alertas_dia' => $ra, 'reserva_alertas_mes' => $ram,
           'nota' => 'seguidores = suscripciones push que siguen esa ciudad; cuentas = cuentas con esa ciudad; wa_candidatos = Premium con WhatsApp en la zona.']);
}
if ($acao === 'granizo_aciertos') {   // "¿Cayó granizo?": aciertos y falsas alarmas por ciudad (api/cayo.php, 24/12/2026); {dias:n}
    require_once __DIR__ . '/cayo.php';
    $l = []; foreach (cayo_leer() as $id => $x) { unset($x['v']); $l[] = ['id' => $id, 'resultado' => cayo_veredicto($x)] + $x; }
    usort($l, fn($a, $b) => $b['desde'] <=> $a['desde']);
    salir(['ok' => true] + cayo_resumen(max(1, min(CAYO_DIAS, (int)($e['dias'] ?? CAYO_DIAS)))) + ['lista' => array_slice($l, 0, 200),
           'nota' => 'granizo = avisos que decían granizo; fuerte = avisos de tormenta fuerte; fuerte_con_granizo = cayó y no lo dijimos. Un reporte de vecinos cuenta como sí.']);
}
if ($acao === 'mail_7dias') {   // mail único "7 dias grátis" a cuentas de Brasil: {enviar:false} cuenta, {enviar:true,max} manda tanda
    require_once __DIR__ . '/mail_7dias.php';
    salir(m7_correr(!empty($e['enviar']), (int)($e['max'] ?? 25)));
}
if ($acao === 'hotmart_usd') {   // enlaces de Hotmart en dólares para los países que esperan a Paddle (UY, PY, BO, Hail Ahead…): {links:{mensal,temporada,anual}}; vacío = quitar. Cuando Paddle cobra en 'us', Paddle tiene prioridad. {en:true}: ofertas en inglés solo para Hail Ahead (checkout_usd_en)
    $hm = leer('hotmart.json'); $ln = (array)($e['links'] ?? []); $out = []; $clave = !empty($e['en']) ? 'checkout_usd_en' : 'checkout_usd';
    foreach (['mensal', 'temporada', 'anual'] as $p) {
        $u = trim((string)($ln[$p] ?? ''));
        if ($u === '') continue;
        if (!preg_match('#^https://pay\.hotmart\.com/[A-Za-z0-9]+\?off=([a-z0-9]+)$#', $u, $m)) salir(['ok' => false, 'error' => 'link_' . $p], 400);
        $out[$p] = $u; $base = null;
        foreach (($hm['planes'] ?? []) as $x) if (($x['plan'] ?? '') === $p) { $base = $x; break; }
        if (!$base) $base = ['plan' => $p] + ($p === 'temporada' ? ['hasta' => '03-31'] : ['dias' => $p === 'anual' ? 365 : 31]);
        $hm['planes'][$m[1]] = $base;   // el webhook reconoce la oferta
    }
    if (count($out) === 3) $hm[$clave] = $out; elseif (!$out) unset($hm[$clave]); else salir(['ok' => false, 'error' => 'faltan_planes'], 400);
    escribir('hotmart.json', $hm);
    salir(['ok' => true, $clave => $hm[$clave] ?? null]);
}
if ($acao === 'hotmart_tormenta') {   // precio de tormenta en dólares (Deik, 14/12/2026): mensual barato por Hotmart solo mientras hay tormenta en la ciudad.
    // {link:'https://pay.hotmart.com/…?off=…', precio:1.99, paises:['py','uy','bo']}; {activa:false} = apagar; sin datos = ver
    $hm = leer('hotmart.json'); $t = (array)($hm['tormenta_usd'] ?? []);
    if (array_key_exists('activa', $e)) $t['activa'] = !empty($e['activa']);
    if (!empty($e['link'])) {
        $u = trim((string)$e['link']);
        if (!preg_match('#^https://pay\.hotmart\.com/[A-Za-z0-9]+\?off=([a-z0-9]+)$#', $u, $m)) salir(['ok' => false, 'error' => 'link'], 400);
        $t['link'] = $u; $t['activa'] = $t['activa'] ?? true;
        $base = null; foreach (($hm['planes'] ?? []) as $x) if (($x['plan'] ?? '') === 'mensal') { $base = $x; break; }
        $hm['planes'][$m[1]] = $base ?: ['plan' => 'mensal', 'dias' => 31];   // el webhook reconoce la oferta
    }
    if (isset($e['precio'])) $t['precio'] = max(0.99, round((float)$e['precio'], 2));
    if (isset($e['paises'])) $t['paises'] = array_values(array_filter(array_map(fn($p) => preg_replace('/[^a-z]/', '', strtolower((string)$p)), (array)$e['paises'])));
    if (array_key_exists('activa', $e) || !empty($e['link']) || isset($e['precio']) || isset($e['paises'])) { $hm['tormenta_usd'] = $t; escribir('hotmart.json', $hm); }
    salir(['ok' => true, 'tormenta_usd' => $t]);
}
if ($acao === 'ventas_nuevas') {   // compras pagadas que todavía no se avisaron a Deik, con ciudad y origen de la cuenta; {marcar:true} las da por avisadas
    $dir = dir_privado(); $av = leer('ventas_avisadas.json'); $nuevas = [];
    $cu = json_decode(@file_get_contents("$dir/cuentas.json") ?: '{}', true) ?: []; $nv = [];
    foreach ((json_decode(@file_get_contents("$dir/cuentas_nv.json") ?: '{}', true) ?: []) as $x) if (!empty($x['email'])) $nv[strtolower($x['email'])] = $x;
    $ciu = []; foreach ((json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) ?: []) as $c) $ciu[$c['slug']] = $c;
    foreach (leer('premium.json') as $em => $x) {
        if (in_array($x['estado'] ?? '', ['regalo', 'revision'], true) || empty($x['tx'])) continue;
        $clave = $em . '|' . end($x['tx']); if (isset($av[$clave])) continue;
        $c = $cu[$em] ?? $nv[$em] ?? []; $aj = (array)($c['ajustes'] ?? []); $slug = is_string($aj['c'] ?? null) ? trim($aj['c'], "\" \t\n") : '';
        $nuevas[] = ['clave' => $clave, 'email' => $em, 'plan' => $x['plan'] ?? '', 'fuente' => $x['fuente'] ?? 'hotmart', 'estado' => $x['estado'] ?? '', 'prueba' => $x['prueba'] ?? null,
            'hasta' => $x['hasta'] ?? 0, 'ciudad' => $slug, 'ciudad_nombre' => $ciu[$slug]['nombre'] ?? ($ciu[$slug]['n'] ?? ''), 'pais' => $ciu[$slug]['pais'] ?? '',
            'creado' => $c['creado'] ?? ($c['t'] ?? null), 'origen' => $c['origen'] ?? null];
    }
    if (!empty($e['marcar'])) { foreach ($nuevas as $n) $av[$n['clave']] = time(); escribir('ventas_avisadas.json', $av); }
    salir(['ok' => true, 'nuevas' => $nuevas]);
}
if ($acao === 'regalos') {
    $o = []; foreach (leer('premium.json') as $em => $x) if (($x['estado'] ?? '') === 'regalo' || ($x['estado'] ?? '') === 'revision') $o[] = ['email' => $em, 'hasta' => $x['hasta'] ?? 0, 'nota' => $x['regalo'] ?? ($x['estado'] ?? '')];
    salir(['ok' => true, 'lista' => $o]);
}
if ($acao === 'revisor') {   // cuenta para que Google revise la app: email fijo, código fijo de 6 dígitos y Premium por 1 año
    $r = ['email' => 'revisao@avisosul.com', 'codigo' => (string)random_int(100000, 999999), 'creado' => time()];
    escribir('revisor.json', $r);
    $p = leer('premium.json'); $p[$r['email']] = ['hasta' => time() + 365 * 86400, 'plan' => 'anual', 'estado' => 'revision'];
    escribir('premium.json', $p);
    salir(['ok' => true, 'email' => $r['email'], 'codigo' => $r['codigo']]);
}
if ($acao === 'google') {
    $cid = trim((string)($e['client_id'] ?? ''));
    if (!preg_match('/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', $cid)) salir(['ok' => false, 'error' => 'formato_google'], 400);
    $g = leer('google.json'); $g['client_id'] = $cid; escribir('google.json', $g);
    salir(['ok' => true]);
}
salir(['ok' => false, 'error' => 'acao'], 400);
