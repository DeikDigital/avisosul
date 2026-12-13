<?php
/* Aviso Sul / Alerta Sur — "plan tormenta próxima" para los que abrieron el pago y no lo terminaron (Deik, 11/12/2026).
   - Si en los 7 días siguientes al abandono su ciudad tiene aviso naranja o rojo (vigente o que empieza en las próximas
     12 h) o varios vecinos reportan temporal, recibe UN mail "se viene tormenta en tu zona" con el precio de hoy en su
     ciudad (el relámpago, si aplica) y el link para retomar el pago.
   - Si pasan los 7 días sin tormenta, recibe UNA vez el mail de recupero normal.
   - Nunca más de un mail por persona; nunca a quien ya es Premium (pago o prueba), se dio de baja, o ya recibió el
     recupero a mano (mail_recuperar.json). Solo de 8 a 22 h de Argentina/Brasil.
   Lo corre agentes.sh cada 10 min (de a 4). Registro: datos_privados/mail_abandono.json {email:{t,ok,tipo,slug}}.
   Vista sin mandar: php mail_abandono.php ver   (o acao 'mail_abandono' en admin.php). */
defined('BV_LIB') || define('BV_LIB', 1);
require_once __DIR__ . '/bienvenida.php';

const AB_ESPERA = 3600;          // da 1 h para que termine el pago solo
const AB_DIAS = 7;               // ventana para el mail de tormenta
const AB_FIN = 9;                // después de esto ya no se manda nada (abandonos viejos)
const AB_ANTICIPO = 12 * 3600;   // un aviso que empieza dentro de 12 h cuenta como "se viene"

function ab_leer($n) { return json_decode(@file_get_contents(dir_privado() . "/$n") ?: '{}', true) ?: []; }

/* Último abandono por email en los últimos AB_FIN días: {email: {t, via, plan}}. */
function ab_abandonos() {
    $desde = time() - AB_FIN * 86400; $l = [];
    $suma = function ($em, $t, $via, $plan) use (&$l, $desde) {
        $em = strtolower(trim((string)$em)); $t = (int)$t;
        if (!$em || $t < $desde || !filter_var($em, FILTER_VALIDATE_EMAIL)) return;
        if (!isset($l[$em]) || $t > $l[$em]['t']) $l[$em] = ['t' => $t, 'via' => $via, 'plan' => (string)$plan];
    };
    foreach (ab_leer('pagos_inicio.json') as $x) $suma($x['e'] ?? '', $x['t'] ?? 0, ($x['via'] ?? '') ?: 'hotmart', $x['plan'] ?? '');
    foreach (ab_leer('mp_refs.json') as $x) $suma($x['e'] ?? '', $x['t'] ?? 0, 'mercadopago', $x['p'] ?? '');
    $ev = ['PURCHASE_OUT_OF_SHOPPING_CART', 'PURCHASE_BILLET_PRINTED', 'PURCHASE_WAITING_PAYMENT', 'PURCHASE_EXPIRED', 'PURCHASE_CANCELED'];
    foreach (ab_leer('hotmart_eventos.json') as $x) if (in_array($x['ev'] ?? '', $ev, true))
        $suma(($x['email'] ?? '') ?: ($x['raw']['data']['buyer']['email'] ?? ''), $x['t'] ?? 0, 'hotmart', $x['off'] ?? '');
    return $l;
}

/* Ajustes de cada cuenta (ciudad, idioma). */
function ab_cuentas() {
    $out = [];
    foreach (ab_leer('cuentas.json') as $em => $c) $out[strtolower($em)] = (array)($c['ajustes'] ?? []);
    foreach (ab_leer('cuentas_nv.json') as $x) { $em = strtolower((string)($x['email'] ?? '')); if (!$em) continue;
        $aj = (array)($x['ajustes'] ?? []); if (!isset($out[$em]) || (empty($out[$em]['c']) && !empty($aj['c']))) $out[$em] = $aj; }
    return $out;
}

function ab_ciudad($slug) {
    static $c = null;
    if ($c === null) { $c = []; foreach ((json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) ?: []) as $x) $c[$x['slug']] = $x; }
    return $c[$slug] ?? null;
}

/* ¿Se viene (o hay) tormenta en la ciudad? Devuelve ['aviso' => aviso naranja/rojo] o ['vecinos' => true], o null. */
function ab_tormenta($slug) {
    $slug = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$slug)); if (!$slug) return null;
    $raiz = dirname(__DIR__); $dd = is_dir("$raiz/vivo/datos") ? "$raiz/vivo/datos" : "$raiz/datos";
    $a = @json_decode(@file_get_contents("$dd/$slug.json") ?: '', true); $mejor = null;
    foreach (($a['avisos'] ?? []) as $x) {
        $h = strtotime($x['hasta'] ?? '') ?: 0; $d = strtotime($x['desde'] ?? '') ?: 0;
        if ($h <= time() || $d > time() + AB_ANTICIPO) continue;
        $n = strtolower((string)($x['nivel'] ?? '')); $r = preg_match('/^roj|^verm/', $n) ? 3 : (preg_match('/^naranj|^laranj/', $n) ? 2 : 0);
        if ($r >= 2 && (!$mejor || $r > $mejor['r'])) $mejor = ['r' => $r, 'desde' => $d, 'hasta' => $h, 'nivel' => $r === 3 ? 'rojo' : 'naranja',
            'titulo_es' => (string)($x['titulo_es'] ?? ''), 'titulo_pt' => (string)($x['titulo_pt'] ?? '')];
    }
    if ($mejor) return ['aviso' => $mejor];
    return hay_temporal($slug, precios_cfg()) ? ['vecinos' => true] : null;
}

/* Moneda del pago según el país de la cuenta (como PAGOP en la app): ar, br o us (dólares). */
function ab_moneda($pais) { return $pais === 'ar' || $pais === 'br' ? $pais : 'us'; }

function ab_hora($t, $pt) {
    $d = new DateTime('@' . $t); $d->setTimezone(new DateTimeZone($pt ? 'America/Sao_Paulo' : 'America/Argentina/Cordoba'));
    $hoy = (new DateTime('now', $d->getTimezone()))->format('Y-m-d'); $dia = $d->format('Y-m-d');
    $cuando = $dia === $hoy ? ($pt ? 'hoje' : 'hoy') : ($dia === (new DateTime('tomorrow', $d->getTimezone()))->format('Y-m-d') ? ($pt ? 'amanhã' : 'mañana') : $d->format('j/n'));
    return $cuando . ($pt ? ' às ' : ' a las ') . $d->format('G:i');
}

/* Texto del mail. $tipo 'tormenta' o 'recupero'. */
function ab_texto($em, $aj, $tipo, $torm = null) {
    $pais = bv_pais($aj); $pt = $pais === 'br'; $k = ab_moneda($pais);
    $slug = bv_valor($aj['c'] ?? ''); $ciu = ab_ciudad($slug); $nom = $ciu['nombre'] ?? '';
    $p = precios_para($slug); $a = $p[$k]['anual'] ?? []; $m = $p[$k]['mensal'] ?? []; $rel = !empty($p['por_pais'][$k]['relampago']);
    $hm = ab_leer('hotmart.json'); $mpc = ab_leer('mercadopago.json');
    $prueba = $k === 'ar' ? max(0, min(30, (int)($mpc['prueba_dias'] ?? 0))) : (int)($hm['prueba_dias'] ?? 0);
    $cu = $k === 'ar' ? (int)($mpc['cuotas_sin_interes'] ?? 0) : 0;
    $marca = $pt ? 'Aviso Sul' : 'Alerta Sur';
    $link = 'https://avisosul.com/app/?utm_source=mail&utm_medium=email&utm_campaign=abandono_' . $tipo . '#premium';
    $baja = bv_link_baja($em);
    $precio = $a['fprecio'] ?? ''; $hasta = $rel ? relampago_hasta($slug) : null;
    if ($pt) {
        $pr = "O plano anual está por $precio" . (!empty($a['fmes']) ? " ({$a['fmes']} por mês)" : '') . ($rel ? ', oferta relâmpago pelo temporal na sua região' . ($hasta ? ', vale até ' . ab_hora(strtotime($hasta), true) : ', vale enquanto durar o temporal') : '') . '.'
            . ($prueba ? " Dá para testar $prueba dias grátis no cartão e cancelar antes sem pagar nada." : '') . ($m ? " Se preferir mês a mês: {$m['fprecio']}." : '');
        if ($tipo === 'tormenta') {
            $av = $torm['aviso'] ?? null;
            $o = $av ? ($av['titulo_pt'] ?: 'Aviso ' . ($av['r'] === 3 ? 'vermelho' : 'laranja')) . ' para ' . ($nom ?: 'a sua região') . ($av['desde'] > time() ? ', a partir de ' . ab_hora($av['desde'], true) : ', valendo até ' . ab_hora($av['hasta'], true)) . '.'
                     : 'Vizinhos ' . ($nom ? "de $nom " : '') . 'estão relatando temporal agora.';
            return ["Temporal chegando em " . ($nom ?: 'sua região') . ": seu Premium ficou a um passo",
"Olá,
$o

Há poucos dias você começou a assinar o Premium do Aviso Sul e o pagamento ficou pela metade. Com o Premium, o aviso chega no seu WhatsApp mesmo com o app fechado, e o Nimbus responde o que esperar no seu lugar.

$pr

Retomar o pagamento: $link

Se teve algum problema para pagar, responda este e-mail que a gente ajuda.

Equipe Aviso Sul

—
Aviso Sul · avisosul.com
Você recebe este e-mail porque criou uma conta. Para não receber mais: $baja"];
        }
        return ['Seu Premium do Aviso Sul ficou a um passo',
"Olá,
Há poucos dias você começou a assinar o Premium do Aviso Sul e o pagamento ficou pela metade.

Se quiser retomar: " . lcfirst($pr) . " Com ele, o aviso de temporal, granizo e vento forte chega no seu WhatsApp mesmo com o app fechado, para até 10 lugares.

Retomar o pagamento: $link

Se teve algum problema para pagar, responda este e-mail que a gente ajuda.

Equipe Aviso Sul

—
Aviso Sul · avisosul.com
Você recebe este e-mail porque criou uma conta. Para não receber mais: $baja"];
    }
    $pr = "El plan anual está a $precio" . ($cu > 1 && !empty($a['precio']) ? " o en $cu cuotas sin interés de " . fmt_precio('ar', ceil($a['precio'] / $cu)) : '') . (!empty($a['fmes']) ? " ({$a['fmes']} por mes)" : '')
        . ($rel ? ', oferta relámpago por el temporal en tu zona' . ($hasta ? ', vale hasta ' . ab_hora(strtotime($hasta), false) : ', vale mientras dure el temporal') : '') . '.'
        . ($prueba ? " Podés probarlo $prueba días gratis con tarjeta y cancelar antes sin pagar nada." : '') . ($m ? " Si preferís mes a mes: {$m['fprecio']}." : '');
    if ($tipo === 'tormenta') {
        $av = $torm['aviso'] ?? null;
        $o = $av ? ($av['titulo_es'] ?: 'Alerta ' . $av['nivel']) . ' para ' . ($nom ?: 'tu zona') . ($av['desde'] > time() ? ', desde ' . ab_hora($av['desde'], false) : ', vigente hasta ' . ab_hora($av['hasta'], false)) . '.'
                 : 'Vecinos ' . ($nom ? "de $nom " : '') . 'están reportando temporal ahora.';
        return ["Se viene tormenta en " . ($nom ?: 'tu zona') . ": tu Premium quedó a un paso",
"Hola,
$o

Hace unos días empezaste a pasarte a Premium en $marca y el pago quedó sin terminar. Con Premium, el aviso te llega por WhatsApp aunque no abras la app, y Nimbus te dice qué esperar en tu lugar.

$pr

Retomar el pago: $link

Si tuviste algún problema con el pago, respondé este mail y te ayudamos.

Equipo $marca

—
$marca · avisosul.com
Recibís este mail porque creaste una cuenta. Para no recibir más: $baja"];
    }
    return ["Tu Premium de $marca quedó a un paso",
"Hola,
Hace unos días empezaste a pasarte a Premium en $marca y el pago quedó sin terminar.

Si querés retomarlo: " . lcfirst($pr) . " Con Premium, el aviso de temporal, granizo y viento fuerte te llega por WhatsApp aunque no abras la app, para hasta 10 lugares.

Retomar el pago: $link

Si tuviste algún problema con el pago, respondé este mail y te ayudamos.

Equipo $marca

—
$marca · avisosul.com
Recibís este mail porque creaste una cuenta. Para no recibir más: $baja"];
}

/* Quién recibe qué en esta vuelta: [[email, tipo, ajustes, tormenta, t_abandono], ...] */
function ab_destinos() {
    $ctas = ab_cuentas(); $bv = ab_leer('bienvenida.json'); $ya = ab_leer('mail_abandono.json'); $rec = ab_leer('mail_recuperar.json');
    $out = []; $ahora = time();
    foreach (ab_abandonos() as $em => $x) {
        if (!empty($ya[$em]['ok']) || !empty($rec[$em]['ok']) || bv_premium($em) || !empty($bv['cuentas'][$em]['baja'])) continue;
        if (preg_match('/@(exemplo|example)\.|@avisosul\.com$/', $em)) continue;
        $aj = $ctas[$em] ?? null; if ($aj === null) continue;   // sin cuenta no hay ciudad ni link de baja que sirva
        if (bv_pais($aj) === 'en') continue;                       // Hail Ahead: todavía sin textos en inglés
        $edad = $ahora - $x['t']; if ($edad < AB_ESPERA) continue;
        $slug = bv_valor($aj['c'] ?? '');
        if ($edad <= AB_DIAS * 86400) { $tm = $slug ? ab_tormenta($slug) : null; if ($tm) $out[] = [$em, 'tormenta', $aj, $tm, $x['t']]; }
        elseif ($edad <= AB_FIN * 86400) $out[] = [$em, 'recupero', $aj, null, $x['t']];
    }
    usort($out, fn($a, $b) => ($b[1] === 'tormenta') <=> ($a[1] === 'tormenta') ?: $b[4] <=> $a[4]);   // primero los de tormenta, los más recientes antes
    return $out;
}

function ab_horario() { $h = (int)(new DateTime('now', new DateTimeZone('America/Argentina/Cordoba')))->format('G'); return $h >= 8 && $h < 22; }

function ab_correr($max) {
    $ok = 0; $fallo = 0; $max = max(1, min(20, (int)$max));
    foreach (array_slice(ab_destinos(), 0, $max) as [$em, $tipo, $aj, $tm]) {
        if (!mail_masivo_ok(true)) break;
        $ya = ab_leer('mail_abandono.json'); if (!empty($ya[$em]['ok'])) continue;
        [$as, $tx] = ab_texto($em, $aj, $tipo, $tm); [$tx, $ht] = ms_preparar($tx, 'abandono_' . $tipo, $em);
        $r = (bool)enviar_mail($em, $as, $tx, bv_pais($aj) === 'br' ? 'Aviso Sul' : 'Alerta Sur', $ht); if ($r) ms_enviado('abandono_' . $tipo);
        con_archivo('mail_abandono.json', function ($d) use ($em, $r, $tipo, $aj) { $d[$em] = ['t' => time(), 'ok' => $r, 'tipo' => $tipo, 'slug' => bv_valor($aj['c'] ?? '')]; return [$d, true]; });
        $r ? $ok++ : $fallo++; if ($fallo >= 3 && !$ok) break;
    }
    return ['enviados' => $ok, 'fallidos' => $fallo];
}

/* Deik 13/12 ("sí, mandalo"): recupero YA para quienes dejaron sus datos en el checkout de Hotmart y no pagaron
   (PURCHASE_OUT_OF_SHOPPING_CART), sin esperar los 7 días. Si no tienen cuenta con ese email, se usa el país que
   cargaron en Hotmart. Brasil queda afuera (lo cubre el recupero de Hotmart en portugués). Una vez por persona:
   se anota en mail_abandono.json, así la tarea automática no les vuelve a escribir. */
function ab_datos() {
    $ctas = ab_cuentas(); $bv = ab_leer('bienvenida.json'); $ya = ab_leer('mail_abandono.json'); $rec = ab_leer('mail_recuperar.json');
    $desde = time() - AB_FIN * 86400; $out = []; $fuera = [];
    foreach (ab_leer('hotmart_eventos.json') as $x) {
        if (($x['ev'] ?? '') !== 'PURCHASE_OUT_OF_SHOPPING_CART' || (int)($x['t'] ?? 0) < $desde) continue;
        $b = (array)($x['raw']['data']['buyer'] ?? []); $em = strtolower(trim((string)(($x['email'] ?? '') ?: ($b['email'] ?? ''))));
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || isset($out[$em]) || preg_match('/@(exemplo|example)\.|@avisosul\.com$/', $em)) continue;
        $q = substr($em, 0, 3) . '…';
        if (!empty($ya[$em]['ok']) || !empty($rec[$em]['ok'])) { $fuera[$q] = 'ya recibió'; continue; }
        if (bv_premium($em)) { $fuera[$q] = 'ya es Premium'; continue; }
        if (!empty($bv['cuentas'][$em]['baja'])) { $fuera[$q] = 'se dio de baja'; continue; }
        $iso = strtolower((string)($b['address']['country_iso'] ?? ($b['address']['country'] ?? '')));
        $aj = $ctas[$em] ?? (preg_match('/^[a-z]{2}$/', $iso) ? ['_pais' => $iso] : null);
        if ($aj === null) { $fuera[$q] = 'sin cuenta ni país'; continue; }
        $pa = bv_pais($aj); if ($pa === 'br' || $pa === 'en') { $fuera[$q] = $pa === 'br' ? 'Brasil' : 'inglés'; continue; }
        $out[$em] = $aj;
    }
    return [$out, $fuera];
}
function ab_datos_correr($enviar) {
    [$l, $fuera] = ab_datos();
    if (!$enviar) { $k = array_key_first($l);
        return ['ok' => true, 'n' => count($l), 'destinos' => array_map(fn($em) => substr($em, 0, 3) . '… (' . bv_pais($l[$em]) . ')', array_keys($l)), 'fuera' => $fuera,
                'ejemplo' => $k ? ab_texto('ejemplo@correo.com', $l[$k], 'recupero') : null]; }
    $out = [];
    foreach (array_slice($l, 0, 20, true) as $em => $aj) {
        if (!mail_masivo_ok(true)) { $out[] = 'sin_cupo'; break; }
        [$as, $tx] = ab_texto($em, $aj, 'recupero'); [$tx, $ht] = ms_preparar($tx, 'abandono_datos', $em);
        $r = (bool)enviar_mail($em, $as, $tx, 'Alerta Sur', $ht); if ($r) ms_enviado('abandono_datos');
        con_archivo('mail_abandono.json', function ($d) use ($em, $r, $aj) { $d[$em] = ['t' => time(), 'ok' => $r, 'tipo' => 'datos', 'slug' => bv_valor($aj['c'] ?? '')]; return [$d, true]; });
        $out[] = $r ? 'ok' : 'fallo';
    }
    return ['ok' => true, 'resultado' => $out, 'quedan' => max(0, count($l) - 20)];
}

/* Para /admin/: cuántos abandonos hay en espera, quién recibiría qué ahora y ejemplos de texto. */
function ab_vista() {
    $ya = ab_leer('mail_abandono.json'); $d = ab_destinos();
    $ej = function ($tipo, $pais) { $aj = ['c' => $pais === 'br' ? 'portoalegre' : 'rosario'];
        return ab_texto('ejemplo@correo.com', $aj, $tipo, ['aviso' => ['r' => 2, 'nivel' => 'naranja', 'desde' => time() - 3600, 'hasta' => time() + 5 * 3600, 'titulo_es' => 'Tormentas fuertes — alerta naranja', 'titulo_pt' => 'Tempestade — aviso laranja']]); };
    return ['ok' => true, 'en_espera' => count(ab_abandonos()), 'ahora' => array_map(fn($x) => ['quien' => substr($x[0], 0, 3) . '…', 'tipo' => $x[1], 'ciudad' => bv_valor($x[2]['c'] ?? '')], $d),
            'enviados' => array_map(fn($x) => ['t' => $x['t'], 'ok' => $x['ok'], 'tipo' => $x['tipo'] ?? '', 'ciudad' => $x['slug'] ?? ''], array_values($ya)),
            'ejemplos' => ['tormenta_es' => $ej('tormenta', 'ar'), 'tormenta_pt' => $ej('tormenta', 'br'), 'recupero_es' => $ej('recupero', 'ar'), 'recupero_pt' => $ej('recupero', 'br')]];
}

/* CLI (agentes.sh, cada 10 min): de a 4, solo de 8 a 22 h. "ver" muestra la vista sin mandar. */
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    if (($argv[1] ?? '') === 'ver') { echo json_encode(ab_vista(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n"; exit; }
    $n = count(ab_destinos()); if (!$n) { echo "abandono: nada que mandar\n"; exit; }
    if (!ab_horario()) { echo "abandono: $n en espera (fuera de horario, 8 a 22 h)\n"; exit; }
    if (!mail_masivo_ok(true)) { echo "abandono: $n en espera de cupo del correo\n"; exit; }
    $r = ab_correr(4); echo "abandono: {$r['enviados']} ok, {$r['fallidos']} fallo, " . ($n - $r['enviados']) . " pendientes\n";
    if (!$r['enviados'] && $r['fallidos']) exit(3);
}
