<?php
/* Aviso Sul para empresas (B2B): asociaciones de protección vehicular, aseguradoras y cooperativas que les dan el aviso a sus asociados con su marca.
   POST {"acao":"contato","nome","empresa","email","tel","pais","associados","msg","site"}  -> pedido de demo desde /empresas/ (público).
        "site" es una trampa para robots: si viene lleno, se descarta en silencio.
   POST {"acao":"leads","token"}                       -> (admin) pedidos recibidos y marcas activas.
   POST {"acao":"activar","token","marca","hasta"}     -> (admin) activa una marca hasta una fecha (YYYY-MM-DD); hasta "" la desactiva.
   CLI  php empresas.php sincronizar                   -> da Premium (estado "regalo", regalo "empresa:<marca>") a las cuentas que llegaron con el link
                                                          de una marca activa (origen utm_source=parceiro, utm_campaign=<marca>), y lo quita cuando la marca vence.
                                                          No toca a quien ya tiene Premium pago. Lo corre agentes.sh.
                                                          También manda la cola de primeros contactos (datos_privados/empresas_cola.json, lista de
                                                          {para, asunto, html, texto}) desde empresas@avisosul.com: de lunes a viernes de 9 a 18 h de Brasília,
                                                          15 por día como máximo, 2 por dirección como máximo y nunca a quien está en empresas_bajas.json.
   Datos: datos_privados/empresas_leads.json, datos_privados/empresas.json {marca: {hasta}}. La marca visible (nombre, logo, color) está en /marcas/marcas.json. */
require __DIR__ . '/_comun.php';
require_once __DIR__ . '/_admins.php';

function em_sesion_admin($tok) {
    $h = hash('sha256', (string)$tok);
    $em = con_archivo('cuentas.json', function ($d) use ($h) { foreach ($d as $em => $c) if (isset($c['ses'][$h])) return [$d, $em]; return [$d, null]; });
    return $em && in_array($em, ADMINS, true) ? $em : null;
}
function em_txt($s, $n = 200) { return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$s))), 0, $n); }
function em_slug($s) { $s = strtolower(preg_replace('/[^a-z0-9-]/i', '', (string)$s)); return substr($s, 0, 40); }

function em_leer($n) { $f = dir_privado() . '/' . $n; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function em_sincronizar() {
    $act = em_leer('empresas.json');
    $ahora = time(); $vig = [];
    foreach ($act as $m => $x) if ((int)($x['hasta'] ?? 0) > $ahora) $vig[$m] = (int)$x['hasta'];
    $cuentas = em_leer('cuentas.json');
    $de = [];   // email => marca
    foreach ($cuentas as $em => $c) {
        foreach (['pri', 'ult'] as $k) {
            $o = $c['origen'][$k] ?? null; if (!is_array($o)) continue;
            $m = em_slug($o['camp'] ?? ''); if (($o['src'] ?? '') === 'parceiro' && isset($vig[$m])) { $de[$em] = $m; break; }
        }
    }
    return con_archivo('premium.json', function ($p) use ($de, $vig) {
        $alta = 0; $baja = 0;
        foreach ($de as $em => $m) {
            $x = $p[$em] ?? null;
            $nuestro = $x && str_starts_with((string)($x['regalo'] ?? ''), 'empresa:');
            if ($x && !$nuestro && (int)($x['hasta'] ?? 0) >= $vig[$m]) continue;   // ya tiene Premium propio que dura más
            if ($x && !$nuestro && ($x['estado'] ?? '') === 'activa') continue;      // suscripción paga: no se toca
            if (!$nuestro || (int)($x['hasta'] ?? 0) !== $vig[$m]) { $p[$em] = ['hasta' => $vig[$m], 'plan' => 'anual', 'estado' => 'regalo', 'regalo' => 'empresa:' . $m]; $alta++; }
        }
        foreach ($p as $em => $x) {
            $r = (string)($x['regalo'] ?? ''); if (!str_starts_with($r, 'empresa:')) continue;
            if (!isset($vig[substr($r, 8)]) || !isset($de[$em])) { unset($p[$em]); $baja++; }
        }
        return [$p, ['ok' => true, 'marcas' => count($vig), 'altas' => $alta, 'bajas' => $baja]];
    });
}

const EM_TOPE_DIA = 15;
function em_cola() {
    $h = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
    if ((int)$h->format('N') > 5 || (int)$h->format('G') < 9 || (int)$h->format('G') >= 18) return 0;
    $bajas = array_map('strtolower', em_leer('empresas_bajas.json'));
    return con_archivo('empresas_cola.json', function ($c) use ($bajas) {
        $hoy = gmdate('Y-m-d'); $n = 0; $por = [];
        foreach ($c as $x) if (!empty($x['enviado'])) { $por[$x['para']] = ($por[$x['para']] ?? 0) + 1; if (gmdate('Y-m-d', $x['enviado']) === $hoy) $n++; }
        $mand = 0;
        foreach ($c as $i => $x) {
            if ($n >= EM_TOPE_DIA) break;
            if (!empty($x['enviado']) || !empty($x['error'])) continue;
            $para = strtolower(trim((string)($x['para'] ?? '')));
            if (!filter_var($para, FILTER_VALIDATE_EMAIL) || in_array($para, $bajas, true) || ($por[$para] ?? 0) >= 2) { $c[$i]['error'] = 'saltado'; continue; }
            if (($x['despues'] ?? 0) > time()) continue;
            $ok = enviar_mail($para, (string)$x['asunto'], (string)($x['texto'] ?? ''), 'Aviso Sul', isset($x['html']) ? (string)$x['html'] : null, 'empresas@avisosul.com');
            if ($ok) { $c[$i]['enviado'] = time(); $n++; $mand++; $por[$para] = ($por[$para] ?? 0) + 1; } else { $c[$i]['error'] = 'fallo ' . gmdate('c'); }
        }
        return [$c, $mand];
    });
}

if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') === 'sincronizar') { $r = em_sincronizar(); $m = em_cola(); echo "empresas: {$r['marcas']} marcas activas, {$r['altas']} altas, {$r['bajas']} bajas, $m contactos enviados\n"; }
    exit;
}

$e = entrada(); $acao = $e['acao'] ?? '';

if ($acao === 'contato') {
    if (!empty($e['site'])) salir(['ok' => true]);
    $email = strtolower(trim((string)($e['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) salir(['ok' => false, 'error' => 'email'], 400);
    $l = ['t' => time(), 'nome' => em_txt($e['nome'] ?? '', 80), 'empresa' => em_txt($e['empresa'] ?? '', 120), 'email' => $email,
          'tel' => em_txt($e['tel'] ?? '', 40), 'pais' => em_txt($e['pais'] ?? '', 20), 'associados' => em_txt($e['associados'] ?? '', 20),
          'msg' => em_txt($e['msg'] ?? '', 1000), 'lang' => em_txt($e['lang'] ?? '', 2), 'v' => visitante()];
    if ($l['empresa'] === '') salir(['ok' => false, 'error' => 'empresa'], 400);
    $ok = con_archivo('empresas_leads.json', function ($d) use ($l) {
        $hoy = array_filter($d, fn($x) => ($x['v'] ?? '') === $l['v'] && $x['t'] > time() - 86400);
        if (count($hoy) >= 3) return [$d, false];
        $d[] = $l; return [$d, true];
    });
    if (!$ok) salir(['ok' => false, 'error' => 'limite'], 429);
    $txt = "Nuevo pedido de demo para empresas (lo atiende Claude; no hace falta que respondas):\n\n"
         . "Empresa: {$l['empresa']}\nNombre: {$l['nome']}\nEmail: {$l['email']}\nTeléfono: {$l['tel']}\nPaís: {$l['pais']}\nAsociados: {$l['associados']}\n\n{$l['msg']}\n";
    foreach (ADMINS as $a) enviar_mail($a, 'Empresas: pedido de demo de ' . $l['empresa'], $txt);
    salir(['ok' => true]);
}

if ($acao === 'leads') {
    if (!em_sesion_admin($e['token'] ?? '')) salir(['ok' => false, 'error' => 'admin'], 403);
    $leads = em_leer('empresas_leads.json');
    foreach ($leads as &$x) unset($x['v']); unset($x);
    salir(['ok' => true, 'leads' => array_reverse($leads), 'activas' => em_leer('empresas.json') ?: new stdClass]);
}

if ($acao === 'activar') {
    if (!em_sesion_admin($e['token'] ?? '')) salir(['ok' => false, 'error' => 'admin'], 403);
    $m = em_slug($e['marca'] ?? ''); if ($m === '') salir(['ok' => false, 'error' => 'marca'], 400);
    $h = trim((string)($e['hasta'] ?? '')); $ts = $h === '' ? 0 : strtotime($h . ' 23:59:59 UTC');
    if ($h !== '' && !$ts) salir(['ok' => false, 'error' => 'fecha'], 400);
    con_archivo('empresas.json', function ($d) use ($m, $ts) { if ($ts) $d[$m] = ['hasta' => $ts]; else unset($d[$m]); return [$d, true]; });
    salir(em_sincronizar());
}

salir(['ok' => false], 400);
