<?php
/* Aviso Sul / Alerta Sur — alertas por correo para cuentas registradas (Deik, 11/12/2026).
   Ruteo por plan y canal:
     - Gratis: los avisos oficiales de su ciudad llegan por correo; las alertas rojas, además, por WhatsApp si se anotó
       (con WhatsApp activo, la roja no se repite por correo).
     - Premium con WhatsApp activo: todo por WhatsApp (agente_whatsapp.py); acá no se le escribe.
     - Premium sin WhatsApp: también por correo, hasta que lo active.
   Lo corre agentes.sh cada 10 minutos, después de WhatsApp y antes de los mails de venta, para que las alertas usen el
   cupo primero. Topes: "tope_dia" correos de alerta por día en total (150 por defecto: Brevo tiene 250 por día para todo,
   códigos y remarketing incluidos, y Deik pidió no subirlo), "por_persona" por día (3; las
   rojas no cuentan), y nunca se come la reserva del buzón para códigos (mail_masivo_ok). Cuando no alcanza el cupo,
   salen primero las rojas, después las naranjas y al final las amarillas. Un correo por persona por corrida.
   Configuración: datos_privados/alertas_mail.json {"activo": true, "tope_dia": 150, "por_persona": 3}. Apagado por defecto.
   Estado: datos_privados/alertas_mail_estado.json. Baja: GET ?baja=EMAIL&k=FIRMA (link al pie de cada correo).
   php api/alertas_mail.php --prueba   muestra lo que mandaría sin enviar. */
require_once __DIR__ . '/_comun.php';

function am_cfg() { $f = dir_privado() . '/alertas_mail.json'; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function am_clave() { $f = dir_privado() . '/alertas_mail_clave.txt'; if (!file_exists($f)) file_put_contents($f, bin2hex(random_bytes(16))); return trim(file_get_contents($f)); }
function am_firma($em) { return substr(hash_hmac('sha256', strtolower($em), am_clave()), 0, 20); }
function am_link_baja($em) { return 'https://avisosul.com/api/alertas_mail.php?baja=' . rawurlencode($em) . '&k=' . am_firma($em); }
function am_valor($v) { return is_string($v) ? trim($v, "\" \t\n") : ''; }
function am_leer($n) { $f = dir_privado() . '/' . $n; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function am_nivel($a) { return ['rojo' => 3, 'naranja' => 2][$a['nivel'] ?? ''] ?? 1; }

/* ---- baja desde el link del correo ---- */
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/html; charset=utf-8');
    $em = strtolower(trim((string)($_GET['baja'] ?? '')));
    if (!$em || !hash_equals(am_firma($em), (string)($_GET['k'] ?? ''))) { http_response_code(400); echo '<p>Link inválido / Link inválido.</p>'; exit; }
    con_archivo('alertas_mail_estado.json', function ($d) use ($em) { $d['p'][$em]['baja'] = time(); return [$d, true]; });
    echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font-family:system-ui;max-width:520px;margin:40px auto;padding:0 16px">'
       . '<h2>Listo / Pronto</h2><p>No te vamos a mandar más alertas por correo. Las alertas en la app siguen funcionando.</p>'
       . '<p>Você não vai mais receber alertas por e-mail. Os avisos no app continuam funcionando.</p><p><a href="/">avisosul.com</a></p>';
    exit;
}

/* Correo de una persona: [asunto, texto]. $avs: avisos nuevos de su ciudad, el más grave primero. */
function am_correo($em, $pais, $ciudad, $slug, $avs) {
    $es = $pais !== 'br'; $marca = $es ? 'Alerta Sur' : 'Aviso Sul';
    $col = $es ? [3 => 'roja', 2 => 'naranja', 1 => 'amarilla'] : [3 => 'vermelho', 2 => 'laranja', 1 => 'amarelo'];
    $a = $avs[0]; $n = am_nivel($a);
    $as = ($n === 3 ? '🔴 ' : ($n === 2 ? '🟠 ' : '🟡 ')) . ($es ? "Alerta {$col[$n]} en $ciudad: " : "Alerta {$col[$n]} em $ciudad: ") . ($a[$es ? 'titulo_es' : 'titulo_pt'] ?? '');
    $l = [];
    foreach ($avs as $x) {
        $h = strtotime($x['hasta'] ?? ''); $hs = $h ? (new DateTime('@' . $h))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m H:i') : '';
        $l[] = '• ' . ($x[$es ? 'titulo_es' : 'titulo_pt'] ?? '') . ($hs ? ($es ? " (hasta el $hs)" : " (até $hs)") : '');
    }
    $fuente = ['ar' => 'SMN', 'br' => 'INMET', 'uy' => 'INUMET', 'py' => 'DMH', 'bo' => 'SENAMHI'][$pais] ?? ($es ? 'el servicio oficial' : 'o serviço oficial');
    $link = "https://avisosul.com/$slug/";
    $tx = $es
        ? "Hola,\n\nHay un aviso oficial del $fuente para $ciudad:\n\n" . implode("\n", $l) . "\n\nMirá el mapa en vivo y qué hacer: $link\n\n"
          . "Con Premium te avisamos por WhatsApp, también por otros lugares y cuando la tormenta está a pocos kilómetros: https://avisosul.com/app/#premium\n\n"
          . "Servicio independiente y no oficial: no reemplaza a Defensa Civil. Emergencias: 911.\n\n—\n$marca · avisosul.com\nTe escribimos porque tenés una cuenta con $ciudad como ciudad. Para no recibir más alertas por correo: " . am_link_baja($em)
        : "Olá,\n\nHá um aviso oficial do $fuente para $ciudad:\n\n" . implode("\n", $l) . "\n\nVeja o mapa ao vivo e o que fazer: $link\n\n"
          . "Com o Premium avisamos pelo WhatsApp, também em outros lugares e quando a tempestade está a poucos quilômetros: https://avisosul.com/app/#premium\n\n"
          . "Serviço independente e não oficial: não substitui a Defesa Civil (199) nem os Bombeiros (193).\n\n—\n$marca · avisosul.com\nVocê recebe este e-mail porque tem uma conta com $ciudad como cidade. Para não receber mais alertas por e-mail: " . am_link_baja($em);
    return [$as, $tx, $marca];
}

function am_ronda($prueba) {
    $cfg = am_cfg();
    if (!$prueba && empty($cfg['activo'])) { echo "alertas_mail: apagado\n"; return; }
    $tope = max(0, (int)($cfg['tope_dia'] ?? 150)); $porp = max(1, (int)($cfg['por_persona'] ?? 3));
    $raiz = dirname(__DIR__); $dd = getenv('AVISOSUL_VIVO') ? getenv('AVISOSUL_VIVO') . '/datos' : (is_dir("$raiz/vivo/datos") ? "$raiz/vivo/datos" : "$raiz/datos");   // AVISOSUL_VIVO: pruebas
    $ciu = []; foreach (json_decode(@file_get_contents("$raiz/ciudades.json") ?: '[]', true) ?: [] as $c) $ciu[$c['slug']] = $c;
    $ctas = am_leer('cuentas.json'); $prem = am_leer('premium.json'); $ins = am_leer('whatsapp_inscritos.json'); $bv = am_leer('bienvenida.json');
    $wa = []; foreach ($ins as $x) if (($x['estado'] ?? '') === 'ativo' && !empty($x['email'])) $wa[strtolower($x['email'])] = true;
    $est = am_leer('alertas_mail_estado.json'); $hoy = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
    $usados = (($est['dia'] ?? '') === $hoy) ? (int)($est['n'] ?? 0) : 0;
    $ahora = time(); $avs_c = [];
    $cola = [];   // [nivel máximo, email, slug, avisos]
    foreach ($ctas as $em => $c) {
        $em = strtolower((string)$em); if (!filter_var($em, FILTER_VALIDATE_EMAIL)) continue;
        $p = $est['p'][$em] ?? [];
        if (!empty($p['baja']) || !empty($bv['cuentas'][$em]['baja'])) continue;            // pidió no recibir correos
        $premium = (int)($prem[$em]['hasta'] ?? 0) > $ahora; $con_wa = !empty($wa[$em]);
        if ($premium && $con_wa) continue;                                                    // Premium con WhatsApp: todo por ahí
        $slug = preg_replace('/[^a-z0-9]/', '', am_valor($c['ajustes']['c'] ?? '')); if (!$slug || !isset($ciu[$slug])) continue;
        if (!in_array($ciu[$slug]['pais'] ?? '', ['ar', 'br', 'uy', 'py', 'bo'], true)) continue;
        if (!isset($avs_c[$slug])) {
            $j = json_decode(@file_get_contents("$dd/$slug.json") ?: '{}', true) ?: [];
            $avs_c[$slug] = array_values(array_filter($j['avisos'] ?? [], function ($a) use ($ahora) {
                $h = strtotime($a['hasta'] ?? ''); $d = strtotime($a['desde'] ?? '') ?: 0; return $h && $h > $ahora && $d <= $ahora + 6 * 3600; }));
        }
        $env = (array)($p['env'] ?? []); $dia = (($p['dia'] ?? '') === $hoy) ? (int)($p['n'] ?? 0) : 0;
        $nuevos = [];
        foreach ($avs_c[$slug] as $a) {
            $id = $slug . ':' . ($a['url'] ?? '') . ':' . ($a['desde'] ?? '') . ':' . ($a['nivel'] ?? '');
            if (isset($env[$id])) continue;
            $rojo = am_nivel($a) === 3;
            if ($rojo && $con_wa) continue;                                                   // la roja ya le llega por WhatsApp
            if (!$rojo && $dia >= $porp) continue;
            $a['_id'] = $id; $nuevos[] = $a;
        }
        if (!$nuevos) continue;
        usort($nuevos, fn($x, $y) => am_nivel($y) <=> am_nivel($x));
        $cola[] = [am_nivel($nuevos[0]), $em, $slug, $nuevos];
    }
    usort($cola, fn($x, $y) => $y[0] <=> $x[0]);                                              // con poco cupo, primero las rojas
    $ok = 0; $sin_cupo = 0; $marcas = [];
    foreach ($cola as [$niv, $em, $slug, $nuevos]) {
        if ($usados >= $tope || (!$prueba && !mail_masivo_ok())) { $sin_cupo++; continue; }
        $pais = $ciu[$slug]['pais']; $nom = $ciu[$slug]['nombre'] ?? $slug;
        [$as, $tx, $marca] = am_correo($em, $pais, $nom, $slug, $nuevos);
        if ($prueba) { echo "PRUEBA -> " . substr($em, 0, 3) . "…  $as\n"; $r = true; }
        else $r = (bool)enviar_mail($em, $as, $tx, $marca);
        if (!$r) continue;
        $usados++; $ok++;
        $marcas[$em] = [array_map(fn($a) => $a['_id'], $nuevos), count(array_filter($nuevos, fn($a) => am_nivel($a) < 3))];
    }
    if (!$prueba) con_archivo('alertas_mail_estado.json', function ($d) use ($marcas, $hoy, $ok, $ahora) {
        if (($d['dia'] ?? '') !== $hoy) { $d['dia'] = $hoy; $d['n'] = 0; }
        $d['n'] += $ok;
        foreach ($marcas as $em => [$ids, $nn]) {
            $p = $d['p'][$em] ?? []; if (($p['dia'] ?? '') !== $hoy) { $p['dia'] = $hoy; $p['n'] = 0; }
            $p['n'] += $nn; $env = array_filter((array)($p['env'] ?? []), fn($t) => $t > $ahora - 4 * 86400);
            foreach ($ids as $i) $env[$i] = $ahora; $p['env'] = $env; $d['p'][$em] = $p;
        }
        return [$d, true];
    });
    echo "alertas_mail: $ok correos" . ($prueba ? ' (prueba)' : '') . ", $sin_cupo sin cupo, $usados de $tope hoy\n";
}
am_ronda(in_array('--prueba', $argv ?? [], true));
