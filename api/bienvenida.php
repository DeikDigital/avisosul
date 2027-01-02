<?php
/* Aviso Sul / Alerta Sur — secuencia de bienvenida por mail para los que crean cuenta (gratis → Premium).
   3 mails: día 0 (primeros pasos), día 2 (cómo leer una alerta), día 5 (Premium). Portugués para Brasil, español para Argentina.
   CLI (agentes.sh, cada 10 min): php api/bienvenida.php            -> manda lo que toque (máx. 20 por vuelta)
   CLI de prueba:                 php api/bienvenida.php prueba EMAIL es|pt  -> manda los 3 mails a EMAIL ya mismo
   Web:                           GET ?baja=EMAIL&k=FIRMA          -> da de baja (link al pie de cada mail)
   Estado en datos_privados/bienvenida.json. Solo cuentas creadas desde que se activó (no escribe a cuentas viejas).
   Se prende y apaga desde /admin/ (datos_privados/bienvenida_cfg.json {"activa": true|false}); arranca apagada. */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/_precios.php';

const BV_PASOS = [0 => 600, 1 => 2 * 86400, 2 => 5 * 86400];   // segundos desde que creó la cuenta
const BV_MAX = 20;

function bv_clave() {
    $f = dir_privado() . '/bienvenida_clave.txt';
    if (!file_exists($f)) file_put_contents($f, bin2hex(random_bytes(24)));
    return trim(file_get_contents($f));
}
function bv_firma($em) { return substr(hash_hmac('sha256', $em, bv_clave()), 0, 20); }
function bv_link_baja($em) { return 'https://avisosul.com/api/bienvenida.php?baja=' . rawurlencode($em) . '&k=' . bv_firma($em); }
function bv_activa() {
    $f = dir_privado() . '/bienvenida_cfg.json';
    $c = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    return ($c['activa'] ?? false) === true;   // apagada hasta que Deik la prende en /admin/
}
function bv_valor($v) { return is_string($v) ? trim($v, "\" \t\n") : ''; }
/* País e idioma de la cuenta: por la ciudad elegida; si no hay ciudad, por el idioma de la app. */
function bv_pais($aj) {
    static $ciu = null;
    if (!empty($aj['_pais']) && is_string($aj['_pais'])) return $aj['_pais'];   // país forzado (p. ej. el que cargó en Hotmart, sin cuenta)
    if ($ciu === null) { $ciu = []; foreach ((json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) ?: []) as $x) $ciu[$x['slug']] = $x['pais']; }
    $c = bv_valor($aj['c'] ?? ''); if ($c && isset($ciu[$c])) return $ciu[$c];
    $l = bv_valor($aj['lang'] ?? ''); return $l === 'es' ? 'ar' : ($l === 'en' ? 'en' : 'br');
}
function bv_premium($em) {
    $f = dir_privado() . '/premium.json'; if (!file_exists($f)) return false;
    $p = json_decode(file_get_contents($f), true) ?: []; return isset($p[$em]) && (int)($p[$em]['hasta'] ?? 0) > time();
}
/* Campaña de precio vigente hoy (para nombrarla en el mail de Premium sin inventar números). */
function bv_campana($pais) {   // la de mayor descuento de ese país (o de todos)
    $c = campana_vigente(precios_cfg(), $pais);
    return $c ? ['nombre' => $pais === 'ar' ? $c['es'] : $c['pt'], 'desc' => (int)$c['descuento'], 'hasta' => $c['hasta']] : null;
}
function bv_fecha($iso) { $p = explode('-', $iso); return count($p) === 3 ? ((int)$p[2] . '/' . (int)$p[1]) : $iso; }

/* Chile (13/12/2026): mismos mails que Uruguay, Paraguay y Bolivia, con tú en lugar de vos. */
function bv_tu($t) {
    static $d = ['Tenés' => 'Tienes', 'tenés' => 'tienes', 'hacé' => 'haz', 'Elegí' => 'Elige', 'elegí' => 'elige', 'Activá' => 'Activa', 'activá' => 'activa',
        'enterás' => 'enteras', 'Sumá' => 'Suma', 'sumá' => 'suma', 'trabajás' => 'trabajas', 'Entrá' => 'Entra', 'entrá' => 'entra', 'mirá' => 'mira', 'Mirá' => 'Mira',
        'reportalo' => 'repórtalo', 'llamá' => 'llama', 'Probalo' => 'Pruébalo', 'cancelás' => 'cancelas', 'pagás' => 'pagas', 'Miralo' => 'Míralo',
        'Activalo' => 'Actívalo', 'preferís' => 'prefieres', 'querés' => 'quieres', 'Podés' => 'Puedes', 'podés' => 'puedes', 'Usá' => 'Usa', 'usá' => 'usa',
        'Tocá' => 'Toca', 'tocá' => 'toca', 'Revisá' => 'Revisa', 'revisá' => 'revisa', 'recibís' => 'recibes', 'vos' => 'ti', 'acá' => 'aquí', 'Acá' => 'Aquí'];
    return preg_replace_callback('/(?<![\p{L}])(' . implode('|', array_keys($d)) . ')(?![\p{L}])/u', fn($m) => $d[$m[1]], $t);
}
function bv_mail($paso, $pais, $em) {
    $r = bv_mail0($paso, $pais, $em);
    return in_array($pais, ['cl', 'pe', 'ec'], true) ? [bv_tu($r[0]), bv_tu($r[1])] : $r;
}
function bv_mail0($paso, $pais, $em) {
    $baja = bv_link_baja($em);
    if (in_array($pais, ['mz', 'ao'], true)) {   // Moçambique e Angola (13/12/2026): Aviso Sul em português, alerta por previsão, Premium grátis por tempo limitado
        $org = ['mz' => 'o INAM e o INGD', 'ao' => 'o INAMET e a Proteção Civil'][$pais]; $tel = ['mz' => '119 (Polícia), 198 (Bombeiros) ou 117 (Ambulância)', 'ao' => '113 (Polícia), 115 (Bombeiros) ou 112 (emergência médica)'][$pais];
        $pie = "\n\n—\nAviso Sul · avisosul.com\nRecebe este e-mail porque criou uma conta. Se não quiser receber mais: $baja";
        if ($paso === 0) return ['A sua conta do Aviso Sul está pronta: 3 passos de 1 minuto',
"Olá,

Já tem a sua conta no Aviso Sul. Para os alertas chegarem mesmo, faça hoje estas três coisas:

1. Escolha a sua cidade. Mostramos o risco de tempestade, trovoada e granizo das próximas horas.
2. Ative as notificações. Sem elas, o alerta fica na app e não fica a saber.
3. Junte outros lugares: a casa da família, a machamba ou a fazenda, onde trabalha. Cada lugar tem os seus alertas.

Entre aqui: https://avisosul.com/app" . $pie];
        if ($paso === 1) return ['Quando vem tempestade: o que fazer',
"Olá,

O Aviso Sul avisa quando a previsão indica tempestade forte, trovoada ou granizo na sua zona. É o momento de guardar o carro, recolher o que está fora e avisar a família.

Para os avisos oficiais do seu país, siga sempre $org: na app tem o link. Se vir granizo ou vento forte, reporte na app: ajuda os vizinhos.

Em caso de emergência ligue $tel.

https://avisosul.com/app" . $pie];
        return ['Premium grátis por tempo limitado',
"Olá,

Enquanto abrimos o Aviso Sul no seu país, o Premium é grátis por tempo limitado: alertas para todos os seus lugares, o Nimbus (o assistente que explica o tempo) e sem publicidade.

Ative na app, em Premium: https://avisosul.com/app

Antes de começar a cobrança avisamos com 7 dias de antecedência. Se preferir continuar com a versão grátis, não precisa de fazer nada." . $pie];
    }
    if (in_array($pais, ['uy', 'py', 'bo', 'cl', 'pe', 'ec'], true)) {   // Chile, Perú y Ecuador desde el 13/12. Uruguay, Paraguay y Bolivia (7/12/2026): sin cobro todavía, Premium gratis por tiempo limitado
        $org = ['uy' => 'INUMET', 'py' => 'la DMH', 'bo' => 'el SENAMHI', 'cl' => 'la Dirección Meteorológica de Chile y SENAPRED', 'pe' => 'el SENAMHI y el INDECI', 'ec' => 'el INAMHI y la Secretaría de Gestión de Riesgos'][$pais]; $tel = ['uy' => '911', 'py' => '911', 'bo' => '110 (Policía) o 119 (Bomberos)', 'cl' => '133 (Carabineros), 132 (Bomberos) o 131 (Ambulancia)', 'pe' => '105 (Policía), 116 (Bomberos) o 106 (SAMU)', 'ec' => '911'][$pais];
        $pie = "\n\n—\nAlerta Sur · avisosul.com\nTe escribimos porque creaste una cuenta. Si no querés recibir más estos mails: $baja";
        if ($paso === 0) return ['Tu cuenta de Alerta Sur está lista: 3 pasos de 1 minuto',
"Hola,

Ya tenés tu cuenta en Alerta Sur. Para que las alertas te lleguen de verdad, hacé estas tres cosas hoy:

1. Elegí tu ciudad. Te mostramos los rayos del satélite en vivo y el riesgo de tormenta y granizo de las próximas horas.
2. Activá las notificaciones. Si no, el aviso queda en la app y no te enterás.
3. Sumá otros lugares: la casa de tu familia, el campo, donde trabajás. Cada lugar tiene sus propias alertas.

Entrá acá: https://avisosul.com/app" . $pie];
        if ($paso === 1) return ['Cuando ves rayos cerca: qué hacer',
"Hola,

Alerta Sur te avisa cuando hay rayos a pocos kilómetros y hacia dónde se mueve la tormenta. Ese es el momento de guardar el auto, entrar lo que esté afuera y avisar a la familia.

Para los avisos oficiales de tu país, mirá siempre a $org: en la app tenés el enlace. Si ves granizo o viento fuerte, reportalo en la app: les sirve a tus vecinos.

En una emergencia llamá al $tel.

https://avisosul.com/app" . $pie];
        $hm = json_decode(@file_get_contents(dir_privado() . '/hotmart.json') ?: '{}', true) ?: [];
        $a = (paddle_activo('us') || count($hm['checkout_usd'] ?? []) === 3) ? (precios_para('')['us']['anual'] ?? null) : null;
        if ($a) {   // desde el 10/12/2026 se cobra en dólares por Hotmart: el tercer mail ofrece la prueba de 7 días del anual
            $d = (int)($hm['prueba_dias'] ?? 0);
            $of = $d ? "Probalo $d días gratis con el plan anual. Después queda en {$a['fprecio']} por año ({$a['fmes']} por mes). Si cancelás antes del día " . ($d + 1) . ", no pagás nada." : "El plan anual queda en {$a['fprecio']} por año ({$a['fmes']} por mes).";
            return ['Premium: alertas para todos tus lugares',
"Hola,

Con Premium tenés alertas para todos tus lugares (tu casa, la de tu familia, el campo), Nimbus, el asistente que te explica el tiempo de tu zona, y la app sin publicidad.

$of

Miralo en la app, en Premium: https://avisosul.com/app/#premium" . $pie];
        }
        return ['Premium gratis por tiempo limitado',
"Hola,

Mientras abrimos Alerta Sur en tu país, Premium es gratis por tiempo limitado: alertas para todos tus lugares, Nimbus (el asistente que te explica el tiempo) y sin publicidad.

Activalo desde la app, en Premium: https://avisosul.com/app

Antes de que empiece el cobro te avisamos con 7 días de anticipación. Si preferís seguir con la versión gratis, no tenés que hacer nada." . $pie];
    }
    if (in_array($pais, ['en', 'us', 'au', 'ca', 'za', 'gb', 'ie', 'zm', 'zw', 'mw'], true)) {   // Hail Ahead, en inglés (11/12/2026): cobra en dólares (Hotmart o Paddle)
        $pie = "\n\n—\nHail Ahead · hailahead.com\nYou get this email because you created an account. To stop receiving them: $baja";
        $sos = ['gb' => 'call 999 (or 105 for a power cut)', 'ie' => 'call 112 or 999', 'au' => 'call 000 for life-threatening emergencies, or the SES on 132 500 for storm and flood help', 'za' => 'call 112 from a mobile or 10177 for ambulance and fire', 'zm' => 'call 991 (police), 992 (ambulance) or 993 (fire)', 'zw' => 'call 995 (police), 994 (ambulance), 993 (fire) or 112 from a mobile', 'mw' => 'call 997 (police), 998 (ambulance) or 999 (fire)', 'us' => 'call 911', 'ca' => 'call 911'][$pais] ?? 'call your local emergency number';
        $org = ['au' => 'the Bureau of Meteorology', 'gb' => 'the Met Office', 'ie' => 'Met Éireann', 'us' => 'the National Weather Service', 'ca' => 'Environment Canada', 'za' => 'the South African Weather Service', 'zm' => 'the Zambia Meteorological Department', 'zw' => 'the Meteorological Services Department', 'mw' => 'the Department of Climate Change and Meteorological Services'][$pais] ?? 'your national weather service';
        if ($paso === 0) return ['Your Hail Ahead account is ready: 3 one-minute steps',
"Hi,

Your Hail Ahead account is ready. To make sure the alerts actually reach you, do these three things today:

1. Pick your city. You will see live satellite lightning and the risk of storms and hail for the next hours.
2. Turn on notifications. Otherwise the alert stays inside the app and you miss it.
3. Add your other places: your family's home, the farm, where you work. Each place gets its own alerts.

Open the app: https://hailahead.com/app" . $pie];
        if ($paso === 1) return ['Lightning nearby: what to do',
"Hi,

Hail Ahead tells you when lightning is " . ($pais === 'us' ? 'a few miles' : 'a few kilometres') . " away and which way the storm is moving. That is the moment to get the car under cover, bring things inside and give your family a heads-up.

For official warnings, always check $org; the app links to them. If you see hail or strong wind, report it in the app: it helps your neighbours.

In an emergency, $sos.

https://hailahead.com/app" . $pie];
        $hm = json_decode(@file_get_contents(dir_privado() . '/hotmart.json') ?: '{}', true) ?: [];
        $a = (paddle_activo('us') || count($hm['checkout_usd'] ?? []) === 3) ? (precios_para('')['us']['anual'] ?? null) : null;
        $d = (int)($hm['prueba_dias'] ?? 0);
        $of = !$a ? 'Turn it on from the app, under Premium.' : ($d ? "Try the yearly plan free for $d days. After that it is {$a['fprecio']} a year ({$a['fmes']} a month). Cancel before day " . ($d + 1) . ' and you pay nothing.' : "The yearly plan is {$a['fprecio']} a year ({$a['fmes']} a month).");
        return ['Premium: alerts for all your places',
"Hi,

With Premium you get alerts for all your places (home, your family's house, the farm), Nimbus, the assistant that explains the weather where you are, and no ads.

$of

See it in the app, under Premium: https://hailahead.com/app/#premium" . $pie];
    }
    if ($pais === 'ar') {
        $pie = "\n\n—\nAlerta Sur · avisosul.com\nTe escribimos porque creaste una cuenta. Si no querés recibir más estos mails: $baja";
        if ($paso === 0) return ['Tu cuenta de Alerta Sur está lista: 3 pasos de 1 minuto',
"Hola,

Ya tenés tu cuenta en Alerta Sur. Para que las alertas te lleguen de verdad, hacé estas tres cosas hoy:

1. Elegí tu ciudad. Te mostramos las alertas oficiales del SMN para tu zona.
2. Activá las notificaciones. Si no, el aviso queda en la app y no te enterás.
3. Sumá otros lugares: la casa de tu mamá, el campo, donde trabajás. Cada lugar tiene sus propias alertas.

Entrá acá: https://avisosul.com/app

Un dato: el SMN emite el aviso horas antes. Esa es la ventaja para guardar el auto, cubrir lo que se pueda o avisar a la familia." . $pie];
        if ($paso === 1) return ['Amarillo, naranja o rojo: qué hacer con cada alerta',
"Hola,

Cuando te llega una alerta, el color dice qué tan fuerte puede venir:

• Amarillo: puede haber tormenta fuerte o granizo. Atento al cielo y al celular.
• Naranja: probabilidad alta de daño. Auto bajo techo, cosas del patio adentro, evitá viajar si podés.
• Rojo: fenómeno peligroso. Quedate en un lugar seguro y seguí las indicaciones oficiales.

Las alertas son las oficiales del Servicio Meteorológico Nacional; nosotros te las acercamos con qué hacer. Si ves granizo o viento fuerte, reportalo en la app: les sirve a tus vecinos.

En una emergencia llamá al 911. Defensa Civil: 103. Bomberos: 100.

https://avisosul.com/app" . $pie];
        $c = bv_campana('ar');
        $of = $c ? "\n\n{$c['nombre']}: {$c['desc']}% de descuento hasta el " . bv_fecha($c['hasta']) . '.' : '';
        return ['¿Y si la alerta te llega por WhatsApp?',
"Hola,

En la versión gratis ves las alertas en la app y te llega la notificación del celular. Pero una notificación se pierde entre otras cien.

Con Alerta Sur Premium la alerta te llega por WhatsApp, aunque no abras la app, para todos tus lugares: tu casa, la de tu mamá o tu campo. Elegís desde qué nivel querés que te avise y en qué horario.

Ves los planes y los precios acá: https://avisosul.com/planos/$of

Si preferís seguir con la versión gratis, está perfecto: las alertas oficiales en la app siguen siendo gratis." . $pie];
    }
    $pie = "\n\n—\nAviso Sul · avisosul.com\nVocê recebe este e-mail porque criou uma conta. Para não receber mais: $baja";
    if ($paso === 0) return ['Sua conta no Aviso Sul está pronta: 3 passos de 1 minuto',
"Olá,

Sua conta no Aviso Sul está criada. Para os avisos chegarem de verdade, faça estas três coisas hoje:

1. Escolha sua cidade. Mostramos os avisos oficiais do INMET para a sua região.
2. Ative as notificações. Sem elas, o aviso fica no app e você não fica sabendo.
3. Adicione outros lugares: a casa da sua mãe, o sítio, o trabalho. Cada lugar tem seus próprios avisos.

Entre aqui: https://avisosul.com/app

Um detalhe: o INMET emite o aviso horas antes. É esse tempo que dá para guardar o carro, proteger o que der ou avisar a família." . $pie];
    if ($paso === 1) return ['Amarelo, laranja ou vermelho: o que fazer em cada aviso',
"Olá,

Quando chega um aviso, a cor mostra o quanto pode ser forte:

• Amarelo: pode haver temporal ou granizo. Fique de olho no céu e no celular.
• Laranja: risco alto de estragos. Carro na garagem, objetos do quintal para dentro, evite viajar se puder.
• Vermelho: fenômeno perigoso. Fique em lugar seguro e siga as orientações oficiais.

Os avisos são os oficiais do INMET; nós levamos até você com o que fazer. Se você vir granizo ou vento forte, informe no app: ajuda seus vizinhos.

Em emergência ligue 193 (Bombeiros) ou 199 (Defesa Civil).

https://avisosul.com/app" . $pie];
    $c = bv_campana('br');
    // En Brasil cada % necesita su oferta de Hotmart: sin ella se cobra el mínimo, así que no se nombra el % de la campaña.
    $bo = (array)(precios_cfg()['br_ofertas'] ?? []);
    $of = ($c && isset($bo[(string)$c['desc']])) ? "\n\n{$c['nombre']}: {$c['desc']}% de desconto até " . bv_fecha($c['hasta']) . '.' : '';
    return ['E se o aviso chegasse no seu WhatsApp?',
"Olá,

Na versão grátis você vê os avisos no app e recebe a notificação do celular. Mas uma notificação se perde no meio de outras cem.

Com o Aviso Sul Premium o aviso chega no seu WhatsApp, mesmo sem abrir o app, para todos os seus lugares: sua casa, a da sua mãe ou o sítio. Você escolhe a partir de qual nível quer ser avisado e em que horário.

Veja os planos e preços aqui: https://avisosul.com/planos/$of

Se preferir ficar na versão grátis, tudo bem: os avisos oficiais no app continuam grátis." . $pie];
}

if (defined('BV_LIB')) return;   // incluido desde admin.php: solo funciones

/* ---- baja desde el link del mail ---- */
if (PHP_SAPI !== 'cli') {
    $em = strtolower(trim((string)($_GET['baja'] ?? '')));
    header('Content-Type: text/html; charset=utf-8');
    if (!$em || !hash_equals(bv_firma($em), (string)($_GET['k'] ?? ''))) { http_response_code(400); echo '<p>Link inválido / Link inválido.</p>'; exit; }
    con_archivo('bienvenida.json', function ($d) use ($em) { $d['cuentas'][$em]['baja'] = time(); return [$d, true]; });
    echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font-family:system-ui;max-width:520px;margin:40px auto;padding:0 16px">'
       . '<h2>Listo / Pronto</h2><p>No te vamos a mandar más estos mails. Las alertas en la app siguen funcionando.</p>'
       . '<p>Você não vai mais receber estes e-mails. Os avisos no app continuam funcionando.</p><p><a href="/">avisosul.com</a></p>';
    exit;
}

/* ---- vista: imprime los 3 mails sin mandar nada ---- */
if (($argv[1] ?? '') === 'vista') {
    $pais = ($argv[2] ?? 'es') === 'pt' ? 'br' : 'ar';
    foreach ([0, 1, 2] as $p) { [$as, $tx] = bv_mail($p, $pais, 'ejemplo@correo.com'); echo "===== Mail " . ($p + 1) . ": $as\n$tx\n\n"; }
    exit;
}
/* ---- prueba: manda los 3 mails a una dirección ---- */
if (($argv[1] ?? '') === 'prueba') {
    $em = strtolower(trim($argv[2] ?? '')); $pais = ($argv[3] ?? 'es') === 'pt' ? 'br' : 'ar';
    if (!filter_var($em, FILTER_VALIDATE_EMAIL)) { echo "email?\n"; exit(1); }
    foreach ([0, 1, 2] as $p) { [$as, $tx] = bv_mail($p, $pais, $em); echo "$p " . (enviar_mail($em, $as, $tx, $pais === 'ar' ? 'Alerta Sur' : 'Aviso Sul') ? 'ok' : 'FALLO') . "\n"; }
    exit;
}

/* ---- vuelta normal ---- */
if (!bv_activa()) { echo "bienvenida: apagada\n"; exit; }
$cuentas = json_decode(@file_get_contents(dir_privado() . '/cuentas.json'), true) ?: [];
$estado = con_archivo('bienvenida.json', function ($d) { if (empty($d['desde'])) $d['desde'] = time(); return [$d, $d]; });
$desde = (int)$estado['desde']; $env = 0; $ahora = time();
foreach ($cuentas as $em => $c) {
    if ($env >= BV_MAX) break;
    $creado = (int)($c['creado'] ?? 0);
    if ($creado < $desde || !filter_var($em, FILTER_VALIDATE_EMAIL)) continue;
    $st = $estado['cuentas'][$em] ?? []; if (!empty($st['baja'])) continue;
    $hechos = $st['p'] ?? [];
    foreach (BV_PASOS as $paso => $seg) {
        if (in_array($paso, $hechos, true) || $ahora - $creado < $seg) continue;
        if ($paso === 2 && bv_premium($em)) { $hechos[] = 2; break; }   // ya es Premium: no le vendemos
        $pais = bv_pais($c['ajustes'] ?? []);
        if (!in_array($pais, ['ar', 'br', 'uy', 'py', 'bo', 'cl', 'pe', 'ec', 'mz', 'ao', 'en', 'us', 'au', 'ca', 'za', 'gb', 'ie', 'zm', 'zw', 'mw'], true)) break;
        if (in_array($pais, ['en', 'us', 'au', 'ca', 'za', 'gb', 'ie', 'zm', 'zw', 'mw'], true) && $creado < 1797003000) break;   // inglés: solo cuentas nuevas desde el 11/12/2026 (las viejas no reciben 3 mails seguidos)   // otro país: sin mails
        [$as, $tx] = bv_mail($paso, $pais, $em);
        $ok = enviar_mail($em, $as, $tx, in_array($pais, ['ar', 'uy', 'py', 'bo', 'cl', 'pe', 'ec'], true) ? 'Alerta Sur' : (in_array($pais, ['br', 'mz', 'ao'], true) ? 'Aviso Sul' : 'Hail Ahead'));
        if ($ok) { $hechos[] = $paso; $env++; }
        break;   // un mail por cuenta por vuelta
    }
    $h = $hechos;
    con_archivo('bienvenida.json', function ($d) use ($em, $h) { $d['cuentas'][$em]['p'] = array_values(array_unique($h)); return [$d, true]; });
}
echo "bienvenida: $env enviados\n";
