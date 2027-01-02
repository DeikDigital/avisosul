<?php
/* Aviso Sul — inscripcion a alertas por WhatsApp (Premium).
   POST {acao:'inscrever', tel, lat, lon, cidade, lang}  -> queda pendiente con un codigo; se activa cuando la persona
        manda "ATIVAR <codigo>" a nuestro numero (eso prueba que el numero es suyo y da el permiso de WhatsApp).
   POST {acao:'cancelar', tel, codigo}                   -> se borra la inscripcion.
   GET  ?tel=&codigo=                                    -> estado de la inscripcion.
   Los numeros se guardan fuera de public_html y solo se usan para estos avisos. */
require __DIR__ . '/_comun.php';

function config_wa() {
    $f = dir_privado() . '/whatsapp.json';
    $c = file_exists($f) ? json_decode(file_get_contents($f), true) : null;
    return is_array($c) ? $c : [];
}
function tel_ok($t, $pais = '') {
    $t = ltrim(preg_replace('/\D+/', '', (string)$t), '0');
    if ($pais === 'ar' || (strpos($t, '54') === 0 && strlen($t) >= 12)) {   // Argentina: formato de WhatsApp 54 9 + área + número
        if (strpos($t, '54') === 0) $t = substr($t, 2);
        $t = ltrim($t, '0'); if (strpos($t, '9') === 0 && strlen($t) === 11) $t = substr($t, 1);
        if (preg_match('/^(\d{2,4})15(\d{6,8})$/', $t, $m) && strlen($m[1] . $m[2]) === 10) $t = $m[1] . $m[2];   // quita el 15 del celular
        return strlen($t) === 10 ? '549' . $t : null;
    }
    // EE.UU. y Canadá (+1, 10 cifras) y Sudáfrica (+27, 9 cifras): solo cuando la ciudad es de ahí, porque un
    // celular brasileño de São Paulo (11…) se confundiría con un +1 (14/12)
    if ($pais === 'us' || $pais === 'ca') { if (strlen($t) === 11 && $t[0] === '1') $t = substr($t, 1); return preg_match('/^[2-9]\d{9}$/', $t) ? '1' . $t : null; }
    if ($pais === 'za') { if (strlen($t) === 11 && strpos($t, '27') === 0) $t = substr($t, 2); return preg_match('/^[6-8]\d{8}$/', $t) ? '27' . $t : null; }
    if ($pais === 'gb') { if (strlen($t) === 12 && strpos($t, '44') === 0) $t = substr($t, 2); $t = ltrim($t, '0'); return preg_match('/^7\d{9}$/', $t) ? '44' . $t : null; }   // celulares 07…
    if ($pais === 'ie') { if (strlen($t) === 12 && strpos($t, '353') === 0) $t = substr($t, 3); $t = ltrim($t, '0'); return preg_match('/^8\d{8}$/', $t) ? '353' . $t : null; }   // celulares 08…
    $cc = ['uy' => ['598', 8], 'py' => ['595', 9], 'bo' => ['591', 8], 'cl' => ['56', 9], 'pe' => ['51', 9], 'ec' => ['593', 9], 'mz' => ['258', 9], 'ao' => ['244', 9]];   // Uruguay, Paraguay y Bolivia: codigo de pais + celular
    foreach ($cc as $pp => [$c, $n]) {
        if (strpos($t, $c) === 0 && strlen($t) === strlen($c) + $n) return $t;
        if ($pais === $pp) return strlen($t) === $n ? $c . $t : null;
    }
    if (strlen($t) === 10 || strlen($t) === 11) $t = '55' . $t;          // numero brasileno sin el 55
    return (strlen($t) >= 12 && strlen($t) <= 15) ? $t : null;
}
/* Solo Premium: cada mensaje de WhatsApp tiene costo. La cuenta tiene que estar verificada y con Premium vigente. */
function email_premium($tok) {
    $h = hash('sha256', (string)$tok); $em = null;
    $f = dir_privado() . '/cuentas.json'; $d = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    foreach ($d as $k => $c) if (isset($c['ses'][$h])) { $em = $k; break; }
    if (!$em) return null;
    $p = json_decode(@file_get_contents(dir_privado() . '/premium.json') ?: '{}', true) ?: [];
    return (int)($p[$em]['hasta'] ?? 0) > time() ? $em : null;
}
/* Premium gratis por tiempo limitado (Uruguay, Paraguay y Bolivia, hasta que Paddle cobre): con cuenta verificada se
   puede anotar, pero recibe solo alertas naranja y roja (decision de Deik, 7/12). Devuelve el email o null. */
function email_cuenta($tok) {
    $h = hash('sha256', (string)$tok);
    $f = dir_privado() . '/cuentas.json'; $d = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    foreach ($d as $k => $c) if (isset($c['ses'][$h])) return $k;
    return null;
}
function pais_promo($cidade) {
    $l = json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [];
    foreach ($l as $c) if (($c['slug'] ?? '') === $cidade) return in_array($c['pais'] ?? '', ['uy', 'py', 'bo', 'cl', 'pe', 'ec', 'mz', 'ao'], true);
    return false;
}
$cfg = config_wa();
$numero = $cfg['numero_publico'] ?? null;                               // numero de Aviso Sul, solo digitos

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $tel = tel_ok($_GET['tel'] ?? '', $_GET['pais'] ?? ''); $cod = (string)($_GET['codigo'] ?? '');
    if (!$tel) salir(['ok' => false, 'error' => 'tel']);
    $r = con_archivo('whatsapp_inscritos.json', function ($d) use ($tel, $cod) {
        $x = $d[$tel] ?? null;
        return [$d, ($x && hash_equals($x['codigo'], $cod)) ? ['ok' => true, 'estado' => $x['estado']] : ['ok' => true, 'estado' => 'nenhum']];
    });
    salir($r);
}

$e = entrada(); $acao = $e['acao'] ?? '';
$tel = tel_ok($e['tel'] ?? '', $e['pais'] ?? '');
if (!$tel) salir(['ok' => false, 'error' => 'tel'], 400);

if ($acao === 'inscrever') {
    $cidade = preg_replace('/[^a-z]/', '', (string)($e['cidade'] ?? ''));
    $email = email_premium($e['token'] ?? ''); $promo = false;
    if (!$email && pais_promo($cidade)) {
        $email = email_cuenta($e['token'] ?? ''); if (!$email) salir(['ok' => false, 'error' => 'cuenta'], 403);
        $promo = true;
    }
    if (!$email) salir(['ok' => false, 'error' => 'premium'], 403);
    $lat = round((float)($e['lat'] ?? 0), 2); $lon = round((float)($e['lon'] ?? 0), 2);
    if ($lat < -60 || $lat > 72 || $lon < -170 || $lon > 60 || (!$lat && !$lon)) salir(['ok' => false, 'error' => 'local'], 400);   // Sudamérica, África, EE.UU. y Canadá
    $lang = in_array($e['lang'] ?? '', ['es', 'pt', 'en'], true) ? $e['lang'] : 'pt';
    if ($lang === 'en' && in_array($cidade, ['montreal', 'quebec'], true)) $lang = 'fr';   // Hail Ahead en Québec: avisos en francés (como el push, PR 108)
    $vis = visitante(); $prem = json_decode(@file_get_contents(dir_privado() . '/premium.json') ?: '{}', true) ?: [];
    $r = con_archivo('whatsapp_inscritos.json', function ($d) use ($tel, $lat, $lon, $cidade, $lang, $vis, $email, $promo, $prem) {
        $n = 0; foreach ($d as $x) if (($x['vis'] ?? '') === $vis && time() - ($x['criado'] ?? 0) < 86400) $n++;
        if ($n >= 3 && !isset($d[$tel])) return [$d, ['ok' => false, 'error' => 'limite']];
        // el mismo dueño vuelve a guardar: conserva su código, preferencias y lugares. Otra cuenta con un número ajeno: código nuevo y a confirmar desde ese celular
        $x = $d[$tel] ?? null; if ($x && strtolower((string)($x['email'] ?? '')) !== strtolower($email)) $x = null;
        if (!$x && isset($d[$tel])) {   // ajeno y en uso (con Premium vigente o gratis por país): se libera mandando PARAR desde ese celular
            $o = $d[$tel]; if (($o['estado'] ?? '') === 'ativo' && (!empty($o['promo']) || (int)($prem[$o['email'] ?? '']['hasta'] ?? 0) > time())) return [$d, ['ok' => false, 'error' => 'tel_usado']];
        }
        $cod = $x ? $x['codigo'] : (string)random_int(1000, 9999);
        $d[$tel] = ['codigo' => $cod, 'estado' => ($x['estado'] ?? 'pendente'), 'lat' => $lat, 'lon' => $lon,
                    'cidade' => $cidade, 'lang' => $lang, 'criado' => $x['criado'] ?? time(), 'vis' => $vis, 'email' => $email,
                    'promo' => $promo, 'enviados' => $x['enviados'] ?? []] + ($x ?: []);
        return [$d, ['ok' => true, 'codigo' => $cod, 'estado' => $d[$tel]['estado']]];
    });
    if ($r['ok']) $r['numero'] = $numero;   // null mientras el servicio no este encendido
    salir($r, $r['ok'] ? 200 : 429);
}
if ($acao === 'prefs') {   /* nivel minimo (1-3), fenomenos y silencio de noche, elegidos en Ajustes */
    $cod = (string)($e['codigo'] ?? '');
    $fen = array_values(array_intersect((array)($e['fen'] ?? []), ['granizo', 'chuva', 'vento', 'raios']));
    $km = (int)($e['km'] ?? 5); if (!in_array($km, [5, 10, 20, 50], true)) $km = 5;
    $pr = ['nivel' => max(1, min(3, (int)($e['nivel'] ?? 2))), 'km' => $km, 'fen' => $fen ?: ['granizo', 'chuva', 'vento', 'raios'],
           'noche' => !empty($e['noche']), 'desde' => max(0, min(23, (int)($e['desde'] ?? 23))), 'hasta' => max(0, min(23, (int)($e['hasta'] ?? 7))), 'rj' => !empty($e['rj'])];   // rj: Premium silencia también los extremos
    $r = con_archivo('whatsapp_inscritos.json', function ($d) use ($tel, $cod, $pr) {
        if (!isset($d[$tel]) || !hash_equals($d[$tel]['codigo'], $cod)) return [$d, ['ok' => false, 'error' => 'tel']];
        if (!empty($d[$tel]['promo'])) $pr['nivel'] = max(2, $pr['nivel']);   // Premium gratis: solo naranja y roja
        $d[$tel]['prefs'] = $pr; return [$d, ['ok' => true]];
    });
    salir($r, $r['ok'] ? 200 : 403);
}
if ($acao === 'lugar') {   /* avisar también por otro lugar consultado (Premium): on=true lo suma, on=false lo saca */
    $cod = (string)($e['codigo'] ?? ''); $lat = round((float)($e['lat'] ?? 0), 3); $lon = round((float)($e['lon'] ?? 0), 3);
    $nome = mb_substr(strip_tags((string)($e['nome'] ?? '')), 0, 60); $on = !empty($e['on']);
    if ($lat < -60 || $lat > 72 || $lon < -170 || $lon > 60 || (!$lat && !$lon)) salir(['ok' => false, 'error' => 'local'], 400);
    $r = con_archivo('whatsapp_inscritos.json', function ($d) use ($tel, $cod, $lat, $lon, $nome, $on) {
        if (!isset($d[$tel]) || !hash_equals($d[$tel]['codigo'], $cod)) return [$d, ['ok' => false, 'error' => 'tel']];
        $k = $lat . ',' . $lon; $ex = $d[$tel]['extras'] ?? [];
        if ($on) { if (count($ex) >= 10 && !isset($ex[$k])) return [$d, ['ok' => false, 'error' => 'limite']]; $ex[$k] = ['lat' => $lat, 'lon' => $lon, 'nome' => $nome]; }
        else unset($ex[$k]);
        $d[$tel]['extras'] = $ex; return [$d, ['ok' => true, 'on' => $on, 'estado' => $d[$tel]['estado']]];
    });
    salir($r);
}
if ($acao === 'ubicar') {   /* la app manda la ubicacion actual al abrirse y cada hora: el punto principal del aviso sigue a la persona */
    $cod = (string)($e['codigo'] ?? ''); $lat = round((float)($e['lat'] ?? 0), 3); $lon = round((float)($e['lon'] ?? 0), 3);
    if ($lat < -60 || $lat > 72 || $lon < -170 || $lon > 60 || (!$lat && !$lon)) salir(['ok' => false, 'error' => 'local'], 400);
    $r = con_archivo('whatsapp_inscritos.json', function ($d) use ($tel, $cod, $lat, $lon) {
        if (!isset($d[$tel]) || !hash_equals($d[$tel]['codigo'], $cod)) return [$d, ['ok' => false, 'error' => 'tel']];
        $d[$tel]['lat'] = $lat; $d[$tel]['lon'] = $lon; $d[$tel]['ubic_ts'] = time(); return [$d, ['ok' => true]];
    });
    salir($r, $r['ok'] ? 200 : 403);
}
if ($acao === 'cancelar') {
    $cod = (string)($e['codigo'] ?? '');
    $r = con_archivo('whatsapp_inscritos.json', function ($d) use ($tel, $cod) {
        if (isset($d[$tel]) && hash_equals($d[$tel]['codigo'], $cod)) { unset($d[$tel]); return [$d, ['ok' => true]]; }
        return [$d, ['ok' => false, 'error' => 'codigo']];
    });
    salir($r);
}
salir(['ok' => false, 'error' => 'acao'], 400);
