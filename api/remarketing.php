<?php
/* Aviso Sul / Alerta Sur / Hail Ahead — remarketing personalizado (pedido de Deik, 11/12/2026).
   Reemplaza la bienvenida genérica por mails armados para cada cuenta: su ciudad, su país, el organismo oficial que
   le corresponde, el pronóstico real de su ciudad, si es nueva o vieja, si dejó de entrar y si empezó un pago.

   ARRANCA APAGADO. Mientras está apagado no manda nada a nadie: solo cuenta segmentos y escribe el estado.
   Se prende desde /admin/remarketing/ (botón "Prender"). Al prenderlo se apaga la bienvenida vieja para que nadie
   reciba las dos.

   Flujos
   - Nuevos (cuentas creadas desde que se prendió):
       n0  a los 10 min   Bienvenida con su ciudad y el tiempo de hoy ahí (o "elegí tu ciudad" si no eligió).
       n1  día 2          Qué hacer con cada color de alerta, con el organismo oficial de su país.
       n2  días 1 a 10    Premium por WhatsApp. Sale el día que hay tormenta o aviso oficial en su ciudad;
                          si no hubo ninguno, sale el día 6 con otro texto.
       n3  día 12         Cierre: prueba gratis (Brasil), oferta con link personal (Argentina, si está activa)
                          o plan anual; en Uruguay, Paraguay y Bolivia, Premium gratis por tiempo limitado.
   - Registrados de antes:
       r_pago      Empezó un pago y no lo terminó (entre 4 h y 7 días). Una vez.
       r_tormenta  Hay tormenta o aviso oficial en su ciudad. Cada 21 días como mínimo, 3 en total.
       r_vuelve    No entra hace más de 14 días. Una vez; espera hasta 7 días una tormenta y si no, sale igual.
   Reglas para todos: nunca a Premium ni a quien se dio de baja; como mucho un mail de remarketing cada 3 días por
   cuenta; nada si recibió otro mail masivo (7 días, Premium, oferta, recupero) en los últimos 3 días; solo entre las
   8 y las 21 de su hora; como mucho RM_MAX por vuelta y con el cupo diario del correo (mail_masivo_ok).
   Todos llevan el seguimiento de aperturas y clics (ms_preparar) y el mismo link de baja que la bienvenida.

   Evaluación
   - Asuntos A/B en n2 y n3: cuando cada versión llegó a 50 envíos, queda la de más clics (o aperturas si no hay clics).
   - Informe semanal por mail a los administradores (lunes desde las 9, hora de Córdoba): segmentos, envíos, aperturas,
     clics, bajas, ventas de Premium después de un mail y ganadores A/B. También en datos_privados/remarketing_informe.json.
   - En cada vuelta escribe datos_privados/remarketing_estado.json y admin/remarketing/estado.json (solo números, sin
     emails; esa carpeta niega el acceso web a los .json).

   CLI (cron propio cada 10 min): php api/remarketing.php
   CLI de vista:                  php api/remarketing.php vista [es|pt|en] [slug-ciudad]   -> imprime todos los mails
   Web (POST, solo administradores): {acao:'estado'|'activar'|'vista'|'prueba', token, ...}
   Registro: datos_privados/remarketing.json {cuentas:{email:{p:{paso:t}, n:{paso:cantidad}, ult:t}}, ab:{...}} */
defined('BV_LIB') || define('BV_LIB', 1);
require_once __DIR__ . '/bienvenida.php';     // _comun, _precios, bv_* (país, Premium, link de baja, campaña de precios)
require_once __DIR__ . '/mail_premium.php';   // mp_oferta, mo_activa, mo_parrafo (oferta de Argentina con link personal)
require_once __DIR__ . '/_admins.php';

const RM_MAX = 6;                // mails por vuelta (la tarea corre cada 10 min)
const RM_ESPACIO = 3 * 86400;    // mínimo entre dos mails de remarketing a la misma cuenta
const RM_OTROS = 3 * 86400;      // sin remarketing si recibió otro mail masivo hace menos de esto
const RM_AB_MIN = 50;            // envíos por versión antes de elegir el asunto ganador

/* ---------- configuración y registro ---------- */
function rm_cfg() { $f = dir_privado() . '/remarketing_cfg.json'; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function rm_cfg_guardar($c) { $f = dir_privado() . '/remarketing_cfg.json'; file_put_contents($f, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); @chmod($f, 0600); }
function rm_activa() { return (rm_cfg()['activa'] ?? false) === true; }
function rm_leer($n) { return json_decode(@file_get_contents(dir_privado() . '/' . $n) ?: '{}', true) ?: []; }
/* Preencabezado (el texto gris que se ve al lado del asunto en la bandeja): la primera frase del mail, sin el saludo. */
function rm_preencabezado($texto) {
    $t = trim(preg_replace('/^(Hola|Olá|Hi),\s*/u', '', $texto)); $t = strtok($t, "\n"); $t = preg_replace('#https?://\S+#', '', (string)$t);
    return mb_strlen($t) > 110 ? rtrim(mb_substr($t, 0, 107)) . '…' : $t;
}
function rm_con_preencabezado($html, $pre) {
    if ($pre === '') return $html;
    $div = '<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:#ffffff">' . htmlspecialchars($pre, ENT_QUOTES, 'UTF-8') . str_repeat('&#847;&zwnj;&nbsp;', 40) . '</div>';
    return preg_replace('/(<body[^>]*>)/i', '$1' . $div, $html, 1);
}
/* Limpieza para cuidar la entrega: quien recibió 3 o más mails de remarketing sin abrir ni tocar ninguno y no entra hace
   más de 60 días deja de recibir (escribirle igual baja la reputación del dominio y manda todo a spam). */
function rm_frio($em, $reg, $stats, $visto) {
    if (array_sum((array)($reg['n'] ?? [])) < 3 || time() - $visto < 60 * 86400) return false;
    $k = ms_cod($em);
    foreach ($stats as $camp => $x) if (strpos($camp, 'rm_') === 0 && (isset($x['o'][$k]) || isset($x['c'][$k]))) return false;
    return true;
}
/* Prueba social con números reales: cuántas cuentas tiene su ciudad. Solo se nombra desde 30, para que sea creíble. */
function rm_vecinos_linea($n, $ciu, $id, $marca) {
    if ($n < 30 || !$ciu) return '';
    $mas = $n >= 100; if ($mas) $n = (int)(floor($n / 10) * 10);   // redondeado hacia abajo: nunca de más
    if ($id === 'pt') return 'Já são ' . ($mas ? 'mais de ' : '') . "$n pessoas em $ciu recebendo os avisos pelo $marca.";
    if ($id === 'en') return ($mas ? 'More than ' : '') . "$n people in $ciu already get their warnings from $marca.";
    return 'Ya somos ' . ($mas ? 'más de ' : '') . "$n en $ciu recibiendo los avisos con $marca.";
}

/* ---------- ciudades y tiempo ---------- */
function rm_ciudades() {
    static $c = null; if ($c !== null) return $c; $c = [];
    foreach ((json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) ?: []) as $x) if (!empty($x['slug'])) $c[$x['slug']] = $x;
    $m = json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades_mundo.json'), true) ?: [];
    foreach (($m['ciudades'] ?? []) as $x) if (!empty($x['slug']) && !isset($c[$x['slug']])) $c[$x['slug']] = $x;
    return $c;
}
function rm_vivo($slug, $suf = '') {
    $slug = preg_replace('/[^a-z0-9]/', '', (string)$slug); if ($slug === '') return null;
    $f = dirname(__DIR__) . "/vivo/datos/{$slug}{$suf}.json";
    if (!file_exists($f) || filemtime($f) < time() - 6 * 3600) return null;   // datos viejos: no se usan
    return json_decode(@file_get_contents($f), true) ?: null;
}
/* Tormenta o aviso oficial en la ciudad ahora o en las próximas ~36 h. null si no hay nada. */
function rm_tormenta($slug) {
    $a = rm_vivo($slug);
    foreach ((array)($a['avisos'] ?? []) as $x) {
        $niv = strtolower((string)($x['nivel'] ?? ''));
        if (in_array($niv, ['amarillo', 'naranja', 'rojo'], true) && strtotime((string)($x['hasta'] ?? '')) > time())
            return ['tipo' => 'aviso', 'nivel' => $niv, 'es' => (string)($x['titulo_es'] ?? ''), 'pt' => (string)($x['titulo_pt'] ?? ''), 'en' => (string)($x['titulo_en'] ?? ($x['titulo'] ?? ''))];
    }
    $t = rm_vivo($slug, '_tiempo'); if (!$t) return null;
    if (!empty($t['tormenta'])) return ['tipo' => 'ahora'];
    foreach (array_slice((array)($t['dias'] ?? []), 0, 2) as $i => $d) if (($d['k'] ?? '') === 'tormenta') return ['tipo' => $i ? 'manana' : 'hoy', 'mm' => (float)($d['mm'] ?? 0), 'mx' => $d['mx'] ?? null];
    return null;
}
function rm_pais_de($slug) { static $p = null; if ($p === null) { $p = []; foreach ((json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) ?: []) as $x) $p[$x['slug']] = $x['pais']; } return $p[$slug] ?? ''; }
/* Una línea con el tiempo de hoy en su ciudad, en su idioma (°F en EE.UU.). '' si no hay datos frescos. */
function rm_hoy($slug, $id, $nombre) {
    $t = rm_vivo($slug, '_tiempo'); if (!$t || empty($t['dias'][0])) return '';
    $d = $t['dias'][0]; $k = (string)($d['k'] ?? '');
    $pal = ['tormenta' => ['es' => 'tormenta', 'pt' => 'temporal', 'en' => 'storms'], 'lluvia' => ['es' => 'lluvia', 'pt' => 'chuva', 'en' => 'rain'],
            'llovizna' => ['es' => 'llovizna', 'pt' => 'garoa', 'en' => 'drizzle'], 'nube' => ['es' => 'nublado', 'pt' => 'nublado', 'en' => 'cloudy'],
            'solnube' => ['es' => 'sol y nubes', 'pt' => 'sol entre nuvens', 'en' => 'sun and clouds'], 'sol' => ['es' => 'sol', 'pt' => 'sol', 'en' => 'sunny'],
            'niebla' => ['es' => 'niebla', 'pt' => 'nevoeiro', 'en' => 'fog'], 'nieve' => ['es' => 'nieve', 'pt' => 'neve', 'en' => 'snow']];
    $w = $pal[$k][$id] ?? ''; if ($w === '' || !isset($d['mx'])) return '';
    $mx = (int)$d['mx'];
    if ($id === 'pt') return "Hoje em $nombre: $w, máxima de {$mx}°.";
    if ($id === 'en') { $us = rm_pais_de($slug) === 'us'; return "Today in $nombre: $w, high of " . ($us ? round($mx * 9 / 5 + 32) . '°F' : "{$mx}°C") . '.'; }
    return "Hoy en $nombre: $w, máxima de {$mx}°.";
}

/* ---------- datos por país ---------- */
function rm_idioma($pais) { return $pais === 'br' ? 'pt' : (in_array($pais, ['ar', 'uy', 'py', 'bo', 'cl', 'pe', 'ec'], true) ? 'es' : 'en'); }
function rm_marca($pais) { $i = rm_idioma($pais); return $i === 'pt' ? 'Aviso Sul' : ($i === 'en' ? 'Hail Ahead' : 'Alerta Sur'); }
function rm_organismo($pais) {
    return ['br' => 'INMET', 'ar' => 'el SMN', 'uy' => 'el INUMET', 'py' => 'la DMH', 'bo' => 'el SENAMHI', 'cl' => 'la DMC', 'pe' => 'el SENAMHI', 'ec' => 'el INAMHI',
            'au' => 'the Bureau of Meteorology', 'gb' => 'the Met Office', 'ie' => 'Met Éireann', 'us' => 'the National Weather Service', 'ca' => 'Environment Canada', 'za' => 'the South African Weather Service', 'zm' => 'the Zambia Meteorological Department', 'zw' => 'the Meteorological Services Department', 'mw' => 'the Department of Climate Change and Meteorological Services'][$pais] ?? 'the national weather service';
}
function rm_emergencia($pais) {
    return ['br' => '193 (Bombeiros) ou 199 (Defesa Civil)', 'ar' => '911. Defensa Civil: 103. Bomberos: 100', 'uy' => '911', 'py' => '911', 'bo' => '110 (Policía) o 119 (Bomberos)', 'cl' => '133 (Carabineros) o 132 (Bomberos)', 'pe' => '105 (Policía) o 116 (Bomberos)', 'ec' => '911',
            'au' => '000', 'gb' => '999', 'ie' => '112 or 999', 'us' => '911', 'ca' => '911', 'za' => '10111 or 112 from a cell phone', 'zm' => '991 (police) or 993 (fire)', 'zw' => '995 (police) or 112 from a cell phone', 'mw' => '997 (police) or 999 (fire)'][$pais] ?? '';
}
function rm_usd_activo() {   // UY, PY, BO, CL, PE y EC ya cobran en dólares por Hotmart (10/12) o por Paddle: ya no es "gratis por tiempo limitado"
    static $r = null; if ($r !== null) return $r;
    $hm = json_decode(@file_get_contents(dir_privado() . '/hotmart.json') ?: '{}', true) ?: [];
    return $r = paddle_activo('us') || count($hm['checkout_usd'] ?? []) === 3;
}
function rm_sin_cobro($pais) { return (in_array($pais, ['uy', 'py', 'bo', 'cl', 'pe', 'ec'], true) && !rm_usd_activo()) || (rm_idioma($pais) === 'en' && !mp_oferta('en')); }
function rm_web($pais) { return rm_idioma($pais) === 'en' ? 'hailahead.com' : 'avisosul.com'; }
function rm_link($pais, $camp, $ancla = '') { return 'https://' . rm_web($pais) . "/app/?utm_source=mail&utm_medium=email&utm_campaign=$camp" . ($ancla ? "#$ancla" : ''); }
function rm_pie($pais, $em) {
    $b = bv_link_baja($em); $i = rm_idioma($pais); $m = rm_marca($pais); $w = rm_web($pais);
    if ($i === 'pt') return "\n\n—\n$m · $w\nVocê recebe este e-mail porque criou uma conta. Para não receber mais: $b";
    if ($i === 'en') return "\n\n—\n$m · $w\nYou get this email because you created an account. To stop receiving them: $b";
    return "\n\n—\n$m · $w\nTe escribimos porque creaste una cuenta. Si no querés recibir más estos mails: $b";
}
/* Línea de precio, solo con números que salen de la configuración de precios (nunca inventados). '' si no hay. */
function rm_precio($pais, $slug) {
    $i = rm_idioma($pais);
    if ($pais === 'br' || $pais === 'ar') {
        $p = precios_para((string)$slug)[$pais] ?? []; $a = $p['anual'] ?? null; $m = $p['mensal'] ?? null; if (!$a) return '';
        if ($i === 'pt') return "O plano anual fica {$a['fprecio']}" . (!empty($a['fmes']) ? " ({$a['fmes']} por mês)" : '') . ($m ? "; o mensal, {$m['fprecio']}." : '.');
        return "El plan anual queda en {$a['fprecio']}" . (!empty($a['fmes']) ? " ({$a['fmes']} por mes)" : '') . ($m ? "; el mensual, {$m['fprecio']}." : '.');
    }
    if ($i === 'es' && rm_usd_activo()) {   // dólares (UY, PY, BO, CL, PE, EC): precios de Hotmart; con tormenta, el mensual de tormenta
        $p = precios_para((string)$slug)['us'] ?? []; $a = $p['anual'] ?? null; $m = $p['mensal'] ?? null; if (!$a) return '';
        $tu = !empty($m['tormenta']);
        return ($tu ? "Por la tormenta, Premium mensual está a {$m['fprecio']} mientras dure la alerta (después vuelve a {$m['fantes']}). " : '')
             . "El plan anual queda en {$a['fprecio']}" . (!empty($a['fmes']) ? " ({$a['fmes']} por mes)" : '') . ", con 7 días gratis para probar" . ($m && !$tu ? "; el mensual, {$m['fprecio']}." : '.');
    }
    if ($i === 'en' && ($o = mp_oferta('en'))) return "The yearly plan is {$o['precio']} ({$o['mes']} a month).";
    return '';
}

/* ---------- textos ---------- */
/* Devuelve [asunto, texto]. $x: ['pais','slug','ciudad','em','tormenta','v'] */
function rm_mail($paso, $x) {
    if (in_array($x['pais'], ['mz', 'ao'], true)) return null;   // Moçambique y Angola (13/12): solo los mails de bienvenida, el remarketing en portugués es de Brasil
    $m = rm_mail_base($paso, $x); if (!$m || rm_idioma($x['pais']) !== 'es') return $m;
    $f = fn($t) => str_replace([' de el ', 'De el ', ' a el '], [' del ', 'Del ', ' al '], $t);   // "de el SMN" -> "del SMN"
    if (in_array($x['pais'], ['cl', 'pe', 'ec'], true)) $f = fn($t) => bv_tu(str_replace([' de el ', 'De el ', ' a el '], [' del ', 'Del ', ' al '], $t));   // Chile, Perú y Ecuador: tú en vez de vos
    return [$f($m[0]), $f($m[1])];
}
function rm_mail_base($paso, $x) {
    $pais = $x['pais']; $id = rm_idioma($pais); $marca = rm_marca($pais); $ciu = $x['ciudad']; $em = $x['em'];
    $org = rm_organismo($pais); $tor = $x['tormenta'] ?? null; $v = $x['v'] ?? 'a'; $pie = rm_pie($pais, $em);
    $c = "rm_{$paso}"; $app = rm_link($pais, $c); $prem = rm_link($pais, $c, 'premium');
    $hoy = $ciu ? rm_hoy($x['slug'], $id, $ciu) : '';
    $vec = rm_vecinos_linea((int)($x['vecinos'] ?? 0), $ciu, $id, $marca); $vecl = $vec ? "\n$vec\n" : '';
    $gratis = rm_sin_cobro($pais); $precio = $gratis ? '' : rm_precio($pais, $x['slug']);

    // frase de la tormenta de su ciudad, para n2 y r_tormenta
    $ftor = '';
    if ($tor && $ciu) {
        if ($tor['tipo'] === 'aviso') {
            $tit = trim((string)($tor[$id] ?? '')); $niv = ['amarillo' => ['es' => 'amarillo', 'pt' => 'amarelo', 'en' => 'yellow'], 'naranja' => ['es' => 'naranja', 'pt' => 'laranja', 'en' => 'orange'], 'rojo' => ['es' => 'rojo', 'pt' => 'vermelho', 'en' => 'red']][$tor['nivel']][$id] ?? '';
            $ftor = $id === 'pt' ? "Agora tem um aviso $niv do $org para $ciu" . ($tit ? " ($tit)" : '') . '.'
                  : ($id === 'en' ? "Right now there is a $niv warning from $org for $ciu" . ($tit ? " ($tit)" : '') . '.'
                  : "Ahora hay un aviso $niv de $org para $ciu" . ($tit ? " ($tit)" : '') . '.');
        } elseif ($tor['tipo'] === 'ahora') {
            $ftor = $id === 'pt' ? "A previsão mostra trovoadas em $ciu nas próximas horas." : ($id === 'en' ? "The forecast shows thunderstorms in $ciu in the next few hours." : "El pronóstico marca tormenta eléctrica en $ciu para las próximas horas.");
        } else {
            $cuando = $tor['tipo'] === 'hoy' ? ['es' => 'hoy', 'pt' => 'hoje', 'en' => 'today'][$id] : ['es' => 'mañana', 'pt' => 'amanhã', 'en' => 'tomorrow'][$id];
            $ftor = $id === 'pt' ? "A previsão para $ciu $cuando traz temporal." : ($id === 'en' ? "The forecast for $ciu $cuando shows storms." : "El pronóstico para $ciu $cuando trae tormenta.");
        }
    }

    if ($paso === 'n0') {
        if (!$ciu) {
            if ($id === 'pt') return ['Falta um passo: escolha sua cidade no Aviso Sul', "Olá,\n\nSua conta no Aviso Sul está criada, mas ainda falta escolher a cidade. Sem ela, o app não sabe de quais avisos do $org você precisa.\n\nLeva 30 segundos: abra o app, toque em Cidade e escolha a sua. Depois ative as notificações do celular.\n\nEscolher minha cidade: $app\n\nEquipe Aviso Sul" . $pie];
            if ($id === 'en') return ['One step left: pick your city in Hail Ahead', "Hi,\n\nYour Hail Ahead account is ready, but you have not picked a city yet. Without it, the app cannot tell which storm warnings matter to you.\n\nIt takes 30 seconds: open the app, tap City and choose yours. Then turn on notifications on your phone.\n\nPick my city: $app\n\nThe Hail Ahead team" . $pie];
            return ['Falta un paso: elegí tu ciudad en Alerta Sur', "Hola,\n\nYa tenés tu cuenta en Alerta Sur, pero todavía no elegiste la ciudad. Sin ella, la app no sabe qué avisos de $org te tocan.\n\nSon 30 segundos: abrí la app, tocá Ciudad y elegí la tuya. Después activá las notificaciones del celular.\n\nElegir mi ciudad: $app\n\nEquipo Alerta Sur" . $pie];
        }
        if ($id === 'pt') return ["$ciu já está no seu Aviso Sul", "Olá,\n\n$ciu ficou salva no seu Aviso Sul. A partir de agora, quando o $org emitir um aviso para a sua região, você vê no app com o que fazer.\n\nDuas coisas de um minuto para nenhum aviso passar batido:\n1. Ative as notificações do celular para o Aviso Sul.\n2. Adicione outro lugar que importa: a casa da família, o trabalho ou o sítio.\n" . ($hoy ? "\n$hoy\n" : '') . $vecl . "\nCom o Premium, o aviso de temporal também chega no seu WhatsApp, mesmo com o app fechado. Assim você e a sua família ficam tranquilos.\n\nAbrir o app: $app\n\nEquipe Aviso Sul" . $pie];
        if ($id === 'en') return ["$ciu is set up in Hail Ahead", "Hi,\n\n$ciu is now saved in your Hail Ahead account. When $org issues a warning for your area, you will see it in the app with what to do.\n\nTwo one-minute steps so no warning slips by:\n1. Turn on notifications for Hail Ahead on your phone.\n2. Add another place you care about: family, work or the farm.\n" . ($hoy ? "\n$hoy\n" : '') . $vecl . "\nOpen the app: $app\n\nThe Hail Ahead team" . $pie];
        return ["$ciu quedó cargada en tu $marca", "Hola,\n\nYa tenés $ciu en $marca. Desde ahora, cuando $org emita un aviso para tu zona, lo ves en la app con qué hacer.\n\nDos cosas de un minuto para que no se te pase ninguno:\n1. Activá las notificaciones del celular para $marca.\n2. Sumá otro lugar que te importe: la casa de tu familia, el trabajo o el campo.\n" . ($hoy ? "\n$hoy\n" : '') . $vecl . "\nCon Premium, el aviso de tormenta también te llega al WhatsApp, aunque no abras la app. Así estás tranquilo vos y los tuyos.\n\nAbrir la app: $app\n\nEquipo $marca" . $pie];
    }

    if ($paso === 'n1') {
        $lugar = $ciu ?: ($id === 'pt' ? 'sua cidade' : ($id === 'en' ? 'your city' : 'tu ciudad'));
        $tel = rm_emergencia($pais);
        if ($id === 'pt') return ["Amarelo, laranja ou vermelho em $lugar: o que fazer", "Olá,\n\nQuando chega um aviso para $lugar, a cor diz o quanto pode ser forte:\n\n• Amarelo: pode haver temporal ou granizo. Fique de olho no céu e no celular.\n• Laranja: risco alto de estragos. Carro na garagem, objetos do quintal para dentro, evite viajar se puder.\n• Vermelho: fenômeno perigoso. Fique em lugar seguro e siga as orientações oficiais.\n\nOs avisos são os oficiais do $org; o Aviso Sul leva até você com o que fazer. Se vir granizo ou vento forte, informe no app: ajuda seus vizinhos.\n" . ($tel ? "\nEm emergência ligue $tel.\n" : '') . "\n$app\n\nEquipe Aviso Sul" . $pie];
        if ($id === 'en') return ["Yellow, orange or red in $lugar: what to do", "Hi,\n\nWhen a warning comes in for $lugar, the color tells you how bad it can get:\n\n• Yellow: storms or hail are possible. Keep an eye on the sky and your phone.\n• Orange: damage is likely. Car under cover, outdoor things inside, avoid driving if you can.\n• Red: dangerous weather. Stay somewhere safe and follow official advice.\n\nThe warnings come from $org; Hail Ahead brings them to you with what to do. If you see hail or strong wind, report it in the app: it helps your neighbors.\n" . ($tel ? "\nIn an emergency call $tel.\n" : '') . "\n$app\n\nThe Hail Ahead team" . $pie];
        return ["Amarillo, naranja o rojo en $lugar: qué hacer con cada uno", "Hola,\n\nCuando llega un aviso para $lugar, el color dice qué tan fuerte puede venir:\n\n• Amarillo: puede haber tormenta fuerte o granizo. Atento al cielo y al celular.\n• Naranja: probabilidad alta de daño. Auto bajo techo, cosas del patio adentro, evitá viajar si podés.\n• Rojo: fenómeno peligroso. Quedate en un lugar seguro y seguí las indicaciones oficiales.\n\nLos avisos son los oficiales de $org; $marca te los acerca con qué hacer. Si ves granizo o viento fuerte, reportalo en la app: les sirve a tus vecinos.\n" . ($tel ? "\nEn una emergencia llamá al $tel.\n" : '') . "\n$app\n\nEquipo $marca" . $pie];
    }

    if ($paso === 'n2' || $paso === 'r_tormenta') {
        $lugar = $ciu ?: ($id === 'pt' ? 'sua cidade' : ($id === 'en' ? 'your city' : 'tu ciudad'));
        if ($ftor) {   // versión del día de tormenta
            if ($id === 'pt') { $as = $tor['tipo'] === 'aviso' ? "Aviso do $org para $ciu agora" : "Temporal previsto em $ciu"; $tx = "Olá,\n\n$ftor\n\nHoje o aviso fica no app e chega como uma notificação no meio de outras. Com o Premium ele chega no seu WhatsApp, mesmo sem abrir o app, para $ciu e para até 10 lugares: a casa da sua mãe, o trabalho, o sítio.\n" . $vecl . ($precio ? "\n$precio\n" : '') . "\nVer o Premium: $prem\n\nSe preferir ficar na versão grátis, tudo bem: os avisos no app continuam grátis.\n\nEquipe Aviso Sul"; }
            elseif ($id === 'en') { $as = $tor['tipo'] === 'aviso' ? "Storm warning for $ciu right now" : "Storms in the forecast for $ciu"; $tx = "Hi,\n\n$ftor\n\nRight now the warning stays in the app as one more phone notification. With Premium it also reaches you on WhatsApp, even with the app closed, for $ciu and up to 10 places: your parents' house, work, the farm.\n" . $vecl . ($gratis ? "\nFor a limited time Premium is free: turn it on from the app.\n" : ($precio ? "\n$precio\n" : '')) . "\nSee Premium: $prem\n\nThe Hail Ahead team"; }
            else { $as = $tor['tipo'] === 'aviso' ? "Aviso de $org para $ciu ahora" : "Viene tormenta en $ciu"; $tx = "Hola,\n\n$ftor\n\nHoy el aviso queda en la app y te llega como una notificación más. Con Premium te llega por WhatsApp, aunque no abras la app, para $ciu y hasta 10 lugares: la casa de tu mamá, el trabajo, el campo.\n" . $vecl . ($gratis ? "\nMientras abrimos $marca en tu país, Premium es gratis por tiempo limitado: activalo desde la app.\n" : ($precio ? "\n$precio\n" : '')) . "\nVer Premium: $prem\n\nSi preferís seguir con la versión gratis, está perfecto: los avisos en la app siguen siendo gratis.\n\nEquipo $marca"; }
            return [$as, $tx . $pie];
        }
        // versión sin tormenta (día 6), con dos asuntos para probar
        if ($id === 'pt') return [$v === 'b' ? "Quem mais precisa saber quando chove forte em $lugar?" : 'E se o aviso chegasse no seu WhatsApp?', "Olá,\n\nNa versão grátis você vê os avisos de $lugar no app e recebe a notificação do celular. Mas uma notificação se perde no meio de outras cem, e sua família não recebe nada.\n\nCom o Aviso Sul Premium o aviso chega no seu WhatsApp, mesmo sem abrir o app, para até 10 lugares: sua casa, a da sua mãe, o sítio. Dá para compartilhar com a família em 1 toque.\n" . ($precio ? "\n$precio\n" : '') . "\nVer o Premium: $prem\n\nSe preferir ficar na versão grátis, tudo bem: os avisos oficiais no app continuam grátis.\n\nEquipe Aviso Sul" . $pie];
        if ($id === 'en') return [$v === 'b' ? "Who else should know when a storm hits $lugar?" : 'What if the warning reached you on WhatsApp?', "Hi,\n\nOn the free version you see the warnings for $lugar in the app and get a phone notification. But one notification gets lost among a hundred, and your family gets nothing.\n\nWith Hail Ahead Premium the warning reaches you on WhatsApp, even with the app closed, for up to 10 places: home, your parents' house, the farm.\n" . ($gratis ? "\nFor a limited time Premium is free: turn it on from the app.\n" : ($precio ? "\n$precio\n" : '')) . "\nSee Premium: $prem\n\nThe Hail Ahead team" . $pie];
        return [$v === 'b' ? "¿Quién más tiene que enterarse cuando viene tormenta en $lugar?" : '¿Y si el aviso te llegara por WhatsApp?', "Hola,\n\nEn la versión gratis ves los avisos de $lugar en la app y te llega la notificación del celular. Pero una notificación se pierde entre otras cien, y a tu familia no le llega nada.\n\nCon $marca Premium el aviso te llega por WhatsApp, aunque no abras la app, para hasta 10 lugares: tu casa, la de tu mamá, el campo. Lo compartís con la familia en un toque.\n" . ($gratis ? "\nMientras abrimos $marca en tu país, Premium es gratis por tiempo limitado: activalo desde la app.\n" : ($precio ? "\n$precio\n" : '')) . "\nVer Premium: $prem\n\nSi preferís seguir con la versión gratis, está perfecto: los avisos oficiales en la app siguen siendo gratis.\n\nEquipo $marca" . $pie];
    }

    if ($paso === 'n3') {
        $lugar = $ciu ?: ($id === 'pt' ? 'sua cidade' : ($id === 'en' ? 'your city' : 'tu ciudad'));
        if ($pais === 'br') {
            $o = mp_oferta('br'); $dias = (int)($o['prueba'] ?? 0);
            $cuerpo = $dias ? "Dá para testar o Premium por $dias dias sem pagar nada. É com cartão de crédito: se não gostar, cancele antes do " . ($dias + 1) . "º dia e não paga nada.\n" . ($precio ? "Depois: " . lcfirst($precio) . "\n" : '') : ($precio ? "$precio\n" : '');
            return [$v === 'b' ? "$lugar no seu WhatsApp, " . ($dias ? "$dias dias grátis" : 'sem complicação') : ($dias ? "Teste o Premium $dias dias grátis" : 'O Premium do Aviso Sul, sem complicação'), "Olá,\n\nFaz alguns dias que você usa o Aviso Sul para $lugar. Se quiser que o aviso chegue no WhatsApp de verdade, este é um bom momento: a temporada de temporais está só começando.\n\n$cuerpo\nTestar agora: $prem\nPrefere pagar com Pix? Na mesma tela dá.\n\nEquipe Aviso Sul" . $pie];
        }
        if ($pais === 'ar') {
            $of = mo_activa() ? mo_parrafo($em) : null;
            $linea = $of ? $of[0] : $precio; $link = $of ? $of[1] : $prem;
            return [$v === 'b' ? "Tu verano en $lugar, con el aviso en WhatsApp" : ($of ? 'Oferta de Navidad para tu Premium de Alerta Sur' : 'Premium de Alerta Sur: lo que te estás perdiendo'), "Hola,\n\nHace unos días que usás Alerta Sur para $lugar. Si querés que el aviso te llegue por WhatsApp aunque no mires el celular, este es un buen momento: la temporada de tormentas recién empieza.\n\n" . ($linea ? "$linea\n\n" : '') . "• Alertas por WhatsApp para hasta 10 lugares.\n• Nimbus, el asistente que te explica el tiempo de tu lugar.\n• Rayos cerca tuyo y aviso la noche anterior cuando viene tormenta.\n• Sin publicidad.\n\nVer Premium: $link\n\nEquipo Alerta Sur" . $pie];
        }
        if ($id === 'en') return [$v === 'b' ? "Storm season in $lugar: get warnings on WhatsApp" : 'Your Hail Ahead Premium', "Hi,\n\nYou have been using Hail Ahead for $lugar for a few days. If you want the warning to reach you on WhatsApp even when you are not looking at your phone, now is a good time: storm season is just starting.\n\n" . ($gratis ? "For a limited time Premium is free: turn it on from the app.\n\n" : ($precio ? "$precio\n\n" : '')) . "See Premium: $prem\n\nThe Hail Ahead team" . $pie];
        if (!$gratis) return [$v === 'b' ? "Tu verano en $lugar, con el aviso en WhatsApp" : "Premium de $marca: el aviso de tormenta en tu WhatsApp", "Hola,\n\nHace unos días que usás $marca para $lugar. Si querés que el aviso te llegue por WhatsApp aunque no mires el celular, este es un buen momento: la temporada de tormentas recién empieza.\n\n" . ($precio ? "$precio\n\n" : '') . "• Alertas por WhatsApp para hasta 10 lugares.\n• Nimbus, el asistente que te explica el tiempo de tu lugar.\n• Sin publicidad.\n\nVer Premium: $prem\n\nSi preferís seguir con la versión gratis, está perfecto: los avisos en la app siguen siendo gratis.\n\nEquipo $marca" . $pie];
        return [$v === 'b' ? "Premium gratis en $lugar, por tiempo limitado" : 'Premium gratis por tiempo limitado', "Hola,\n\nHace unos días que usás $marca para $lugar. Mientras abrimos $marca en tu país, Premium es gratis por tiempo limitado: alertas por WhatsApp para todos tus lugares, Nimbus (el asistente que te explica el tiempo) y sin publicidad.\n\nActivalo desde la app, en Premium: $prem\n\nAntes de que empiece el cobro te avisamos con 7 días de anticipación. Si preferís seguir con la versión gratis, no tenés que hacer nada.\n\nEquipo $marca" . $pie];
    }

    if ($paso === 'r_vuelve') {
        $lugar = $ciu ?: ($id === 'pt' ? 'sua cidade' : ($id === 'en' ? 'your city' : 'tu ciudad'));
        if ($id === 'pt') return ["A temporada de temporais em $lugar começou", "Olá,\n\nFaz um tempo que você não abre o Aviso Sul. Neste verão os temporais e o granizo voltam a $lugar, e o aviso do $org costuma sair horas antes.\n\nPara não perder o próximo, confira em 1 minuto:\n1. As notificações do Aviso Sul continuam ativas no celular?\n2. Sua cidade e seus outros lugares estão certos no app?\n" . ($hoy ? "\n$hoy\n" : '') . "\nAbrir o app: $app\n\nEquipe Aviso Sul" . $pie];
        if ($id === 'en') return ["Storm season is here in $lugar", "Hi,\n\nIt has been a while since you opened Hail Ahead. Storms and hail are coming back to $lugar, and $org usually issues the warning hours ahead.\n\nSo you don't miss the next one, check in one minute:\n1. Are Hail Ahead notifications still on on your phone?\n2. Are your city and other places right in the app?\n" . ($hoy ? "\n$hoy\n" : '') . "\nOpen the app: $app\n\nThe Hail Ahead team" . $pie];
        return ["Empezó la temporada de tormentas en $lugar", "Hola,\n\nHace un tiempo que no abrís $marca. Este verano vuelven las tormentas y el granizo a $lugar, y el aviso de $org suele salir horas antes.\n\nPara que no se te pase el próximo, revisá en un minuto:\n1. ¿Siguen activas las notificaciones de $marca en el celular?\n2. ¿Están bien tu ciudad y tus otros lugares en la app?\n" . ($hoy ? "\n$hoy\n" : '') . "\nAbrir la app: $app\n\nEquipo $marca" . $pie];
    }

    if ($paso === 'r_pago') {
        if ($id === 'pt') return ['Seu Premium ficou pela metade', "Olá,\n\nVocê começou a ativar o Aviso Sul Premium e o pagamento não terminou. Às vezes é o cartão, o Pix que venceu ou só uma interrupção.\n\nDá para retomar daqui, no mesmo ponto: $prem\n" . ($precio ? "\n$precio\n" : '') . "\nSe teve algum problema ou dúvida, é só responder este e-mail que a gente ajuda.\n\nEquipe Aviso Sul" . $pie];
        if ($id === 'en') return ['Your Premium is halfway there', "Hi,\n\nYou started turning on Hail Ahead Premium and the payment did not go through. Sometimes it is the card, sometimes just an interruption.\n\nYou can pick it up from here: $prem\n\nIf something went wrong, just reply to this email and we will help.\n\nThe Hail Ahead team" . $pie];
        $of = ($pais === 'ar' && mo_activa()) ? mo_parrafo($em) : null;
        return ['Tu Premium quedó a mitad de camino', "Hola,\n\nEmpezaste a activar $marca Premium y el pago no se completó. A veces es la tarjeta, el medio de pago o solo una interrupción.\n\nLo retomás desde acá: " . ($of ? $of[1] : $prem) . "\n" . ($of ? "\n{$of[0]}\n" : ($precio ? "\n$precio\n" : '')) . "\nSi tuviste algún problema o duda, respondé este mail y te ayudamos.\n\nEquipo $marca" . $pie];
    }
    return null;
}

/* ---------- cuentas y segmentos ---------- */
function rm_cuentas() {
    $dir = dir_privado(); $t = [];
    foreach ((json_decode(@file_get_contents("$dir/cuentas.json") ?: '{}', true) ?: []) as $em => $c) {
        $em = strtolower($em);
        $t[$em] = ['aj' => (array)($c['ajustes'] ?? []), 'creado' => (int)($c['creado'] ?? 0), 'visto' => (int)($c['visto'] ?? ($c['creado'] ?? 0)), 'nv' => false];
    }
    foreach ((json_decode(@file_get_contents("$dir/cuentas_nv.json") ?: '{}', true) ?: []) as $x) {
        $em = strtolower((string)($x['email'] ?? '')); if ($em === '') continue;
        $aj = (array)($x['ajustes'] ?? []); $cr = (int)($x['t'] ?? 0); $vi = (int)($x['visto'] ?? $cr);
        if (!isset($t[$em])) { $t[$em] = ['aj' => $aj, 'creado' => $cr, 'visto' => $vi, 'nv' => true]; continue; }
        if (empty(bv_valor($t[$em]['aj']['c'] ?? '')) && !empty(bv_valor($aj['c'] ?? ''))) $t[$em]['aj'] = $aj;
        if ($cr && $cr < $t[$em]['creado']) $t[$em]['creado'] = $cr;
        if ($vi > $t[$em]['visto']) $t[$em]['visto'] = $vi;
    }
    $out = [];
    foreach ($t as $em => $x) {
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || preg_match('/@(exemplo|example)\.|@avisosul\.com$/', $em)) continue;
        $out[$em] = $x;
    }
    return $out;
}
/* Último envío de otra campaña masiva a cada email (para no apilar mails). */
function rm_otros() {
    $o = [];
    $suma = function ($lista) use (&$o) { foreach ((array)$lista as $em => $x) { $t = (int)($x['t'] ?? 0); if ($t && !empty($x['ok'])) $o[strtolower($em)] = max($o[strtolower($em)] ?? 0, $t); } };
    $suma(rm_leer('mail_7dias.json')); $suma(rm_leer('mail_premium.json')['enviados'] ?? []); $suma(rm_leer('mail_oferta.json')); $suma(rm_leer('mail_recuperar.json'));
    return $o;
}
/* Último checkout abierto por email en los últimos 7 días. */
function rm_checkouts() {
    $o = [];
    foreach ((array)rm_leer('pagos_inicio.json') as $x) { $t = (int)($x['t'] ?? 0); $e = strtolower((string)($x['e'] ?? '')); if ($e && $t > time() - 7 * 86400) $o[$e] = max($o[$e] ?? 0, $t); }
    return $o;
}
/* Hora local aproximada de la cuenta (por país; fuera de Sudamérica, por la longitud de su ciudad; sin ciudad, -3). */
function rm_hora_local($slug) {
    $c = rm_ciudades()[$slug] ?? null; $fijo = ['br' => -3, 'ar' => -3, 'uy' => -3, 'py' => -3, 'bo' => -4, 'cl' => -3, 'pe' => -5, 'ec' => -5];
    $off = $c ? ($fijo[$c['pais'] ?? ''] ?? (isset($c['lon']) ? (int)round(((float)$c['lon']) / 15) : -3)) : -3;
    return ((int)gmdate('G') + $off + 48) % 24;
}
function rm_variante($em, $paso) { $g = rm_leer('remarketing.json')['ab'][$paso]['ganador'] ?? null; if ($g) return $g; return (hexdec(substr(md5($em . $paso), 0, 2)) % 2) ? 'b' : 'a'; }

/* Decide qué paso le toca a una cuenta ahora (o null). También lo usa el conteo con $ignorar_hora. */
/* Reincorporados (11/12/2026, pedido de Deik): cuentas a las que Brevo les rechazó la bienvenida vieja ('n0') o sus consejos
   ('n1') entre el 10 y el 11/12. Entran a la secuencia de nuevos desde ese paso. Se cargan con {acao:'reincorporar'}. */
function rm_reinc() { static $r = null; if ($r === null) $r = (array)(rm_cfg()['reinc'] ?? []); return $r; }
function rm_paso($em, $x, $reg, $otros, $chk, $desde, $ignorar_hora = false) {
    $ahora = time(); $hechos = (array)($reg['p'] ?? []); $ult = (int)($reg['ult'] ?? 0);
    $slug = bv_valor($x['aj']['c'] ?? ''); $tor = $slug ? rm_tormenta($slug) : null;
    if ($ult && $ahora - $ult < RM_ESPACIO) return null;
    $ri = $desde ? (rm_reinc()[$em] ?? null) : null;
    if ($ri && ($ri['paso'] ?? '') === 'n1' && !isset($hechos['n0'])) $hechos['n0'] = (int)($ri['t'] ?? $ahora);   // la bienvenida ya le había llegado
    $nuevo = $desde && ($x['creado'] >= $desde || $ri);
    // la bienvenida (n0) no espera a otras campañas; todo lo demás sí
    if (!($nuevo && !isset($hechos['n0'])) && ($otros[$em] ?? 0) > $ahora - RM_OTROS) return null;
    if (!$ignorar_hora) { $h = rm_hora_local($slug); if ($h < 8 || $h >= 21) return null; }
    $edad = $ahora - $x['creado'];
    if ($nuevo) {   // nuevos (y reincorporados)
        if (!isset($hechos['n0'])) return $edad >= 600 ? 'n0' : null;
        if (!isset($hechos['n1'])) return $edad >= 2 * 86400 ? 'n1' : null;
        if (!isset($hechos['n2'])) return (($tor && $edad >= 86400) || $edad >= 6 * 86400) ? 'n2' : null;
        if (!isset($hechos['n3'])) return $edad >= 12 * 86400 ? 'n3' : null;
        // terminada la secuencia, pasan a las reglas de los de antes (a partir del día 21)
        if ($edad < 21 * 86400) return null;
    }
    $c = $chk[$em] ?? 0;
    if ($c && !isset($hechos['r_pago']) && $ahora - $c >= 4 * 3600) return 'r_pago';
    $nt = (int)($reg['n']['r_tormenta'] ?? 0);
    if ($tor && $nt < 3 && $ahora - (int)($hechos['r_tormenta'] ?? 0) >= 21 * 86400) return 'r_tormenta';
    if (!isset($hechos['r_vuelve']) && $ahora - $x['visto'] > 14 * 86400) {
        $act = (int)(rm_cfg()['activada'] ?? $ahora);
        if ($ahora - $act >= 7 * 86400) return 'r_vuelve';   // primera semana: espera una tormenta (r_tormenta) antes de escribir
    }
    return null;
}

/* Segmentos y lo que saldría hoy, sin emails. */
function rm_conteo() {
    $cu = rm_cuentas(); $reg = rm_leer('remarketing.json'); $otros = rm_otros(); $chk = rm_checkouts(); $bv = rm_leer('bienvenida.json'); $stats = rm_leer('mail_stats.json');
    $desde = (int)(rm_cfg()['desde'] ?? 0); $ahora = time();
    $s = ['total' => count($cu), 'premium' => 0, 'bajas' => 0, 'alcanzables' => 0, 'sin_verificar' => 0, 'sin_ciudad' => 0,
          'activos_7d' => 0, 'tibios_8_30d' => 0, 'dormidos_30d' => 0, 'pago_sin_terminar_7d' => 0, 'por_pais' => [], 'por_ciudad' => [], 'pendientes' => []];
    $tor = [];
    foreach ($cu as $em => $x) {
        $pais = bv_pais($x['aj']); $slug = bv_valor($x['aj']['c'] ?? '');
        if (bv_premium($em)) { $s['premium']++; continue; }
        if (!empty($bv['cuentas'][$em]['baja'])) { $s['bajas']++; continue; }
        $s['alcanzables']++; $s['por_pais'][$pais] = ($s['por_pais'][$pais] ?? 0) + 1;
        if ($x['nv']) $s['sin_verificar']++;
        if ($slug === '') $s['sin_ciudad']++; else $s['por_ciudad'][$slug] = ($s['por_ciudad'][$slug] ?? 0) + 1;
        $d = $ahora - $x['visto']; if ($d <= 7 * 86400) $s['activos_7d']++; elseif ($d <= 30 * 86400) $s['tibios_8_30d']++; else $s['dormidos_30d']++;
        if (isset($chk[$em])) $s['pago_sin_terminar_7d']++;
        if (rm_frio($em, $reg['cuentas'][$em] ?? [], $stats, $x['visto'])) { $s['frios_pausados'] = ($s['frios_pausados'] ?? 0) + 1; continue; }
        if ($slug && !isset($tor[$slug])) $tor[$slug] = (bool)rm_tormenta($slug);
        $p = rm_paso($em, $x, $reg['cuentas'][$em] ?? [], $otros, $chk, $desde, true);
        if ($p) $s['pendientes'][$p] = ($s['pendientes'][$p] ?? 0) + 1;
    }
    arsort($s['por_ciudad']); $s['por_ciudad'] = array_slice($s['por_ciudad'], 0, 25, true); arsort($s['por_pais']);
    $s['ciudades_con_tormenta'] = array_keys(array_filter($tor));
    return $s;
}

/* ---------- métricas ---------- */
function rm_metricas($dias = 7) {
    $reg = rm_leer('remarketing.json'); $st = ms_resumen(); $desde = time() - $dias * 86400;
    $env = []; $primero = [];
    foreach ((array)($reg['cuentas'] ?? []) as $em => $r) foreach ((array)($r['p'] ?? []) as $paso => $t) {
        if ($t >= $desde) $env[$paso] = ($env[$paso] ?? 0) + 1;
        $primero[$em] = min($primero[$em] ?? PHP_INT_MAX, (int)$t);
    }
    $camp = []; foreach ($st as $k => $v) if (strpos($k, 'rm_') === 0) $camp[$k] = $v;
    $bajas = 0; foreach ((array)(rm_leer('bienvenida.json')['cuentas'] ?? []) as $em => $x) if ((int)($x['baja'] ?? 0) >= $desde && isset($primero[$em])) $bajas++;
    // ventas: Premium pago (no regalo) activado después del primer mail de remarketing a esa cuenta
    $ventas = 0; $ventas_per = 0;
    foreach (rm_leer('premium.json') as $em => $p) {
        $em = strtolower($em); if (!isset($primero[$em]) || ($p['estado'] ?? '') === 'regalo') continue;
        $act = (int)($p['act'] ?? 0); if (!$act || $act < $primero[$em]) continue;
        $ventas++; if ($act >= $desde) $ventas_per++;
    }
    return ['dias' => $dias, 'enviados_periodo' => $env, 'enviados_total' => count($primero), 'campanas' => $camp, 'bajas_periodo' => $bajas,
            'ventas_despues_de_mail_total' => $ventas, 'ventas_despues_de_mail_periodo' => $ventas_per, 'ab' => $reg['ab'] ?? []];
}
/* Elige el asunto ganador de cada paso con A/B cuando las dos versiones llegaron a RM_AB_MIN envíos. */
function rm_ab_revisar() {
    $st = ms_resumen(); $res = [];
    foreach (['n2', 'n3'] as $paso) {
        $v = ['a' => ['e' => 0, 'c' => 0, 'o' => 0], 'b' => ['e' => 0, 'c' => 0, 'o' => 0]];
        foreach ($st as $k => $x) if (preg_match('/^rm_' . $paso . '_[a-z]+_([ab])$/', $k, $m)) { $v[$m[1]]['e'] += $x['enviados']; $v[$m[1]]['c'] += $x['clic']; $v[$m[1]]['o'] += $x['abrieron']; }
        $res[$paso] = $v;
        if ($v['a']['e'] < RM_AB_MIN || $v['b']['e'] < RM_AB_MIN) continue;
        $ta = $v['a']['c'] / $v['a']['e']; $tb = $v['b']['c'] / $v['b']['e'];
        if ($ta == $tb) { $ta = $v['a']['o'] / $v['a']['e']; $tb = $v['b']['o'] / $v['b']['e']; }
        $g = $tb > $ta ? 'b' : 'a';
        con_archivo('remarketing.json', function ($d) use ($paso, $g, $v) { if (empty($d['ab'][$paso]['ganador'])) $d['ab'][$paso] = ['ganador' => $g, 't' => time(), 'datos' => $v]; return [$d, true]; });
    }
    return $res;
}

/* ---------- estado e informe ---------- */
function rm_estado_escribir() {
    $e = ['actualizado' => time(), 'activa' => rm_activa(), 'bienvenida_vieja_prendida' => bv_activa(), 'cfg' => array_intersect_key(rm_cfg(), array_flip(['activa', 'desde', 'activada'])),
          'segmentos' => rm_conteo(), 'metricas_7d' => rm_metricas(7), 'correo' => array_intersect_key(mail_cupo(), array_flip(['usados', 'limite', 'masivo']))];
    $j = json_encode($e, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    @file_put_contents(dir_privado() . '/remarketing_estado.json', $j);
    $pub = dirname(__DIR__) . '/admin/remarketing'; if (is_dir($pub)) @file_put_contents("$pub/estado.json", $j);
    return $e;
}
function rm_informe_texto($e) {
    $s = $e['segmentos']; $m = $e['metricas_7d']; $l = [];
    $l[] = 'Remarketing de Aviso Sul / Alerta Sur: ' . ($e['activa'] ? 'PRENDIDO' : 'apagado (no se mandó nada)') . '.';
    $l[] = ''; $l[] = 'Registrados: ' . $s['total'] . ' · Premium: ' . $s['premium'] . ' · bajas: ' . $s['bajas'] . ' · a los que se les puede escribir: ' . $s['alcanzables'];
    $l[] = 'Activos últimos 7 días: ' . $s['activos_7d'] . ' · tibios (8 a 30 días): ' . $s['tibios_8_30d'] . ' · dormidos (+30 días): ' . $s['dormidos_30d'];
    $l[] = 'Sin ciudad: ' . $s['sin_ciudad'] . ' · pagos sin terminar (7 días): ' . $s['pago_sin_terminar_7d'] . ' · pausados por no abrir nunca: ' . (int)($s['frios_pausados'] ?? 0);
    $l[] = 'Por país: ' . implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($s['por_pais']), $s['por_pais']));
    $l[] = ''; $l[] = 'Envíos de los últimos 7 días: ' . ($m['enviados_periodo'] ? implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($m['enviados_periodo']), $m['enviados_periodo'])) : 'ninguno');
    foreach ($m['campanas'] as $k => $v) $l[] = "  $k: {$v['enviados']} enviados, {$v['abrieron']} abrieron (" . ($v['tasa_apertura'] ?? 0) . "%), {$v['clic']} con clic (" . ($v['tasa_clic'] ?? 0) . '%)';
    $l[] = 'Bajas después de un mail (7 días): ' . $m['bajas_periodo'];
    $l[] = 'Compras de Premium después de un mail: ' . $m['ventas_despues_de_mail_periodo'] . ' esta semana, ' . $m['ventas_despues_de_mail_total'] . ' en total';
    foreach ((array)$m['ab'] as $p => $x) if (!empty($x['ganador'])) $l[] = "Asunto ganador en $p: versión {$x['ganador']}";
    $l[] = ''; $l[] = 'Ojo: Apple Mail abre las imágenes solo, así que las aperturas cuentan de más. Los clics y las compras son el dato firme.';
    $l[] = 'Panel: https://avisosul.com/admin/remarketing/';
    return implode("\n", $l);
}
/* Lunes desde las 9 (Córdoba), una vez por semana: mail a los administradores. */
function rm_informe_semanal($e) {
    $tz = new DateTimeZone('America/Argentina/Cordoba'); $d = new DateTime('now', $tz);
    if ((int)$d->format('N') !== 1 || (int)$d->format('G') < 9) return false;
    $sem = $d->format('o-W');
    $ya = con_archivo('remarketing.json', function ($r) use ($sem) { if (($r['informe'] ?? '') === $sem) return [$r, true]; $r['informe'] = $sem; return [$r, false]; });
    if ($ya) return false;
    $tx = rm_informe_texto($e);
    @file_put_contents(dir_privado() . '/remarketing_informe.json', json_encode(['semana' => $sem, 't' => time(), 'texto' => $tx, 'datos' => $e], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    foreach (ADMINS as $a) enviar_mail($a, 'Remarketing: informe de la semana ' . $d->format('j/n'), $tx, 'Aviso Sul');
    return true;
}

/* ---------- envío ---------- */
function rm_correr($max) {
    if (!rm_activa()) return ['enviados' => 0, 'motivo' => 'apagado'];
    $cfg = rm_cfg(); $desde = (int)($cfg['desde'] ?? 0); $ok = 0; $fallo = 0;
    $nuevos_ok = !bv_activa();   // si la bienvenida vieja sigue prendida, los nuevos los atiende ella (no se duplica)
    $cu = rm_cuentas(); $otros = rm_otros(); $chk = rm_checkouts(); $bv = rm_leer('bienvenida.json'); $ciu = rm_ciudades();
    // los nuevos primero (más calientes), después pagos sin terminar
    uasort($cu, fn($a, $b) => $b['creado'] <=> $a['creado']);
    $todo = rm_leer('remarketing.json')['cuentas'] ?? [];   // solo este proceso escribe el registro (con bloqueo de la vuelta)
    $stats = rm_leer('mail_stats.json'); $porciu = [];
    foreach ($cu as $x) { $s = bv_valor($x['aj']['c'] ?? ''); if ($s !== '') $porciu[$s] = ($porciu[$s] ?? 0) + 1; }
    foreach ($cu as $em => $x) {
        if ($ok >= $max) break;
        if (bv_premium($em) || !empty($bv['cuentas'][$em]['baja'])) continue;
        $reg = $todo[$em] ?? [];
        if (rm_frio($em, $reg, $stats, $x['visto'])) continue;
        $paso = rm_paso($em, $x, $reg, $otros, $chk, $nuevos_ok ? $desde : 0);
        if (!$paso) continue;
        if (($paso !== 'n0' || isset(rm_reinc()[$em])) && !mail_masivo_ok()) break;   // sin cupo del correo: sigue en la próxima vuelta (la bienvenida de un registro nuevo sale igual)
        $pais = bv_pais($x['aj']); $slug = bv_valor($x['aj']['c'] ?? ''); $nom = $slug ? ($ciu[$slug]['nombre'] ?? '') : '';
        $v = in_array($paso, ['n2', 'n3'], true) ? rm_variante($em, $paso) : 'a';
        $m = rm_mail($paso, ['pais' => $pais, 'slug' => $slug, 'ciudad' => $nom, 'em' => $em, 'tormenta' => $slug ? rm_tormenta($slug) : null, 'v' => $v, 'vecinos' => $slug ? ($porciu[$slug] ?? 0) : 0]);
        if (!$m) continue;
        $camp = substr("rm_{$paso}_" . preg_replace('/[^a-z]/', '', $pais) . ($v !== 'a' || in_array($paso, ['n2', 'n3'], true) ? "_$v" : ''), 0, 40);
        [$tx, $ht] = ms_preparar($m[1], $camp, $em); $ht = rm_con_preencabezado($ht, rm_preencabezado($m[1]));
        $r = (bool)enviar_mail($em, $m[0], $tx, rm_marca($pais), $ht);
        if ($r) {
            ms_enviado($camp); $ok++;
            con_archivo('remarketing.json', function ($d) use ($em, $paso) { $d['cuentas'][$em]['p'][$paso] = time(); $d['cuentas'][$em]['n'][$paso] = (int)($d['cuentas'][$em]['n'][$paso] ?? 0) + 1; $d['cuentas'][$em]['ult'] = time(); return [$d, true]; });
        } else { $fallo++; if ($fallo >= 3 && !$ok) break; }
    }
    return ['enviados' => $ok, 'fallidos' => $fallo];
}

/* ---------- web (solo administradores) ---------- */
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(['ok' => false], 405);
    $e = entrada(); $h = hash('sha256', (string)($e['token'] ?? ''));
    $adm = con_archivo('cuentas.json', function ($d) use ($h) { foreach ($d as $em => $c) if (isset($c['ses'][$h])) return [$d, $em]; return [$d, null]; });
    if (!$adm || !in_array($adm, ADMINS, true)) salir(['ok' => false, 'error' => 'no_admin'], 403);
    $acao = $e['acao'] ?? 'estado';
    if ($acao === 'reincorporar') {   // {emails:[…], paso:'n0'|'n1'}: entran a la secuencia de nuevos desde ese paso (no manda nada ahora)
        $paso = ($e['paso'] ?? '') === 'n1' ? 'n1' : 'n0'; $n = 0;
        $ems = array_values(array_unique(array_filter(array_map(fn($v) => strtolower(trim((string)$v)), (array)($e['emails'] ?? [])), fn($v) => filter_var($v, FILTER_VALIDATE_EMAIL))));
        if (!$ems || count($ems) > 1000) salir(['ok' => false, 'error' => 'emails'], 400);
        $c = rm_cfg(); $c['reinc'] = (array)($c['reinc'] ?? []); $cu = rm_cuentas();
        foreach ($ems as $em) { if (!isset($cu[$em]) || isset($c['reinc'][$em])) continue; $c['reinc'][$em] = ['paso' => $paso, 't' => time()]; $n++; }
        rm_cfg_guardar($c); salir(['ok' => true, 'agregados' => $n, 'pedidos' => count($ems), 'total' => count($c['reinc'])]);
    }
    if ($acao === 'activar') {
        $c = rm_cfg(); $on = !empty($e['activa']);
        $c['activa'] = $on;
        if ($on && empty($c['desde'])) { $c['desde'] = time(); }
        if ($on) {
            $c['activada'] = $c['activada'] ?? time();
            // apaga la bienvenida vieja (los nuevos reciben la nueva secuencia); se guarda cómo estaba para volver atrás
            $bf = dir_privado() . '/bienvenida_cfg.json'; $b = file_exists($bf) ? (json_decode(file_get_contents($bf), true) ?: []) : [];
            if (!isset($c['bienvenida_antes'])) $c['bienvenida_antes'] = ($b['activa'] ?? false) === true;
            $b['activa'] = false; file_put_contents($bf, json_encode($b));
        }
        rm_cfg_guardar($c); salir(['ok' => true, 'estado' => rm_estado_escribir()]);
    }
    if ($acao === 'vista') {
        $pais = preg_replace('/[^a-z]/', '', (string)($e['pais'] ?? 'ar')); $slug = preg_replace('/[^a-z0-9]/', '', (string)($e['ciudad'] ?? ''));
        $nom = $slug ? (rm_ciudades()[$slug]['nombre'] ?? '') : ''; $out = [];
        foreach (['n0', 'n1', 'n2', 'n3', 'r_pago', 'r_tormenta', 'r_vuelve'] as $p) foreach (['a', 'b'] as $v) {
            if ($v === 'b' && !in_array($p, ['n2', 'n3'], true)) continue;
            $m = rm_mail($p, ['pais' => $pais, 'slug' => $slug, 'ciudad' => $nom, 'em' => $adm, 'tormenta' => $p === 'r_tormenta' ? ['tipo' => 'manana'] : null, 'v' => $v]);
            if ($m) $out[] = ['paso' => $p, 'v' => $v, 'asunto' => $m[0], 'texto' => $m[1]];
        }
        salir(['ok' => true, 'mails' => $out]);
    }
    if ($acao === 'prueba') {   // manda todos los pasos al administrador que lo pide (a nadie más)
        $pais = preg_replace('/[^a-z]/', '', (string)($e['pais'] ?? 'ar')); $slug = preg_replace('/[^a-z0-9]/', '', (string)($e['ciudad'] ?? ''));
        $nom = $slug ? (rm_ciudades()[$slug]['nombre'] ?? '') : ''; $n = 0;
        foreach (['n0', 'n1', 'n2', 'n3', 'r_pago', 'r_tormenta', 'r_vuelve'] as $p) {
            $m = rm_mail($p, ['pais' => $pais, 'slug' => $slug, 'ciudad' => $nom, 'em' => $adm, 'tormenta' => $p === 'r_tormenta' ? ['tipo' => 'manana'] : null, 'v' => 'a']);
            if ($m && enviar_mail($adm, '[prueba] ' . $m[0], $m[1], rm_marca($pais))) $n++;
        }
        salir(['ok' => true, 'enviados' => $n, 'a' => $adm]);
    }
    $est = json_decode(@file_get_contents(dir_privado() . '/remarketing_estado.json') ?: '{}', true) ?: [];
    if (empty($est) || ($est['actualizado'] ?? 0) < time() - 900 || !empty($e['recalcular'])) $est = rm_estado_escribir();
    $inf = rm_leer('remarketing_informe.json');
    salir(['ok' => true, 'estado' => $est, 'informe' => $inf['texto'] ?? null, 'informe_semana' => $inf['semana'] ?? null]);
}

/* ---------- CLI ---------- */
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    if (($argv[1] ?? '') === 'vista') {
        $id = $argv[2] ?? 'es'; $pais = $id === 'pt' ? 'br' : ($id === 'en' ? 'us' : 'ar'); $slug = $argv[3] ?? ''; $nom = $slug ? (rm_ciudades()[$slug]['nombre'] ?? $slug) : '';
        foreach (['n0', 'n1', 'n2', 'n3', 'r_pago', 'r_tormenta', 'r_vuelve'] as $p) foreach (['a', 'b'] as $v) {
            if ($v === 'b' && !in_array($p, ['n2', 'n3'], true)) continue;
            $m = rm_mail($p, ['pais' => $pais, 'slug' => $slug, 'ciudad' => $nom, 'em' => 'ejemplo@correo.com', 'tormenta' => $p === 'r_tormenta' ? ['tipo' => 'manana'] : null, 'v' => $v]);
            if ($m) echo "===== $p ($v): {$m[0]}\n{$m[1]}\n\n";
        }
        exit;
    }
    $lk = fopen(dir_privado() . '/remarketing.lock', 'c'); if ($lk && !flock($lk, LOCK_EX | LOCK_NB)) { echo "remarketing: la vuelta anterior sigue corriendo\n"; exit; }
    rm_ab_revisar();
    $r = rm_correr(RM_MAX);
    $e = rm_estado_escribir();
    $inf = rm_informe_semanal($e) ? ' · informe semanal enviado' : '';
    echo 'remarketing: ' . (rm_activa() ? "{$r['enviados']} enviados" . (!empty($r['fallidos']) ? ", {$r['fallidos']} fallidos" : '') : 'apagado') . " · alcanzables {$e['segmentos']['alcanzables']}$inf\n";
    if (rm_activa() && empty($r['enviados']) && !empty($r['fallidos'])) exit(3);
}
