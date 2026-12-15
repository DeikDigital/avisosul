<?php
/* Aviso Sul / Alerta Sur — mail a quien está en la prueba gratis de Premium, unos 2 días antes del primer cobro
   (Deik, 14/12/2026, "dale a todo"): qué le dio la app de verdad en esos días (tormentas, avisos y alertas que le mandamos)
   y cuándo y cómo se cobra o se cancela, con un solo botón para abrir la app.
   Pruebas: premium.json con 'prueba' (inicio, lo escribe hotmart.php) y estado activa. Cobro = inicio + prueba_dias de hotmart.json (o de mercadopago.json si la fuente es Mercado Pago).
   Una vez por prueba (registro en datos_privados/mail_retener.json). Solo de 9 a 21 h de Argentina.
   CLI   php api/mail_retener.php            manda a los que están en la ventana (agentes.sh, paso "retener")
         php api/mail_retener.php vista      muestra quién está en prueba y el texto que recibiría, sin mandar nada
   Admin acao 'mail_retener' {} vista · {enviar:true} manda ahora (ignora la hora, respeta la ventana y el registro). */
defined('BV_LIB') || define('BV_LIB', 1);
require_once __DIR__ . '/bienvenida.php';

const RT_ANTES = 2.5 * 86400;   // la ventana abre 2 días y medio antes del cobro
const RT_MINIMO = 10 * 3600;    // y cierra 10 h antes: no tiene sentido mandarlo encima del cobro

function rt_leer($n) { return json_decode(@file_get_contents(dir_privado() . "/$n") ?: '{}', true) ?: []; }
function rt_dias_prueba() { return max(1, (int)(rt_leer('hotmart.json')['prueba_dias'] ?? 7)); }

/* Pruebas en curso: [email => ['inicio','cobro','plan']] */
function rt_pruebas() {
    $out = []; $ahora = time(); $dmp = max(1, (int)(rt_leer('mercadopago.json')['prueba_dias'] ?? 7));
    foreach (rt_leer('premium.json') as $em => $x) {
        $ini = (int)($x['prueba'] ?? 0); if (!$ini || ($x['estado'] ?? '') !== 'activa') continue;
        $mp = ($x['fuente'] ?? '') === 'mercadopago'; $cobro = $ini + ($mp ? $dmp : rt_dias_prueba()) * 86400;
        if ($cobro < $ahora || (int)($x['hasta'] ?? 0) > $cobro + 3 * 86400) continue;   // ya pasó el cobro, o ya se cobró (Premium extendido)
        $out[strtolower($em)] = ['inicio' => $ini, 'cobro' => $cobro, 'plan' => (string)($x['plan'] ?? ''), 'mp' => $mp];
    }
    return $out;
}

/* Ciudades de la persona: la de la cuenta y las de sus avisos push. */
function rt_ciudades($em) {
    $s = [];
    foreach (['cuentas.json'] as $f) { $c = rt_leer($f)[$em] ?? null; if ($c) { $v = bv_valor(((array)($c['ajustes'] ?? []))['c'] ?? ''); if ($v) $s[] = $v; } }
    foreach (rt_leer('cuentas_nv.json') as $x) if (strtolower((string)($x['email'] ?? '')) === $em) { $v = bv_valor(((array)($x['ajustes'] ?? []))['c'] ?? ''); if ($v) $s[] = $v; }
    foreach (rt_leer('push.json') as $x) if (strtolower((string)($x['email'] ?? '')) === $em) foreach ((array)($x['slugs'] ?? []) as $v) if (is_string($v)) $s[] = $v;
    $s = array_values(array_unique(array_filter(array_map(fn($v) => preg_replace('/[^a-z0-9]/', '', $v), $s))));
    return array_slice($s, 0, 5);
}
function rt_pais($em, $slugs) {
    $c = rt_leer('cuentas.json')[$em] ?? null; if ($c) return bv_pais((array)($c['ajustes'] ?? []));
    $ciu = []; foreach ((json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) ?: []) as $x) $ciu[$x['slug']] = $x;
    if ($slugs && isset($ciu[$slugs[0]])) return $ciu[$slugs[0]]['pais'];
    return 'br';
}

/* Lo que pasó en su ciudad principal desde que empezó la prueba (historial de la temporada) y cuántas alertas le mandamos. */
function rt_resumen($em, $slug, $desde) {
    $r = ['dias_tormenta' => 0, 'avisos' => 0, 'rojo_naranja' => 0, 'km' => null, 'vecinos' => 0, 'push' => 0];
    $tz = new DateTimeZone('America/Argentina/Cordoba'); $d0 = (new DateTime('@' . $desde))->setTimezone($tz)->format('Y-m-d');
    $hoy = (new DateTime('now', $tz))->format('Y-m-d'); $meses = array_unique([substr($d0, 0, 7), substr($hoy, 0, 7)]);
    $tit = [];
    foreach ($meses as $m) foreach ((json_decode(@file_get_contents(dir_privado() . "/historial/dias_$m.json") ?: '{}', true) ?: []) as $f => $cs) {
        if ($f < $d0 || $f > $hoy || !isset($cs[$slug])) continue;
        $e = $cs[$slug]; $tor = false;
        if ((int)($e['r'] ?? 0) > 0) { $tor = true; $k = (int)($e['rkm'] ?? 999); if ($k < 999) $r['km'] = $r['km'] === null ? $k : min($r['km'], $k); }
        foreach ((array)($e['av'] ?? []) as $t => $a) { $tor = true; if (!isset($tit[$t])) { $tit[$t] = 1; $r['avisos']++; if (in_array($a['n'] ?? '', ['naranja', 'rojo'], true)) $r['rojo_naranja']++; } }
        $r['vecinos'] += count((array)($e['vz'] ?? []));
        if ($tor) $r['dias_tormenta']++;
    }
    foreach (rt_leer('push.json') as $x) if (strtolower((string)($x['email'] ?? '')) === $em) foreach ((array)($x['env'] ?? []) as $t) if ((int)$t >= $desde) $r['push']++;
    return $r;
}

function rt_fecha($t, $id) {
    $d = (new DateTime('@' . $t))->setTimezone(new DateTimeZone('America/Argentina/Cordoba'));
    $dias = $id === 'pt' ? ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'] : ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    return $dias[(int)$d->format('w')] . ' ' . $d->format('j/n');
}

/* [asunto, texto, botón]. Solo números del historial: si no hubo nada, lo dice sin inventar. */
function rt_texto($em, $p) {
    $sl = rt_ciudades($em); $pais = rt_pais($em, $sl); $id = $pais === 'br' ? 'pt' : 'es';
    $ciu = []; foreach ((json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) ?: []) as $x) $ciu[$x['slug']] = $x['nombre'] ?? $x['slug'];
    $slug = $sl[0] ?? ''; $nom = $slug ? ($ciu[$slug] ?? '') : '';
    $r = $nom ? rt_resumen($em, $slug, $p['inicio']) : null;
    $cuando = rt_fecha($p['cobro'], $id); $anual = stripos($p['plan'], 'anual') !== false;
    $baja = bv_link_baja($em); $utm = 'utm_source=mail&utm_medium=email&utm_campaign=retener';
    $link = 'https://avisosul.com/' . ($slug ? "$slug/" : 'app/') . "?$utm";
    if ($id === 'pt') {
        $marca = 'Aviso Sul'; $bt = $nom ? "Ver $nom ao vivo" : 'Abrir o Aviso Sul';
        $lin = [];
        if ($r) {
            if ($r['dias_tormenta']) $lin[] = "• {$r['dias_tormenta']} " . ($r['dias_tormenta'] > 1 ? 'dias' : 'dia') . " com tempestade perto de $nom" . ($r['km'] !== null ? " (raios a {$r['km']} km)" : '') . '.';
            if ($r['avisos']) $lin[] = "• {$r['avisos']} " . ($r['avisos'] > 1 ? 'avisos oficiais' : 'aviso oficial') . ' para a sua cidade' . ($r['rojo_naranja'] ? ($r['rojo_naranja'] === $r['avisos'] ? ' (laranja ou vermelho)' : ", {$r['rojo_naranja']} laranja ou vermelho") : '') . '.';
            if ($r['vecinos']) $lin[] = "• {$r['vecinos']} " . ($r['vecinos'] > 1 ? 'relatos de vizinhos' : 'relato de vizinho') . ' (granizo, vento ou chuva forte).';
            if ($r['push']) $lin[] = "• {$r['push']} " . ($r['push'] > 1 ? 'alertas enviados' : 'alerta enviado') . ' para o seu celular.';
        }
        $intro = $lin ? "Nesses dias de teste do Premium, o Aviso Sul acompanhou $nom por você:\n\n" . implode("\n", $lin)
                      : ($nom ? "Nesses dias de teste o tempo esteve tranquilo em $nom. A temporada de temporais vai até março, e é aí que o Premium faz diferença: o aviso chega no seu WhatsApp antes do granizo." : "A temporada de temporais vai até março, e é aí que o Premium faz diferença: o aviso chega no seu WhatsApp antes do granizo.");
        $cobro = "Seu teste termina na $cuando. Se você não fizer nada, a assinatura " . ($anual ? 'anual' : 'mensal') . " continua sozinha e a Hotmart cobra no seu cartão o valor que aparece no seu pedido. Se não quiser continuar, é só cancelar antes na Hotmart: https://help.hotmart.com/pt-br/article/115002183968";
        $as = $lin ? "Seu teste do Premium: o que o Aviso Sul viu em $nom" : 'Seu teste do Premium termina na ' . $cuando;
        return [$as, "Olá,\n\n$intro\n\n$bt: $link\n\n$cobro\n\nQualquer dúvida, responda este e-mail.\n\nEquipe $marca\n\n—\n$marca · avisosul.com\nVocê recebe este e-mail porque está no teste do Premium. Para não receber mais e-mails: $baja", $bt];
    }
    $marca = 'Alerta Sur'; $bt = $nom ? "Ver $nom en vivo" : 'Abrir Alerta Sur';
    $lin = [];
    if ($r) {
        if ($r['dias_tormenta']) $lin[] = "• {$r['dias_tormenta']} " . ($r['dias_tormenta'] > 1 ? 'días' : 'día') . " con tormenta cerca de $nom" . ($r['km'] !== null ? " (rayos a {$r['km']} km)" : '') . '.';
        if ($r['avisos']) $lin[] = "• {$r['avisos']} " . ($r['avisos'] > 1 ? 'avisos oficiales' : 'aviso oficial') . ' para tu ciudad' . ($r['rojo_naranja'] ? ($r['rojo_naranja'] === $r['avisos'] ? ' (naranja o rojo)' : ", {$r['rojo_naranja']} naranja o rojo") : '') . '.';
        if ($r['vecinos']) $lin[] = "• {$r['vecinos']} " . ($r['vecinos'] > 1 ? 'reportes de vecinos' : 'reporte de un vecino') . ' (granizo, viento o lluvia fuerte).';
        if ($r['push']) $lin[] = "• {$r['push']} " . ($r['push'] > 1 ? 'alertas enviadas' : 'alerta enviada') . ' a tu celular.';
    }
    $intro = $lin ? "En estos días de prueba de Premium, $marca siguió $nom por vos:\n\n" . implode("\n", $lin)
                  : ($nom ? "En estos días de prueba el tiempo estuvo tranquilo en $nom. La temporada de tormentas sigue hasta marzo, y ahí es donde Premium hace la diferencia: el aviso te llega antes del granizo." : "La temporada de tormentas sigue hasta marzo, y ahí es donde Premium hace la diferencia: el aviso te llega antes del granizo.");
    $cobro = !empty($p['mp'])
        ? "Tu prueba termina el $cuando. Si no hacés nada, la suscripción " . ($anual ? 'anual' : 'mensual') . " sigue sola y Mercado Pago cobra en tu tarjeta el monto que aceptaste al suscribirte. Si no querés seguir, cancelala antes en Mercado Pago, en Suscripciones: https://www.mercadopago.com.ar/subscriptions"
        : "Tu prueba termina el $cuando. Si no hacés nada, la suscripción " . ($anual ? 'anual' : 'mensual') . " sigue sola y Hotmart cobra en tu tarjeta el monto que figura en tu pedido. Si no querés seguir, cancelala antes en Hotmart: https://help.hotmart.com/es/article/115002183968";
    $as = $lin ? "Tu prueba de Premium: lo que $marca vio en $nom" : "Tu prueba de Premium termina el $cuando";
    return [$as, "Hola,\n\n$intro\n\n$bt: $link\n\n$cobro\n\nCualquier duda, respondé este mail.\n\nEquipo $marca\n\n—\n$marca · avisosul.com\nRecibís este mail porque estás en la prueba de Premium. Para no recibir más: $baja", $bt];
}

/* Quién está hoy en la ventana y todavía no lo recibió. */
function rt_destinos() {
    $reg = rt_leer('mail_retener.json'); $bv = rt_leer('bienvenida.json'); $ahora = time(); $out = [];
    foreach (rt_pruebas() as $em => $p) {
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || !empty($bv['cuentas'][$em]['baja'])) continue;
        if (!empty($reg[$em . '|' . $p['inicio']]['ok'])) continue;
        $falta = $p['cobro'] - $ahora; if ($falta > RT_ANTES || $falta < RT_MINIMO) continue;
        $out[$em] = $p;
    }
    return $out;
}

function rt_vista() {
    $ahora = time(); $tod = [];
    foreach (rt_pruebas() as $em => $p) $tod[] = ['quien' => substr($em, 0, 3) . '…', 'plan' => $p['plan'], 'cobro' => gmdate('Y-m-d H:i', $p['cobro']) . ' UTC', 'ventana_abre' => gmdate('Y-m-d H:i', (int)($p['cobro'] - RT_ANTES)) . ' UTC',
        'en_ventana' => isset(rt_destinos()[$em]), 'ciudades' => rt_ciudades($em), 'asunto' => rt_texto($em, $p)[0], 'texto' => preg_replace('/baja=[^\s]+/', 'baja=…', rt_texto($em, $p)[1])];
    return ['ok' => true, 'pruebas' => $tod, 'enviados' => count(array_filter(rt_leer('mail_retener.json'), fn($x) => !empty($x['ok'])))];
}

function rt_correr($ignorar_hora = false) {
    $h = (int)(new DateTime('now', new DateTimeZone('America/Argentina/Cordoba')))->format('G');
    if (!$ignorar_hora && ($h < 9 || $h >= 21)) return ['ok' => true, 'nota' => 'fuera de horario (9 a 21 h)', 'enviados' => 0];
    $ok = 0; $mal = 0;
    foreach (rt_destinos() as $em => $p) {
        if (!mail_masivo_ok(true)) return ['ok' => true, 'nota' => 'sin_cupo', 'enviados' => $ok, 'fallidos' => $mal];   // usa la reserva de los recuperos
        [$as, $tx, $bt] = rt_texto($em, $p); [$tx, $ht] = ms_preparar($tx, 'retener', $em); $ht = ms_boton($ht, $bt, '#1f6feb');
        $r = (bool)enviar_mail($em, $as, $tx, rt_pais($em, rt_ciudades($em)) === 'br' ? 'Aviso Sul' : 'Alerta Sur', $ht);
        if ($r) ms_enviado('retener');
        con_archivo('mail_retener.json', function ($d) use ($em, $p, $r) { $d[$em . '|' . $p['inicio']] = ['t' => time(), 'ok' => $r]; return [$d, true]; });
        $r ? $ok++ : $mal++;
    }
    return ['ok' => true, 'enviados' => $ok, 'fallidos' => $mal];
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    if (($argv[1] ?? '') === 'vista') { echo json_encode(rt_vista(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n"; exit; }
    $r = rt_correr(); echo 'retener: ' . ($r['nota'] ?? '') . " {$r['enviados']} enviados" . (isset($r['fallidos']) ? ", {$r['fallidos']} fallidos" : '') . "\n";
}
