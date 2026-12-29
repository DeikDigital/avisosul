<?php
/* Aviso Sul / Alerta Sur — alerta a la gente cuando el satélite ve granizo en vivo, aunque no haya aviso oficial
   (pedido de Deik, 12/12/2026: "no puede volver a suceder").
   Lo corre agentes.sh cada 10 minutos, antes de WhatsApp y push:
     1. Mira los rayos y tormentas de GOES-19 (api/rayos.php, datos de agente_rayos.py) y arma un "aviso de granizo en vivo"
        por ciudad. Mismo criterio que la sala (ciudades_fuertes de #53):
          - granizo encima: tormenta con granizo (gv >= 2) sobre la ciudad y rayos a menos de 30 km → naranja (gv 3 → rojo);
          - tormenta fuerte (gv.f >= 2, 24/12/2026): la tormenta es intensa y está encima o llega en 90 min o menos, pero todavía no
            hay muchos rayos justo ahí con una nube muy fría (filtro de agente_rayos.py) → naranja, y el texto no dice granizo.
            Si después se cumple el filtro, es un episodio nuevo y sale el aviso de granizo.
          - en EE.UU., Canadá y Sudáfrica no hay filtro: una celda con granizo (gr >= 2) que llega en 90 min o menos avisa como antes.
        Un episodio dura mientras se siga viendo y hasta 90 minutos después de la última vez (mismo id: no se repite).
     2. Deja esos avisos en vivo/datos/granizo_vivo.json con la misma forma que los oficiales (id, nivel, titulo_es/pt,
        desde, hasta, poligonos = círculo de 20 km). Con eso:
          - push.php los manda como un aviso más ("🧊 Granizo en vivo…"), a todos los que siguen la ciudad, una vez por episodio;
          - agente_whatsapp.py los manda por WhatsApp a Premium (plantilla de siempre), una vez por episodio.
        Los dos respetan las alarmas y el silencio de cada uno, igual que con los avisos oficiales. El texto dice que no es oficial.
     3. Correo a las cuentas cuya ciudad es esa (salvo Premium con WhatsApp activo, a quien ya le llegó por ahí, y quien se dio
        de baja de los mails). Uno por persona por día (desde el 28/12/2026, por el cupo de Brevo); otro solo si la alerta sube de nivel. Primero las rojas.
        Desde el 15/12/2026 las alertas van ANTES que el marketing: usan mail_alerta_ok (todo el cupo de Brevo salvo lo de los
        códigos) y, mientras haya alertas en espera, los mails de venta frenan (alertas_cola.json, ver mail_masivo_ok).
        El tope diario propio no baja de GV_MAIL_TOPE_MIN aunque la configuración diga menos (el 14/12 estaba en 100 y quedaron
        30 cuentas sin aviso en plena tormenta). El mail cierra con UN botón al Premium anual (el momento de la alerta es
        cuando más sentido tiene comprarlo).
     4. Anota cada episodio para preguntar "¿Cayó granizo?" cuando pasa la tormenta (api/cayo.php).
     5. Anota en alertas_registro.json cuántos mails salieron por episodio y cuántos quedaron esperando.
   Configuración (opcional): datos_privados/granizo_vivo.json {"activo":true,"push":true,"whatsapp":true,"mail":true,"mail_tope_dia":250}.
   Todo prendido por defecto. Estado: datos_privados/granizo_vivo_estado.json.
   php api/granizo_vivo.php --prueba   muestra qué detecta y a quién le escribiría, sin escribir ni mandar nada. */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/rayos.php';
if (!defined('BV_LIB')) define('BV_LIB', 1);
require_once __DIR__ . '/cayo.php';
require_once __DIR__ . '/bienvenida.php';   // solo funciones: link de baja, país de la cuenta

const GV_RESTO = 90 * 60;   // el episodio sigue vigente 90 min después de la última detección
const GV_KM = 20;           // radio del contorno alrededor de la ciudad
const GV_MAIL_CORRIDA = 40; // correos por vuelta (cada envío tarda ~1 s; el paso tiene 120 s en agentes.sh)
const GV_MAIL_TOPE_MIN = 250; // el tope diario de mails de granizo no baja de esto (alertas antes que marketing, 15/12/2026)
const GV_MAIL_PERSONA = 1;  // correos de granizo por persona por día; otro más solo si la alerta sube de nivel (28/12/2026)
const GV_MAIL_VIEJO = 2 * 3600;   // un mail de alerta que no salió en 2 h desde que empezó el episodio ya no se manda (cupo de Brevo)
function gv_rango($a) { return ($a['nivel'] ?? '') === 'rojo' ? 3 : (empty($a['fuerte']) ? 2 : 1); }   // 3 rojo, 2 granizo, 1 tormenta fuerte

function gv_cfg() {
    $f = dir_privado() . '/granizo_vivo.json'; $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    $c = $c + ['activo' => true, 'push' => true, 'whatsapp' => true, 'mail' => true, 'mail_tope_dia' => GV_MAIL_TOPE_MIN];
    $c['mail_tope_dia'] = max(GV_MAIL_TOPE_MIN, (int)$c['mail_tope_dia']);
    return $c;
}
function gv_dir_datos() { $r = dirname(__DIR__); return getenv('AVISOSUL_VIVO') ? getenv('AVISOSUL_VIVO') . '/datos' : (is_dir("$r/vivo/datos") ? "$r/vivo/datos" : "$r/datos"); }
function gv_ciudades() {
    static $c = null;
    if ($c === null) { $c = []; foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $x) $c[$x['slug']] = $x; }
    return $c;
}
function gv_circulo($la, $lo, $km = GV_KM) {
    $p = []; $k = cos(deg2rad($la)) ?: 1;
    for ($i = 0; $i < 16; $i++) { $a = 2 * M_PI * $i / 16; $p[] = [round($la + $km * cos($a) / 111, 4), round($lo + $km * sin($a) / (111 * $k), 4)]; }
    return $p;
}
/* Ciudades con granizo o tormenta fuerte en vivo ahora: [slug => ['cl' => 'granizo'|'fuerte', 'niv' => 2|3, 'tipo' => 'encima'|'llega',
   'min' => minutos, 'km' => km de los rayos, 'c10' => rayos a 10 km, 'k' => temperatura de la nube]]. */
function gv_detectar($ry, $ahora) {
    if (!$ry || $ahora - (int)($ry['ultimo'] ?? 0) > 20 * 60) return [];   // datos viejos: no inventamos granizo
    $C = gv_ciudades(); $out = [];
    foreach ((array)($ry['ciudades'] ?? []) as $s => $y) {
        if (!isset($C[$s])) continue;
        $km = isset($y['km']) ? (float)$y['km'] : null;
        $cerca = $km !== null && $km <= 30 && (int)($y['n15'] ?? 0) > 0;
        $gv = (int)($y['gv']['n'] ?? 0); $gmin = (int)($y['gv']['min'] ?? 999); $ll = (array)($y['llega'] ?? []);
        $f = (int)($y['gv']['f'] ?? 0); $mas = ['km' => $km, 'c10' => $y['gv']['c10'] ?? null, 'k' => $y['gv']['k'] ?? null];
        if ($gv >= 2 && $gmin === 0 && $cerca) $out[$s] = ['cl' => 'granizo', 'niv' => $gv >= 3 ? 3 : 2, 'tipo' => 'encima', 'min' => 0] + $mas;
        elseif ($f >= 2 && $gmin === 0 && $cerca) $out[$s] = ['cl' => 'fuerte', 'niv' => 2, 'tipo' => 'encima', 'min' => 0] + $mas;
        elseif ((int)($ll['gr'] ?? 0) >= 2 && (int)($ll['min'] ?? 999) <= 90) $out[$s] = ['cl' => $f ? 'fuerte' : 'granizo', 'niv' => 2, 'tipo' => 'llega', 'min' => max(5, (int)$ll['min'])] + $mas;
    }
    return $out;
}
function gv_titulos($c, $e) {
    $n = $c['nombre'];
    $sat = [' (satélite, no oficial)', ' (satélite, não oficial)', ' (satellite, not official)'];
    if (($e['cl'] ?? 'granizo') === 'fuerte') $t = $e['tipo'] === 'encima'
        ? ["Tormenta fuerte con rayos sobre $n", "Tempestade forte com raios sobre $n", "Strong thunderstorm over $n"]
        : ["Tormenta fuerte con rayos llegando a $n en ~{$e['min']} min", "Tempestade forte com raios chegando a $n em ~{$e['min']} min", "Strong thunderstorm reaching $n in ~{$e['min']} min"];
    else $t = $e['tipo'] === 'encima'
        ? ["Granizo en vivo sobre $n", "Granizo ao vivo sobre $n", "Live hail over $n"]
        : ["Tormenta con granizo llegando a $n en ~{$e['min']} min", "Tempestade com granizo chegando a $n em ~{$e['min']} min", "Hailstorm reaching $n in ~{$e['min']} min"];
    return array_map(fn($x, $y) => $x . $y, $t, $sat);
}
/* Actualiza los episodios y devuelve la lista de avisos vigentes (forma de aviso oficial + gv, slug, tipo). */
function gv_ronda($prueba, $ahora) {
    $det = gv_detectar(rayos_todos(), $ahora); $C = gv_ciudades();
    $anota = [];
    $fn = function ($d) use ($det, $C, $ahora, &$anota) {
        $ep = (array)($d['ep'] ?? []);
        foreach ($det as $s => $e) {
            $x = $ep[$s] ?? null;
            $fresco = $x && (int)$x['ult'] >= $ahora - GV_RESTO; $cl = $x['e']['cl'] ?? 'granizo';
            /* ya se avisó granizo y ahora solo se ve la tormenta: ni se alarga el aviso de granizo ni sale otro más suave ("sigue" = la última vez que se vio) */
            if ($x && $e['cl'] === 'fuerte' && $cl === 'granizo' && max((int)$x['ult'], (int)($x['sigue'] ?? 0)) >= $ahora - GV_RESTO) $x['sigue'] = $ahora;
            else {
                if ($fresco && $e['cl'] === 'granizo' && $cl === 'fuerte') { $anota[$x['id']] = ['sube' => 1, 's' => $s, 'cl' => $cl, 'desde' => (int)$x['desde']]; $fresco = false; }   // pasó de tormenta fuerte a granizo: aviso nuevo
                if (!$fresco) $x = ['id' => 'gv:' . $s . ':' . gmdate('YmdHi', $ahora), 'desde' => $ahora, 'niv' => 0];
                $x['ult'] = $ahora; $x['niv'] = max((int)$x['niv'], $e['niv']); $x['e'] = $e;
            }
            $ep[$s] = $x;
            $anota[$x['id']] = ['s' => $s, 'cl' => $x['e']['cl'] ?? 'granizo', 'niv' => $x['niv'], 'desde' => (int)$x['desde'], 'c10' => $e['c10'], 'k' => $e['k']];
        }
        $av = [];
        foreach ($ep as $s => $x) {
            if (max((int)$x['ult'], (int)($x['sigue'] ?? 0)) < $ahora - GV_RESTO || !isset($C[$s])) { unset($ep[$s]); continue; }
            if ((int)$x['ult'] < $ahora - GV_RESTO) continue;   // el aviso de granizo venció, aunque la tormenta siga
            [$tes, $tpt, $ten] = gv_titulos($C[$s], $x['e']); $fu = ($x['e']['cl'] ?? 'granizo') === 'fuerte';
            $av[] = ['id' => $x['id'], 'slug' => $s, 'gv' => 1, 'fuerte' => $fu ? 1 : 0, 'tipo' => $x['e']['tipo'], 'nivel' => $x['niv'] >= 3 ? 'rojo' : 'naranja',
                     'evento' => $fu ? 'tormenta' : 'granizo', 'titulo_es' => $tes, 'titulo_pt' => $tpt, 'titulo_en' => $ten, 'fuente' => 'GOES-19 (satélite, no oficial)',
                     'desde' => gmdate('c', (int)$x['desde']), 'hasta' => gmdate('c', (int)$x['ult'] + GV_RESTO),
                     'poligonos' => [gv_circulo($C[$s]['lat'], $C[$s]['lon'])]];
        }
        $d['ep'] = $ep;
        return [$d, $av];
    };
    if ($prueba) { $f = dir_privado() . '/granizo_vivo_estado.json'; [, $av] = $fn(file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []); return $av; }
    $av = con_archivo('granizo_vivo_estado.json', $fn);
    cayo_anotar($anota, $ahora);
    $dd = gv_dir_datos(); if (!is_dir($dd)) @mkdir($dd, 0755, true);
    file_put_contents("$dd/granizo_vivo.json.tmp", json_encode(['t' => $ahora, 'avisos' => $av], JSON_UNESCAPED_UNICODE)); rename("$dd/granizo_vivo.json.tmp", "$dd/granizo_vivo.json");
    return $av;
}
/* Avisos de granizo en vivo vigentes de una ciudad (lo usa push.php). */
function gv_avisos_de($slug) {
    static $m = null;
    if ($m === null) {
        $m = []; $cfg = gv_cfg(); if (empty($cfg['activo']) || empty($cfg['push'])) return [];
        $j = json_decode(@file_get_contents(gv_dir_datos() . '/granizo_vivo.json') ?: '{}', true) ?: [];
        if (time() - (int)($j['t'] ?? 0) > 30 * 60) return [];   // la tarea no corrió hace rato: nada viejo
        foreach ((array)($j['avisos'] ?? []) as $a) if (strtotime($a['hasta'] ?? '') > time()) $m[$a['slug']][] = $a;
    }
    return $m[$slug] ?? [];
}

/* ---- correo ---- */
function gv_correo($em, $pais, $a, $c) {
    $es = $pais !== 'br'; $marca = $es ? 'Alerta Sur' : 'Aviso Sul'; $n = $c['nombre']; $link = 'https://avisosul.com/' . $a['slug'] . '/';
    $rojo = $a['nivel'] === 'rojo'; $encima = $a['tipo'] === 'encima'; $fu = !empty($a['fuerte']);
    $cy = 'https://avisosul.com/vista/?c=' . $a['slug'] . '&cayo=' . rawurlencode($a['id']);   // "¿Cayó granizo?" (api/cayo.php)
    $qes = $fu ? 'una tormenta fuerte con muchos rayos' : 'una tormenta con granizo'; $qpt = $fu ? 'uma tempestade forte com muitos raios' : 'uma tempestade com granizo';
    $pm = 'https://avisosul.com/app/?utm_source=mail&utm_medium=email&utm_campaign=granizo_vivo&utm_content=' . $a['slug'] . '#premium';
    $bt = $es ? 'Quiero Premium anual' : 'Quero o Premium anual';
    $as = ($rojo ? '🔴 ' : '🟠 ') . ($es ? ($encima ? ($fu ? "Tormenta fuerte sobre $n" : "Granizo ahora sobre $n") : ($fu ? "Se acerca una tormenta fuerte a $n" : "Se acerca una tormenta con granizo a $n"))
                                          : ($encima ? ($fu ? "Tempestade forte sobre $n" : "Granizo agora sobre $n") : ($fu ? "Uma tempestade forte está chegando a $n" : "Uma tempestade com granizo está chegando a $n")));
    $tx = $es
        ? "Hola,\n\nEl satélite está viendo " . ($encima ? "$qes sobre $n ahora." : "$qes que va hacia $n.") . "\n\n"
          . "• Guardá el auto bajo techo si podés.\n• Alejate de las ventanas y no salgas mientras pase.\n• Entrá plantas y objetos sueltos.\n\n"
          . "Mirá el radar en vivo: $link\n\nCuando pase, contanos si cayó granizo. Es un toque y mejora los próximos avisos: $cy\n\nEs una detección del satélite (GOES-19), no un aviso oficial del servicio meteorológico.\n\n"
          . "Con Premium anual te avisamos por WhatsApp en la próxima, aunque no abras la app, también para tu familia y cuando la tormenta está a pocos kilómetros.\n$bt: $pm\n\n"
          . "Servicio independiente y no oficial: no reemplaza a Defensa Civil. Emergencias: 911.\n\n—\n$marca · avisosul.com\nTe escribimos porque tenés una cuenta con $n como ciudad. Para no recibir más mails: " . bv_link_baja($em)
        : "Olá,\n\nO satélite está vendo " . ($encima ? "$qpt sobre $n agora." : "$qpt indo para $n.") . "\n\n"
          . "• Guarde o carro na garagem se puder.\n• Fique longe das janelas e não saia enquanto passa.\n• Recolha plantas e objetos soltos.\n\n"
          . "Veja o radar ao vivo: $link\n\nQuando passar, conte se caiu granizo. É um toque e melhora os próximos avisos: $cy\n\nÉ uma detecção do satélite (GOES-19), não um aviso oficial.\n\n"
          . "Com o Premium anual avisamos pelo WhatsApp na próxima, mesmo sem abrir o app, também para a sua família e quando a tempestade está a poucos quilômetros.\n$bt: $pm\n\n"
          . "Serviço independente e não oficial: não substitui a Defesa Civil (199) nem os Bombeiros (193).\n\n—\n$marca · avisosul.com\nVocê recebe este e-mail porque tem uma conta com $n como cidade. Para não receber mais e-mails: " . bv_link_baja($em);
    return [$as, $tx, $marca, $bt];
}
function gv_cola($n) { @file_put_contents(dir_privado() . '/alertas_cola.json', json_encode(['n' => (int)$n, 't' => time()])); }
function gv_mails($av, $prueba, $ahora) {
    $cfg = gv_cfg(); if (empty($cfg['mail']) || !$av) { if (!$prueba) gv_cola(0); return 'mail apagado o sin granizo'; }
    if (!$prueba && !mail_alerta_ok()) { gv_cola(0); return 'mail: sin cupo de Brevo (solo queda la reserva para códigos)'; }
    $C = gv_ciudades(); $P = dir_privado(); $leer = fn($n) => json_decode(@file_get_contents("$P/$n") ?: '{}', true) ?: [];
    $prem = $leer('premium.json'); $bv = $leer('bienvenida.json'); $wa = [];
    if (!wa_caido()) foreach ($leer('whatsapp_inscritos.json') as $x) if (($x['estado'] ?? '') === 'ativo' && !empty($x['email'])) $wa[strtolower($x['email'])] = 1;
    $por = []; foreach ($av as $a) $por[$a['slug']][] = $a;   // ciudades con granizo
    $ctas = [];
    foreach ($leer('cuentas.json') as $em => $c) $ctas[strtolower($em)] = (array)($c['ajustes'] ?? []);
    foreach ($leer('cuentas_nv.json') as $x) { $em = strtolower((string)($x['email'] ?? '')); if ($em && !isset($ctas[$em])) $ctas[$em] = (array)($x['ajustes'] ?? []); }
    $est = $leer('granizo_vivo_estado.json'); $hoy = gmdate('Y-m-d', $ahora - 3 * 3600);
    $usados = (($est['mdia'] ?? '') === $hoy) ? (int)($est['mn'] ?? 0) : 0; $tope = max(0, (int)$cfg['mail_tope_dia']);
    $cola = []; $ncta = [];
    foreach ($ctas as $em => $aj) {
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || !empty($bv['cuentas'][$em]['baja'])) continue;
        $s = bv_valor($aj['c'] ?? ''); if (!isset($por[$s])) continue;
        $ncta[$s] = ($ncta[$s] ?? 0) + 1;
        if ((int)($prem[$em]['hasta'] ?? 0) > $ahora && !empty($wa[$em])) continue;   // Premium con WhatsApp: ya le llegó por ahí
        $p = $est['m'][$em] ?? []; if (($p['dia'] ?? '') !== $hoy) $p = [];
        foreach ($por[$s] as $a) if (empty($p['ids'][$a['id']])) {
            // 28/12/2026 (cupo de Brevo): un mail por persona por día; otro solo si la alerta sube de nivel (tormenta fuerte → granizo → rojo)
            $rk = gv_rango($a);
            if (strtotime($a['desde'] ?? '') < $ahora - GV_MAIL_VIEJO) continue;   // 29/12/2026: si esperó más de 2 h por cupo, ya llega tarde: no se manda
            if (!empty($p['n']) && $rk <= (int)($p['niv'] ?? 3)) continue;
            $cola[] = [$rk, $em, $a, bv_pais($aj)]; break; }   // primero las rojas, después granizo, después tormenta fuerte
    }
    usort($cola, fn($x, $y) => $y[0] <=> $x[0]);
    $ok = 0; $mal = 0; $salen = array_slice($cola, 0, max(0, min(GV_MAIL_CORRIDA, $tope - $usados)));
    if (!$prueba) gv_cola($usados < $tope ? count($cola) : 0);   // los mails de venta esperan mientras haya alertas por salir
    $reg = []; foreach ($av as $a) $reg[$a['id']] = ['slug' => $a['slug'], 'titulo' => $a['titulo_es'], 'nivel' => $a['nivel'], 'mail' => 0, 'mail_espera' => 0, 'cuentas' => 0];
    foreach ($cola as [, , $a]) $reg[$a['id']]['mail_espera']++;
    foreach ($reg as $id => $x) $reg[$id]['cuentas'] = $ncta[$x['slug']] ?? 0;
    foreach ($salen as [$niv, $em, $a, $pais]) {
        [$as, $tx, $marca, $bt] = gv_correo($em, $pais, $a, $C[$a['slug']]);
        if ($prueba) { echo "prueba mail → " . substr($em, 0, 3) . "…: $as\n"; $ok++; continue; }
        if (!mail_alerta_ok()) break;
        [$t2, $ht] = ms_preparar($tx, 'granizo_vivo', $em); $ht = ms_boton($ht, $bt);
        $r = (bool)enviar_mail($em, $as, $t2, $marca, $ht);
        if ($r) { ms_enviado('granizo_vivo'); $reg[$a['id']]['mail']++; $reg[$a['id']]['mail_espera']--; }
        con_archivo('granizo_vivo_estado.json', function ($d) use ($em, $a, $hoy, $r) {
            if (($d['mdia'] ?? '') !== $hoy) { $d['mdia'] = $hoy; $d['mn'] = 0; }
            $p = $d['m'][$em] ?? []; if (($p['dia'] ?? '') !== $hoy) $p = ['dia' => $hoy, 'n' => 0, 'ids' => []];
            if ($r) { $p['ids'][$a['id']] = time(); $p['n']++; $d['mn']++; $p['niv'] = max((int)($p['niv'] ?? 0), gv_rango($a)); if (!empty($a['fuerte'])) $p['nf'] = ($p['nf'] ?? 0) + 1; }   // si falla, se reintenta en la próxima vuelta
            $d['m'][$em] = $p; return [$d, true];
        });
        $r ? $ok++ : $mal++;
        if ($mal >= 3 && !$ok) break;
    }
    if (!$prueba) { alertas_registrar($reg); gv_cola(($usados + $ok < $tope) ? max(0, count($cola) - $ok) : 0); }
    return "mail: $ok enviados, $mal fallidos, " . max(0, count($cola) - $ok - $mal) . ' en espera';
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $prueba = in_array('--prueba', $argv, true); $ahora = time();
    if (empty(gv_cfg()['activo'])) { echo "granizo_vivo: apagado\n"; exit; }
    $av = gv_ronda($prueba, $ahora);
    echo 'granizo_vivo: ' . count($av) . ' ciudades' . ($av ? ' (' . implode(', ', array_map(fn($a) => $a['slug'] . ' ' . ($a['fuerte'] ? 'tormenta' : $a['nivel']) . ' ' . $a['tipo'], $av)) . ')' : '') . ' · ' . gv_mails($av, $prueba, $ahora) . "\n";
}
