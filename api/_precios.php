<?php
/* Aviso Sul / Alerta Sur — motor de precios (un solo lugar para todos los precios).
   Reglas (definidas por Deik, nov 2026):
   - Los precios máximos son los de lista; todo precio menor se muestra como % de descuento entero.
   - Hay un descuento máximo ("piso"): el precio nunca baja de ahí.
   - Campañas de temporada o festividades valen para todos (lanzamiento, verano, El Niño…).
   - La oferta relámpago vale solo en la ciudad donde hay un temporal (aviso oficial vigente o reportes de vecinos).
   - Argentina cobra con Mercado Pago (el monto lo pone este servidor). Brasil cobra con Hotmart, donde cada precio es una
     oferta fija: para un descuento hace falta su enlace de oferta; si no está cargado, se usa la del precio mínimo.
   - Cuando Paddle está configurado (datos_privados/paddle.json), Brasil y el resto del mundo ("us", en dólares) cobran con
     Paddle y el monto lo pone este servidor, igual que en Argentina.
   Configuración: datos_privados/precios.json (se edita desde /admin/). */

const PLANES_P = ['mensal', 'temporada', 'anual'];

function precios_base() {
    return [
        'maximos' => ['ar' => ['mensal' => 9980, 'temporada' => 29980, 'anual' => 59980],
                      'br' => ['mensal' => 49.90, 'temporada' => 149.90, 'anual' => 299.90],
                      'us' => ['mensal' => 6.99, 'temporada' => 19.99, 'anual' => 39.99]],
        'piso' => 70,
        'relampago' => ['activa' => true, 'descuento' => 70, 'mensal_max' => 50, 'fijo' => ['ar' => ['anual' => 13990]], 'radio_km' => 50, 'horas' => 6, 'min_vecinos' => 2],
        'campanas' => [
            ['id' => 'lanzamiento', 'es' => 'Oferta de lanzamiento', 'pt' => 'Oferta de lançamento', 'descuento' => 50, 'desde' => '2026-11-20', 'hasta' => '2026-12-25', 'activa' => true],
            ['id' => 'verano', 'es' => 'Oferta de verano', 'pt' => 'Oferta de verão', 'descuento' => 40, 'desde' => '2026-12-26', 'hasta' => '2027-02-28', 'activa' => true],
            ['id' => 'nino', 'es' => 'Cuidado con El Niño 2026/2027', 'pt' => 'Cuidado com o El Niño 2026/2027', 'descuento' => 30, 'desde' => '2027-03-01', 'hasta' => '2027-06-30', 'activa' => true],
        ],
        'br_ofertas' => (object)[],   // {"50": {"mensal": {"link": "https://pay.hotmart.com/…?off=…", "precio": 24.90}, …}}
    ];
}
function precios_cfg() {
    $f = dir_privado() . '/precios.json';
    $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    $b = precios_base(); $r = array_replace($b, $c);
    $r['maximos'] = array_replace($b['maximos'], $c['maximos'] ?? []);
    $r['relampago'] = array_replace($b['relampago'], $c['relampago'] ?? []);   // claves nuevas (mensal_max, fijo) aunque precios.json no las tenga   // un precios.json viejo sin dólares sigue teniendo los de lista
    return $r;
}
function cfg_paddle() { $f = dir_privado() . '/paddle.json'; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function paddle_activo($pais) { $c = cfg_paddle(); return !empty($c['api_key']) && !empty($c['producto']) && in_array($pais, $c['paises'] ?? [], true); }
/* Redondeo comercial: Argentina termina en 990, Brasil en ,90, dólares en ,99. */
function redondear($pais, $x) {
    if ($pais === 'ar') return max(990, (int)(round(($x + 10) / 1000) * 1000 - 10));
    if ($pais === 'us') return max(0.99, round(round($x * 2) / 2 - 0.01, 2));   // termina en ,49 o ,99
    $n = round($x - 0.90); return round(max(0, $n) + 0.90, 2);
}
function fmt_precio($pais, $x) {
    if ($pais === 'us') return 'US$ ' . number_format($x, 2, '.', ',');
    return $pais === 'ar' ? '$ ' . number_format($x, 0, ',', '.') : 'R$ ' . number_format($x, 2, ',', '.');
}
function hoy_ar() { return (new DateTime('now', new DateTimeZone('America/Argentina/Cordoba')))->format('Y-m-d'); }

/* ¿Hay temporal ahora en esta ciudad? Aviso oficial vigente, o reportes recientes de varios vecinos cerca. */
function hay_temporal($slug, $cfg) {
    $slug = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$slug)); if (!$slug) return false;
    $raiz = dirname(__DIR__);
    $dd = is_dir("$raiz/vivo/datos") ? "$raiz/vivo/datos" : "$raiz/datos";   // los agentes escriben en vivo/
    $a = @json_decode(@file_get_contents("$dd/$slug.json") ?: '', true);
    foreach (($a['avisos'] ?? []) as $x) { $h = strtotime($x['hasta'] ?? ''); $d = strtotime($x['desde'] ?? '') ?: 0; if ($h && $h > time() && $d <= time()) return true; }
    $ciu = null; foreach ((@json_decode(@file_get_contents("$raiz/ciudades.json") ?: '[]', true) ?: []) as $c) if (($c['slug'] ?? '') === $slug) $ciu = $c;
    $vf = dir_privado() . '/vecinos.json';
    if (!$ciu || !file_exists($vf)) return false;
    $v = json_decode(file_get_contents($vf), true) ?: [];
    $r = $cfg['relampago']; $desde = time() - 3600 * (float)($r['horas'] ?? 6); $quien = [];
    foreach (($v['rep'] ?? []) as $x) { if (($x['tipo'] ?? '') === 'chuva') continue;   // "llueve" no es temporal
        if (($x['t'] ?? 0) < $desde) continue;
        $km = 6371 * 2 * asin(sqrt(pow(sin(deg2rad($x['lat'] - $ciu['lat']) / 2), 2) + cos(deg2rad($ciu['lat'])) * cos(deg2rad($x['lat'])) * pow(sin(deg2rad($x['lon'] - $ciu['lon']) / 2), 2)));
        if ($km > (float)($r['radio_km'] ?? 50)) continue;
        $quien[$x['v'] ?? $x['id']] = 1; foreach (($x['c'] ?? []) as $k => $_) $quien[is_string($k) ? $k : (string)$_] = 1;
    }
    return count($quien) >= (int)($r['min_vecinos'] ?? 2);
}
/* La campaña de temporada vigente con mayor descuento (o null). */
function campana_vigente($cfg, $pais = '') {   // $pais: una campaña con 'pais' (ar/br/us) vale solo ahí; sin 'pais', en todos
    $hoy = hoy_ar(); $mej = null;
    foreach ($cfg['campanas'] as $c) {
        if (empty($c['activa']) || $hoy < ($c['desde'] ?? '0') || $hoy > ($c['hasta'] ?? '9')) continue;
        if (!empty($c['pais']) && $c['pais'] !== $pais) continue;
        if (!$mej || (int)$c['descuento'] > (int)$mej['descuento']) $mej = $c;
    }
    return $mej;
}
/* Enlaces de Hotmart del precio mínimo: los que están cargados en Hotmart (hotmart.json). */
function br_ofertas($cfg) {
    $o = json_decode(json_encode($cfg['br_ofertas']), true) ?: [];
    $hf = dir_privado() . '/hotmart.json'; $hm = file_exists($hf) ? (json_decode(file_get_contents($hf), true) ?: []) : [];
    $piso = (string)(int)$cfg['piso'];
    foreach (PLANES_P as $p) if (!empty($hm['checkout'][$p]) && empty($o[$piso][$p]['link']))
        $o[$piso][$p] = ['link' => $hm['checkout'][$p], 'precio' => redondear('br', $cfg['maximos']['br'][$p] * (1 - $cfg['piso'] / 100))];
    return $o;
}

/* Precio de tormenta en dólares (Deik, 14/12/2026): en los países que cobran por Hotmart en USD (PY, UY, BO), mientras hay
   tormenta en la ciudad el mensual baja a un precio fijo con su propia oferta de Hotmart (hotmart.json 'tormenta_usd':
   {activa, link, precio, paises}). Tormenta = aviso oficial o vecinos (hay_temporal) o nuestro pronóstico de granizo >= 2
   entre 3 h antes y 6 h después de ahora. Devuelve la config o null. */
function tormenta_usd($slug) {
    $slug = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$slug)); if (!$slug) return null;
    static $memo = []; if (array_key_exists($slug, $memo)) return $memo[$slug];
    $hm = json_decode(@file_get_contents(dir_privado() . '/hotmart.json') ?: '{}', true) ?: [];
    $t = $hm['tormenta_usd'] ?? null;
    if (empty($t['activa']) || empty($t['link']) || empty($t['precio']) || paddle_activo('us') || count($hm['checkout_usd'] ?? []) !== 3) return $memo[$slug] = null;
    $pais = ''; foreach ((@json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: []) as $c) if (($c['slug'] ?? '') === $slug) $pais = $c['pais'] ?? '';
    if (!in_array($pais, (array)($t['paises'] ?? ['py', 'uy', 'bo']), true)) return $memo[$slug] = null;
    if (hay_temporal($slug, precios_cfg())) return $memo[$slug] = $t;
    require_once __DIR__ . '/pronostico.php';
    $p = function_exists('pronostico_datos') ? pronostico_datos() : null; $g = (string)($p['ciudades'][$slug]['g'] ?? '');
    foreach (($p['pasos'] ?? []) as $i => $ts) if ($ts >= time() - 3 * 3600 && $ts <= time() + 6 * 3600 && (int)($g[$i] ?? 0) >= 2 && ($g[$i] ?? '-') !== '-') return $memo[$slug] = $t;
    return $memo[$slug] = null;
}
/* Precios para una ciudad (slug). Devuelve lo que se muestra y lo que se cobra, por país y plan. */
/* Oferta por mail (Deik, 9/12/2026): el anual de Argentina a un precio especial para quien tenga el código de su mail,
   aunque no haya temporal. datos_privados/oferta_mail.json: {activa, precio, hasta (ts), clave}. El código es una firma
   del email; el link del mail lleva ?of=<email>.<firma> y el checkout lo vuelve a validar. */
function oferta_cfg() { $f = dir_privado() . '/oferta_mail.json'; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function oferta_codigo($em) {
    $c = oferta_cfg();
    if (empty($c['clave'])) { $c['clave'] = bin2hex(random_bytes(16)); file_put_contents(dir_privado() . '/oferta_mail.json', json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); }
    return rtrim(strtr(base64_encode($em), '+/', '-_'), '=') . '.' . substr(hash_hmac('sha256', strtolower($em), $c['clave']), 0, 16);
}
function oferta_vigente($of) {   // precio del anual AR para ese código, o null
    $c = oferta_cfg(); if (empty($c['activa']) || empty($c['clave']) || (int)($c['hasta'] ?? 0) < time() || !is_string($of) || !strpos($of, '.')) return null;
    [$b, $f] = explode('.', $of, 2); $em = strtolower((string)base64_decode(strtr($b, '-_', '+/')));
    return hash_equals(substr(hash_hmac('sha256', $em, $c['clave']), 0, 16), $f) ? ['precio' => (float)$c['precio'], 'hasta' => (int)$c['hasta']] : null;
}
function precios_para($slug = '', $of = '') {
    $cfg = precios_cfg(); $piso = max(0, min(95, (int)$cfg['piso']));
    $rel = !empty($cfg['relampago']['activa']) && hay_temporal($slug, $cfg);
    $desc = function ($pais) use ($cfg, $rel, $piso) {   // descuento y motivo de un país (campaña de ese país o de todos, o relámpago)
        $camp = campana_vigente($cfg, $pais); $d = $camp ? (int)$camp['descuento'] : 0; $motivo = $camp;
        if ($rel && (int)$cfg['relampago']['descuento'] > $d) { $d = (int)$cfg['relampago']['descuento']; $motivo = ['id' => 'relampago', 'es' => 'Oferta relámpago por temporal en tu zona', 'pt' => 'Oferta relâmpago por temporal na sua região', 'hasta' => null]; }
        return [min($d, $piso), $motivo ? ['id' => $motivo['id'], 'es' => $motivo['es'], 'pt' => $motivo['pt'], 'hasta' => $motivo['hasta'] ?? null] : null, min($camp ? (int)$camp['descuento'] : 0, $piso)];
    };
    [$d, $cm] = $desc('ar');
    $out = ['descuento' => $d, 'relampago' => $cm && $cm['id'] === 'relampago', 'campana' => $cm, 'por_pais' => []];
    $ofs = br_ofertas($cfg); $brPaddle = paddle_activo('br'); $out['cobro'] = ['ar' => 'mercadopago', 'br' => $brPaddle ? 'paddle' : 'hotmart', 'us' => paddle_activo('us') ? 'paddle' : null];
    foreach (['ar', 'br', 'us'] as $pais) { [$d0, $cm, $dCamp] = $desc($pais); $d = $d0; $out['por_pais'][$pais] = ['descuento' => $d, 'campana' => $cm, 'relampago' => $cm && $cm['id'] === 'relampago'];
    foreach (PLANES_P as $p) {
        if (empty($cfg['maximos'][$pais])) continue;
        // relámpago: el anual (y la temporada) llevan el descuento entero; el mensual, como mucho 'mensal_max' (o el de la campaña si es mayor)
        $d = ($p === 'mensal' && $cm && $cm['id'] === 'relampago') ? max($dCamp, min($d0, (int)($cfg['relampago']['mensal_max'] ?? 50))) : $d0;
        $max = (float)$cfg['maximos'][$pais][$p]; $min = redondear($pais, $max * (1 - $piso / 100));
        $pr = $d ? max($min, redondear($pais, $max * (1 - $d / 100))) : $max; $link = null;
        if ($pais === 'br' && !$brPaddle) {   // Hotmart: solo precios con oferta cargada; si falta, el mínimo
            $o = $ofs[(string)$d][$p] ?? null;
            if ($d && !empty($o['link'])) { $pr = (float)($o['precio'] ?? $pr); $link = $o['link']; }
            else { $o = $ofs[(string)$piso][$p] ?? null; $pr = (float)($o['precio'] ?? $min); $link = $o['link'] ?? null; }
        }
        // relámpago: precio fijo por país y plan (prueba AR 9/12: anual a $ 13.990, por debajo del piso; se revisa el 16/12)
        $fj = $cfg['relampago']['fijo'][$pais][$p] ?? null;
        if ($fj && $cm && $cm['id'] === 'relampago' && (float)$fj < $pr) $pr = (float)$fj;
        $ds = $pr < $max ? (int)round((1 - $pr / $max) * 100) : 0;
        $out[$pais][$p] = ['max' => $max, 'precio' => $pr, 'desc' => $ds, 'fmax' => fmt_precio($pais, $max), 'fprecio' => fmt_precio($pais, $pr),
                           'fmes' => $p === 'anual' ? fmt_precio($pais, $pais === 'ar' ? floor($pr / 12) : floor($pr / 12 * 100) / 100) : null] + ($link ? ['link' => $link] : []);
    } }
    // dólares por Hotmart (mientras Paddle no cobra): Hotmart cobra precios fijos, así que la app muestra esos (sin relámpago ni campañas)
    $hmc = json_decode(@file_get_contents(dir_privado() . '/hotmart.json') ?: '{}', true) ?: [];
    if (!paddle_activo('us') && count($hmc['checkout_usd'] ?? []) === 3) {
        $fx = ($hmc['precios_usd'] ?? []) + ['mensal' => 3.49, 'temporada' => 9.99, 'anual' => 19.99];
        foreach (PLANES_P as $p) if (isset($out['us'][$p])) { $u = $out['us'][$p]; $pr = (float)$fx[$p];
            $out['us'][$p] = ['precio' => $pr, 'desc' => $pr < $u['max'] ? (int)round((1 - $pr / $u['max']) * 100) : 0, 'fprecio' => fmt_precio('us', $pr), 'fmes' => $p === 'anual' ? fmt_precio('us', floor($pr / 12 * 100) / 100) : null] + $u; }
        $out['por_pais']['us']['relampago'] = false;
        if (($out['por_pais']['us']['campana']['id'] ?? '') === 'relampago') $out['por_pais']['us']['campana'] = null;
        $tu = tormenta_usd($slug);
        if ($tu && isset($out['us']['mensal']) && (float)$tu['precio'] < $out['us']['mensal']['precio']) {   // precio de tormenta: solo el mensual
            $u = $out['us']['mensal']; $pr = (float)$tu['precio'];
            $out['us']['mensal'] = ['precio' => $pr, 'desc' => (int)round((1 - $pr / $u['max']) * 100), 'fprecio' => fmt_precio('us', $pr), 'tormenta' => true, 'fantes' => $u['fprecio']] + $u;
            $out['por_pais']['us']['relampago'] = true;
            $out['por_pais']['us']['campana'] = ['id' => 'tormenta', 'es' => 'Precio de tormenta: Premium mensual a ' . fmt_precio('us', $pr) . ' mientras dure la alerta', 'pt' => 'Preço de tempestade: Premium mensal por ' . fmt_precio('us', $pr) . ' enquanto durar o alerta', 'hasta' => null];
            $out['tormenta_usd'] = ['precio' => $pr, 'fprecio' => fmt_precio('us', $pr)];
        }
    }
    $o = $of ? oferta_vigente($of) : null; $a = $out['ar']['anual'] ?? null;
    if ($o && $a && $o['precio'] < $a['precio']) {   // oferta del mail: solo el anual de Argentina
        $pr = $o['precio']; $out['ar']['anual'] = ['precio' => $pr, 'desc' => (int)round((1 - $pr / $a['max']) * 100), 'fprecio' => fmt_precio('ar', $pr), 'fmes' => fmt_precio('ar', floor($pr / 12))] + $a;
        $out['por_pais']['ar']['campana'] = ['id' => 'oferta_mail', 'es' => 'Oferta especial para vos', 'pt' => 'Oferta especial para você', 'hasta' => date('Y-m-d', $o['hasta'])];
        $out['oferta_mail'] = ['hasta' => $o['hasta']];
    }
    return $out;
}

/* Hasta cuándo dura la oferta relámpago por aviso oficial: fin de los avisos vigentes y de los que empiezan
   pegados a ellos (sin cortes de más de 10 min). null si no hay aviso oficial vigente (p. ej. solo reportes de vecinos). */
function relampago_hasta($slug) {
    $slug = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$slug)); if (!$slug) return null;
    $raiz = dirname(__DIR__); $dd = is_dir("$raiz/vivo/datos") ? "$raiz/vivo/datos" : "$raiz/datos";
    $a = @json_decode(@file_get_contents("$dd/$slug.json") ?: '', true); $av = [];
    foreach (($a['avisos'] ?? []) as $x) { $h = strtotime($x['hasta'] ?? ''); $d = strtotime($x['desde'] ?? '') ?: 0; if ($h) $av[] = [$d, $h]; }
    $fin = 0; foreach ($av as [$d, $h]) if ($d <= time() && $h > time()) $fin = max($fin, $h);
    if (!$fin) return null;
    do { $sig = $fin; foreach ($av as [$d, $h]) if ($d <= $fin + 600 && $h > $fin) $sig = max($sig, $h); $cambio = $sig > $fin; $fin = $sig; } while ($cambio);
    return date('c', $fin);
}
