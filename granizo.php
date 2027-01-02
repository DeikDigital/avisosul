<?php
/* Aviso Sul / Alerta Sur / Hail Ahead — una página pública por ciudad, armada en el servidor (para buscadores).
   Google la lee sin ejecutar la app: título, descripción, texto, tablas y datos estructurados salen del PHP.
   avisosul.com/granizo/            -> índice de ciudades en español y portugués
   avisosul.com/granizo/<slug>/     -> ciudades de habla española y portuguesa (AR, BR, UY, PY, BO, CL, PE, EC, MZ, AO)
   hailahead.com/cities/            -> índice en inglés
   hailahead.com/hail/<slug>/       -> ciudades de habla inglesa (EE.UU., Canadá, Australia, Sudáfrica, Zambia, Zimbabue, Malaui)
   /sitemap.xml                     -> mapa del sitio del dominio que lo pide
   Contenido: avisos oficiales vigentes (con enlace a la fuente), riesgo de granizo de hoy y mañana (modelos ECMWF + GFS + ICON),
   rayos de los últimos 15 min (GOES-19), tiempo de las próximas horas (MET Norway), tormentas de la temporada
   (api/historial.php) y avisos anteriores. La app de la ciudad (/<slug>/, a la que llegan los anuncios) no se toca. */
$R = __DIR__;
$DD = is_dir("$R/vivo/datos") ? "$R/vivo/datos" : "$R/datos";
$HD = is_dir("$R/vivo/historial") ? "$R/vivo/historial" : "$R/historial";
$PRIV = getenv('AVISOSUL_DATOS') ?: dirname($R) . '/datos_privados';
$TODAS = json_decode(@file_get_contents("$R/ciudades.json") ?: '[]', true) ?: [];
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function leerj($f) { return json_decode(@file_get_contents($f) ?: '', true) ?: []; }

/* país: nombre, organismo oficial, si tenemos sus avisos automáticos, enlace, emergencia */
$PAIS = [
    'br' => ['Brasil', 'INMET', 'Instituto Nacional de Meteorologia', true, 'https://avisos.inmet.gov.br/', '199 (Defesa Civil) ou 193 (Bombeiros)', 'America/Sao_Paulo'],
    'ar' => ['Argentina', 'SMN', 'Servicio Meteorológico Nacional', true, 'https://www.smn.gob.ar/alertas', '103 (Defensa Civil) o 100 (Bomberos)', 'America/Argentina/Cordoba'],
    'uy' => ['Uruguay', 'INUMET', 'Instituto Uruguayo de Meteorología', true, 'https://www.inumet.gub.uy/', '911', 'America/Montevideo'],
    'py' => ['Paraguay', 'DMH', 'Dirección de Meteorología e Hidrología', true, 'https://www.meteorologia.gov.py/', '911', 'America/Asuncion'],
    'bo' => ['Bolivia', 'SENAMHI', 'Servicio Nacional de Meteorología e Hidrología', false, 'https://senamhi.gob.bo/', '', 'America/La_Paz'],
    'cl' => ['Chile', 'DMC', 'Dirección Meteorológica de Chile', false, 'https://www.meteochile.gob.cl/', '', 'America/Santiago'],
    'pe' => ['Perú', 'SENAMHI', 'Servicio Nacional de Meteorología e Hidrología del Perú', false, 'https://www.senamhi.gob.pe/', '', 'America/Lima'],
    'ec' => ['Ecuador', 'INAMHI', 'Instituto Nacional de Meteorología e Hidrología', false, 'https://www.inamhi.gob.ec/', '911', 'America/Guayaquil'],
    'mz' => ['Moçambique', 'INAM', 'Instituto Nacional de Meteorologia', false, 'https://www.inam.gov.mz/', '', 'Africa/Maputo'],
    'ao' => ['Angola', 'INAMET', 'Instituto Nacional de Meteorologia e Geofísica', false, 'https://www.inamet.gov.ao/', '', 'Africa/Luanda'],
    'us' => ['United States', 'NWS', 'National Weather Service', true, 'https://www.weather.gov/', '911', 'America/Chicago'],
    'ca' => ['Canada', 'Environment Canada', 'Environment and Climate Change Canada', true, 'https://weather.gc.ca/', '911', 'America/Toronto'],
    'au' => ['Australia', 'BoM', 'Bureau of Meteorology', false, 'http://www.bom.gov.au/', '000 (or 132 500 for the SES)', 'Australia/Sydney'],
    'gb' => ['United Kingdom', 'Met Office', 'Met Office (via MeteoAlarm, EUMETNET)', true, 'https://weather.metoffice.gov.uk/warnings-and-advice/uk-warnings', '999', 'Europe/London'],
    'ie' => ['Ireland', 'Met Éireann', 'Met Éireann (via MeteoAlarm, EUMETNET)', true, 'https://www.met.ie/warnings', '112 or 999', 'Europe/Dublin'],
    'za' => ['South Africa', 'SAWS', 'South African Weather Service', false, 'https://www.weathersa.co.za/', '112', 'Africa/Johannesburg'],
    'zm' => ['Zambia', 'ZMD', 'Zambia Meteorological Department', false, 'https://www.zmd.gov.zm/', '', 'Africa/Lusaka'],
    'zw' => ['Zimbabwe', 'MSD', 'Meteorological Services Department', false, 'https://www.weatherzw.org.zw/', '', 'Africa/Harare'],
    'mw' => ['Malawi', 'DCCMS', 'Department of Climate Change and Meteorological Services', false, 'https://www.metmalawi.gov.mw/', '', 'Africa/Blantyre'],
];
$ORDEN = ['br', 'ar', 'uy', 'py', 'bo', 'cl', 'pe', 'ec', 'mz', 'ao', 'us', 'ca', 'gb', 'ie', 'au', 'za', 'zm', 'zw', 'mw'];
$host = strtolower(preg_replace('/^www\./', '', (string)($_SERVER['HTTP_HOST'] ?? 'avisosul.com')));
$EN_HOST = $host === 'hailahead.com';
$urlDe = fn($c) => ($c['lang'] ?? '') === 'en' ? 'https://hailahead.com/hail/' . $c['slug'] . '/' : 'https://avisosul.com/granizo/' . $c['slug'] . '/';
$CIU = array_values(array_filter($TODAS, fn($x) => isset($PAIS[$x['pais'] ?? ''])));

/* ---------- mapa del sitio (uno por dominio) ---------- */
if (isset($_GET['sitemap'])) {
    header('Content-Type: application/xml; charset=utf-8'); header('Cache-Control: public, max-age=3600');
    $hoy = gmdate('Y-m-d');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    if ($EN_HOST) {
        foreach (['/', '/pricing/', '/cities/', '/snow-day/'] as $u) echo "<url><loc>https://hailahead.com$u</loc><changefreq>daily</changefreq></url>\n";
        foreach (array_keys(require "$R/snowday_ciudades.php") as $s) echo "<url><loc>https://hailahead.com/snow-day/$s/</loc><lastmod>$hoy</lastmod><changefreq>hourly</changefreq></url>\n";
        foreach ($CIU as $c) if ($c['lang'] === 'en') echo '<url><loc>' . h($urlDe($c)) . "</loc><lastmod>$hoy</lastmod><changefreq>hourly</changefreq></url>\n";
    } else {
        foreach (['/', '/planos/', '/instalar/', '/granizo/'] as $u) echo "<url><loc>https://avisosul.com$u</loc><changefreq>daily</changefreq></url>\n";
        foreach ($CIU as $c) if ($c['lang'] !== 'en') echo '<url><loc>' . h($urlDe($c)) . "</loc><lastmod>$hoy</lastmod><changefreq>hourly</changefreq></url>\n";
    }
    echo '</urlset>'; exit;
}

$slug = preg_replace('/[^a-z0-9]/', '', strtolower((string)($_GET['c'] ?? '')));
$c = null; foreach ($CIU as $x) if ($x['slug'] === $slug) $c = $x;
if (isset($_GET['sd']) && !$EN_HOST) { header('Location: https://hailahead.com/snow-day/' . ($slug !== '' ? "$slug/" : ''), true, 301); exit; }
/* cada ciudad vive en un solo dominio y una sola dirección */
if ($c) { $u = $urlDe($c); if (($c['lang'] === 'en') !== $EN_HOST || (($c['lang'] === 'en') !== isset($_GET['en']))) { header('Location: ' . $u, true, 301); exit; } }
$L = $c ? $c['lang'] : ($EN_HOST || isset($_GET['en']) ? 'en' : 'pt');
if ($slug !== '' && !$c) { http_response_code(404); $slug = ''; }
$T = fn($es, $pt, $en) => $L === 'es' ? $es : ($L === 'en' ? $en : $pt);

/* ---------- plantilla: la de las páginas fijas (ES/PT) o una propia de Hail Ahead (EN) ---------- */
$CSS = '<style>.gz{max-width:860px}.gz h1{font-size:clamp(30px,5vw,46px);margin:8px 0 10px;line-height:1.1}.gz h2{font-size:22px;margin:34px 0 10px}.gz .est{font-size:19px;line-height:1.45;margin:0 0 6px}
.gz .av{border-left:5px solid #ffd23f;background:rgba(255,255,255,.05);border-radius:0 12px 12px 0;padding:12px 16px;margin:10px 0}.gz .av b{display:block;font-size:18px}.gz .av small{opacity:.8}
.gz table{border-collapse:collapse;width:100%;font-size:15px}.gz td,.gz th{padding:7px 8px;border-bottom:1px solid rgba(255,255,255,.1);text-align:left;vertical-align:top}.gz th{font-weight:600;opacity:.75;font-size:13px}
.gz .cta{display:flex;gap:12px;flex-wrap:wrap;margin:18px 0 6px}.gz .ciu{display:flex;flex-wrap:wrap;gap:8px 14px;font-size:15px}.gz .nota{font-size:13.5px;opacity:.75;line-height:1.5}.gz dt{font-weight:700;margin-top:14px}.gz dd{margin:4px 0 0;opacity:.9}
.gz .pais{font-size:13px;opacity:.7;margin:18px 0 6px}.gz .rg{display:inline-block;border-radius:999px;padding:2px 10px;font-weight:700;color:#142235}</style>';
if ($L === 'en') {
    $HEAD = '<meta name="theme-color" content="#142235"><link rel="icon" href="/icon-192.png?v=3" type="image/png"><style>:root{--bg:#142235;--ink:#eef3fa;--mut:#9fb1c7;--amber:#ffb238}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:400 16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}.wrap{max-width:960px;margin:0 auto;padding:0 20px}header.top{padding:22px 0}header.top .wrap{display:flex;align-items:center;justify-content:space-between;gap:12px}header.top a.marca{color:var(--ink);text-decoration:none;font-weight:800;font-size:20px;display:flex;align-items:center;gap:10px}a{color:var(--amber)}.btn{display:inline-block;background:transparent;border:1px solid #2b3d55;color:var(--ink);font-weight:700;text-decoration:none;border-radius:10px;padding:10px 16px}.btn-sol{background:var(--amber);border-color:var(--amber);color:#142235}main.pag{padding:10px 0 40px}footer.pie{border-top:1px solid #2b3d55;color:var(--mut);font-size:14px;padding:22px 0 40px}footer.pie a{margin-right:14px}</style>';
    $CAB = '<header class="top"><div class="wrap"><a class="marca" href="/"><img src="/assets/logo-nube-96.png?v=3" alt="" width="36" height="36">Hail Ahead</a><a class="btn btn-sol" href="/app/">Open the app</a></div></header>';
    $PIE = '<footer class="pie"><div class="wrap"><a href="/cities/">Hail by city</a><a href="/snow-day/">Snow day chances</a><a href="/pricing/">Pricing</a><a href="/privacy/">Privacy</a><a href="/terms/">Terms</a><p>Hail Ahead is an independent service, not a government agency. © 2026 Hail Ahead</p></div></footer><script src="/assets/medir.js?v=7" defer></script></body>';
} else {
    $base = @file_get_contents("$R/instalar/index.html") ?: '';
    preg_match('~<meta name="theme-color".*?(?=</head>)~s', $base, $m); $HEAD = $m[0] ?? '';
    preg_match('~<header class="top">.*?</header>~s', $base, $m); $CAB = $m[0] ?? '';
    preg_match('~<footer class="pie">.*?</body>~s', $base, $m); $PIE = $m[0] ?? '</body>';
}

$ahora = time();
$NIV = ['amarillo' => 1, 'naranja' => 2, 'rojo' => 3];
$COL = [1 => '#ffd23f', 2 => '#ff8a1f', 3 => '#ff3b4e'];
function avisos_de($DD, $s, $ahora) {
    $o = [];
    foreach ((array)(leerj("$DD/$s.json")['avisos'] ?? []) as $a) { $hh = strtotime((string)($a['hasta'] ?? '')) ?: 0; if ($hh && $hh < $ahora) continue; $o[] = $a; }
    return $o;
}
$nomPais = fn($p) => $p === 'br' && $L === 'es' ? 'Brasil' : ($p === 'mz' && $L === 'es' ? 'Mozambique' : $PAIS[$p][0]);

/* ---------- ¿mañana hay clases? (hailahead.com/snow-day/) ---------- */
if (isset($_GET['sd'])) { require "$R/snowday.php"; exit; }

/* ---------- índice ---------- */
if (!$c) {
    $lst = array_filter($CIU, fn($x) => ($x['lang'] === 'en') === ($L === 'en'));
    if ($L === 'en') { $tit = 'Hail today, city by city | Hail Ahead'; $des = 'Severe weather warnings, hail risk and lightning for each city in the United States, Canada, Australia and southern Africa, with links to the official source.'; $canon = 'https://hailahead.com/cities/'; }
    else { $tit = 'Granizo hoje, cidade por cidade | Aviso Sul'; $des = 'Avisos oficiais, risco de granizo e raios em cada cidade do Brasil, Argentina, Uruguai, Paraguai e mais países, com link para a fonte oficial.'; $canon = 'https://avisosul.com/granizo/'; }
    header('Cache-Control: public, max-age=300');
    echo '<!DOCTYPE html><html lang="' . ($L === 'en' ? 'en' : 'pt-BR') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>' . h($tit) . '</title><meta name="description" content="' . h($des) . '"><link rel="canonical" href="' . $canon . '">' . $HEAD . $CSS . '</head><body>' . $CAB;
    echo '<main class="pag"><div class="wrap gz">';
    if ($L === 'en') echo '<h1>Hail today, city by city</h1><p class="est">Pick your city to see official warnings, today\'s hail risk and lightning nearby.</p>';
    else echo '<h1 data-es="Granizo hoy, ciudad por ciudad">Granizo hoje, cidade por cidade</h1><p class="est" data-es="Elegí tu ciudad para ver si hay una alerta oficial vigente, el riesgo de granizo y las tormentas de la temporada.">Escolha a sua cidade para ver se há um aviso oficial vigente, o risco de granizo e os temporais da temporada.</p>';
    foreach ($ORDEN as $p) {
        $xs = array_filter($lst, fn($x) => $x['pais'] === $p); if (!$xs) continue;
        echo '<p class="pais">' . h($PAIS[$p][0]) . '</p><div class="ciu">';
        foreach ($xs as $x) { $n = 0; foreach (avisos_de($DD, $x['slug'], $ahora) as $a) $n = max($n, $NIV[$a['nivel'] ?? ''] ?? 1);
            echo '<a href="' . h(parse_url($urlDe($x), PHP_URL_PATH)) . '">' . ($n ? '<span style="color:' . $COL[$n] . '">●</span> ' : '') . h($x['nombre']) . '</a>'; }
        echo '</div>';
    }
    echo '<p class="nota" style="margin-top:26px">' . ($L === 'en' ? 'A coloured dot marks cities with an official warning in force. Independent service: warnings come from each country\'s weather service.'
        : '<span data-es="El punto de color marca las ciudades con alerta oficial vigente. Servicio independiente: las alertas son de cada servicio meteorológico nacional.">O ponto colorido marca as cidades com aviso oficial vigente. Serviço independente: os avisos são de cada serviço meteorológico nacional.</span>') . '</p></div></main>' . $PIE . '</html>';
    exit;
}

/* ---------- página de una ciudad ---------- */
if ($c['pais'] === 'ie') ob_start(fn($t) => str_replace([' the Met Éireann', '>the Met Éireann'], [' Met Éireann', '>Met Éireann'], $t));
$p = $c['pais']; $P = $PAIS[$p]; $n = $c['nombre']; $url = $urlDe($c);
$marca = $T('Alerta Sur', 'Aviso Sul', 'Hail Ahead');
$org = $P[1]; $orgL = $P[2]; $conAvisos = $P[3]; $orgU = $P[4];
$TZ = new DateTimeZone($c['tz'] ?? $P[6]);
$US = $p === 'us';
$temp = fn($v) => $US ? round($v * 9 / 5 + 32) . '°F' : $v . '°';
$vel = fn($v) => $US ? round($v / 1.609) . ' mph' : $v . ' km/h';
$dist = fn($v) => $US ? round($v / 1.609) . ' mi' : $v . ' km';
$av = avisos_de($DD, $slug, $ahora); $w = leerj("$DD/{$slug}_tiempo.json"); $dat = leerj("$DD/$slug.json");
if ($dat && !empty($dat['fuente']) && !$conAvisos) $conAvisos = true;
$act = strtotime((string)($dat['actualizado'] ?? ($w['actualizado'] ?? ''))) ?: 0;
/* cada zona tiene su archivo de rayos; donde no hay cobertura (Europa, Australia, África del centro) no se dice nada: antes salía "sin rayos" sin haber mirado */
$rz = ['us' => 'rayos_us', 'ca' => 'rayos_us', 'za' => 'rayos_za', 'gb' => '', 'ie' => '', 'au' => '', 'zm' => '', 'zw' => '', 'mw' => '', 'mz' => '', 'ao' => ''][$p] ?? 'rayos';
$ry = null; $rf = "$PRIV/$rz.json";
if ($rz !== '' && is_file($rf)) { $rj = leerj($rf); if ($ahora - (int)($rj['ultimo'] ?? 0) < 30 * 60) $ry = $rj['ciudades'][$slug] ?? ['n15' => 0]; }
$dias = $L === 'es' ? ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'] : ($L === 'pt' ? ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'] : ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']);
$fecha = fn($d) => $L === 'en' ? ($US ? $d->format('n/j') : $d->format('j/n')) : $d->format('j/n');
$fh = function ($t, $conDia = true) use ($TZ, $dias, $T, $fecha, $US) { if (!$t) return ''; $d = (new DateTime("@$t"))->setTimezone($TZ);
    return ($conDia ? $dias[(int)$d->format('w')] . ' ' . $fecha($d) . $T(' a las ', ' às ', ' at ') : '') . ($US ? $d->format('g:i a') : $d->format('H:i')); };
$tAv = function ($a) use ($L) { return $L === 'pt' ? ($a['titulo_pt'] ?? ($a['titulo_es'] ?? ($a['titulo_en'] ?? ''))) : ($L === 'en' ? ($a['titulo_en'] ?? ($a['titulo'] ?? ($a['titulo_es'] ?? ''))) : ($a['titulo_es'] ?? ($a['titulo_pt'] ?? ''))); };

/* riesgo de granizo de hoy y mañana: pronóstico propio (ECMWF IFS, AIFS, NOAA GFS y DWD ICON), solo Sudamérica */
$RGN = [$T('bajo', 'baixo', 'low'), $T('moderado', 'moderado', 'moderate'), $T('alto', 'alto', 'high'), $T('muy alto', 'muito alto', 'very high')];
$RGC = ['#7fd18b', '#ffd23f', '#ff8a1f', '#ff3b4e'];
$rg = null;
if ($c['lat'] < 6 && $c['lon'] < -34 && $c['lon'] > -75) {
    $pf = "$PRIV/pronostico.json";
    if (!is_file($pf) || filemtime($pf) < $ahora - 3 * 3600) { $ctx = stream_context_create(['http' => ['timeout' => 6, 'header' => "User-Agent: AvisoSul/1.0\r\n"]]);
        $r = @file_get_contents('https://raw.githubusercontent.com/DeikDigital/avisosul/pronostico-datos/pronostico.json', false, $ctx);
        if ($r && is_array(json_decode($r, true))) @file_put_contents($pf, $r, LOCK_EX); }
    $pr = leerj($pf);
    if (!empty($pr['ciudades'][$slug]) && $ahora - (int)($pr['t'] ?? 0) < 18 * 3600) {
        $hoyF = (new DateTime('now', $TZ))->format('Y-m-d'); $manF = (new DateTime('tomorrow', $TZ))->format('Y-m-d'); $rg = [$hoyF => [-1, null], $manF => [-1, null]];
        foreach ($pr['pasos'] as $k => $t) { if ($t + 3 * 3600 < $ahora) continue; $f = (new DateTime("@$t"))->setTimezone($TZ)->format('Y-m-d');
            $v = $pr['ciudades'][$slug]['g'][$k] ?? '-'; if (!isset($rg[$f]) || $v === '-') continue; if ((int)$v > $rg[$f][0]) $rg[$f] = [(int)$v, $t]; }
        $rg = array_values($rg); if ($rg[0][0] < 0 && $rg[1][0] < 0) $rg = null;
    }
}

/* invierno del hemisferio norte (2/1/2027): nieve, hielo y frío de las próximas 24 h y de mañana (invierno.py) */
require_once __DIR__ . '/api/_invierno.php';
$inv = $L === 'en' ? inv_leer($DD, $slug, $ahora) : null;

/* tormentas de la temporada: lo que registra api/historial.php (rayos a menos de 40 km, avisos, reportes de vecinos) */
$temp_d = [];
for ($m = new DateTime('2026-12-01'); $m <= new DateTime('now'); $m->modify('first day of next month'))
    foreach (leerj("$PRIV/historial/dias_" . $m->format('Y-m') . '.json') as $f => $cs) if (isset($cs[$slug])) $temp_d[$f] = $cs[$slug];
krsort($temp_d);
$conTorm = array_filter($temp_d, fn($e) => !empty($e['r']) || !empty($e['av']) || !empty($e['vz']));
$nT = count($conTorm); $dD = fn($k) => $k === 1 ? $T('1 día', '1 dia', '1 day') : $k . $T(' días', ' dias', ' days');
$nGran = 0; foreach ($conTorm as $e) { foreach ((array)($e['vz'] ?? []) as $v) if (strpos((string)$v, 'granizo') === 0) { $nGran++; break; } }

/* estado de hoy */
$max = 0; foreach ($av as $a) $max = max($max, $NIV[$a['nivel'] ?? ''] ?? 1);
if ($av) $estado = $T("Sí: hay " . (count($av) > 1 ? count($av) . " alertas vigentes" : "una alerta vigente") . " del $org para $n. La más fuerte es «" . $tAv($av[0]) . "».",
    "Sim: há " . (count($av) > 1 ? count($av) . " avisos vigentes" : "um aviso vigente") . " do $org para $n. O mais forte é “" . $tAv($av[0]) . "”.",
    "Yes: there " . (count($av) > 1 ? "are " . count($av) . " warnings" : "is a warning") . " from the $org " . ($inv ? "in force or starting soon" : "in force") . " for $n. The most severe is “" . $tAv($av[0]) . "”.");
elseif ($conAvisos) $estado = $T("Ahora no hay alertas del $org vigentes para $n.", "Agora não há avisos do $org vigentes para $n.", "There are no $org warnings in force for $n right now.");
else $estado = $T("Todavía no recibimos alertas oficiales automáticas para $n: abajo están los rayos y el pronóstico, y conviene revisar también el $org.", "Ainda não recebemos avisos oficiais automáticos para $n: abaixo estão os raios e a previsão, e vale conferir também o $org.", "We do not receive official warnings automatically for $n yet: see the lightning and forecast below, and check the $org.");
$rgTxt = '';
if ($rg) { $d0 = $rg[0][0]; $d1 = $rg[1][0];
    $rgTxt = $d0 >= 0 ? $T("Riesgo de granizo hoy en $n: " . $RGN[$d0], "Risco de granizo hoje em $n: " . $RGN[$d0], "Hail risk today in $n: " . $RGN[$d0]) . ($d0 >= 1 && $rg[0][1] ? $T(', más probable cerca de las ', ', mais provável perto das ', ', most likely around ') . $fh($rg[0][1], false) : '') . '.' : '';
    if ($d1 >= 0) $rgTxt .= ' ' . $T('Mañana: ', 'Amanhã: ', 'Tomorrow: ') . $RGN[$d1] . '.'; }
if ($inv) { $i1 = inv_texto($inv['d1'], $US); $i2 = !empty($inv['man']) ? inv_texto($inv['man'], $US) : '';
    $rgTxt = "Winter weather risk in $n for the next 24 hours: " . $RGN[$inv['d1']['n']] . ($i1 ? " ($i1)" : ' (no snow or ice expected)') . '.' . (!empty($inv['man']) ? ' Tomorrow: ' . $RGN[$inv['man']['n']] . ($i2 ? " ($i2)" : '') . '.' : ''); }

$tit = $T("Granizo en $n hoy: alertas, riesgo y tormentas | Alerta Sur", "Granizo em $n hoje: avisos, risco e temporais | Aviso Sul", $inv ? "Snow, ice and storm warnings in $n today | Hail Ahead" : "Hail in $n today: warnings, risk and storms | Hail Ahead");
$des = trim($estado . ' ' . $rgTxt) . ' ' . $T('Rayos cerca, próximas horas y tormentas de la temporada.', 'Raios por perto, próximas horas e temporais da temporada.', ($rz !== '' ? 'Lightning nearby, the next hours' : 'The next hours') . ' and this season\'s storms.');

$horas = array_slice((array)($w['horas'] ?? []), 0, 8); $pmax = 0; $hmax = '';
foreach ($horas as $x) if (($x['prob'] ?? 0) > $pmax) { $pmax = (int)$x['prob']; $hmax = (string)($x['h'] ?? ''); }
$faq = [];
$faq[] = [$T("¿Hay alerta de granizo o tormenta hoy en $n?", "Há aviso de granizo ou temporal hoje em $n?", $inv ? "Is there a winter storm, snow or ice warning in $n today?" : "Is there a hail or storm warning in $n today?"),
    $estado . ($conAvisos ? $T(" Las alertas las emite el $orgL; esta página las muestra apenas se publican.", " Os avisos são emitidos pelo $orgL; esta página os mostra assim que são publicados.", " Warnings are issued by the $orgL; this page shows them as soon as they are published.") : '')];
if ($rg) $faq[] = [$T("¿Puede caer granizo en $n hoy o mañana?", "Pode cair granizo em $n hoje ou amanhã?", "Could it hail in $n today or tomorrow?"),
    $rgTxt . $T(' Es nuestro cálculo con cuatro modelos públicos (ECMWF IFS, ECMWF AIFS, NOAA GFS y DWD ICON), no un aviso oficial.', ' É o nosso cálculo com quatro modelos públicos (ECMWF IFS, ECMWF AIFS, NOAA GFS e DWD ICON), não um aviso oficial.', ' This is our own estimate from four public models (ECMWF IFS, ECMWF AIFS, NOAA GFS and DWD ICON), not an official warning.')];
if ($inv) $faq[] = ["Will it snow in $n today or tomorrow?", $rgTxt . ' This is our own estimate from the MET Norway forecast, not an official warning.'];
if ($horas) $faq[] = [$T("¿A qué hora puede llover en $n?", "A que horas pode chover em $n?", "When could it rain in $n?"), $pmax >= 30
    ? $T("En las próximas horas, la mayor probabilidad de lluvia es de $pmax % cerca de las $hmax, según el pronóstico de MET Norway.", "Nas próximas horas, a maior probabilidade de chuva é de $pmax % por volta das $hmax, segundo a previsão do MET Norway.", "In the next few hours the highest chance of rain is $pmax % around $hmax, according to the MET Norway forecast.")
    : $T("Para las próximas horas el pronóstico de MET Norway da poca probabilidad de lluvia (máximo $pmax %).", "Para as próximas horas a previsão do MET Norway indica pouca probabilidade de chuva (máximo $pmax %).", "MET Norway gives a low chance of rain for the next few hours (at most $pmax %).")];
if ($temp_d) $faq[] = [$T("¿Cuántas tormentas hubo en $n esta temporada?", "Quantos temporais houve em $n nesta temporada?", "How many storms has $n had this season?"),
    $T('Desde el 1 de diciembre de 2026 registramos ' . $dD($nT) . ' con rayos cerca, alertas o reportes de vecinos en ' . $n . ($nGran ? ", $nGran de ellos con granizo reportado por vecinos." : '.'),
       'Desde 1º de dezembro de 2026 registramos ' . $dD($nT) . ' com raios por perto, avisos ou relatos de vizinhos em ' . $n . ($nGran ? ", $nGran deles com granizo relatado por vizinhos." : '.'),
       'Since 1 December 2026 we have logged ' . $dD($nT) . ' with lightning nearby, warnings or neighbour reports in ' . $n . ($nGran ? ", $nGran of them with hail reported by neighbours." : '.'))];
$faq[] = [$T('¿Cómo recibo el aviso en el celular?', 'Como recebo o aviso no celular?', 'How do I get the alert on my phone?'),
    $T("Hay que abrir $marca, elegir $n y activar las notificaciones: el aviso llega cuando hay una alerta oficial o una tormenta cerca. Es gratis.", "Abra o $marca, escolha $n e ative as notificações: o aviso chega quando há um alerta oficial ou uma tempestade por perto. É grátis.", "Open $marca, pick $n and turn on notifications: you get an alert when there is an official warning or a storm nearby. It is free.")];
$faq[] = [$T("¿$marca es un servicio oficial?", "O $marca é um serviço oficial?", "Is $marca an official service?"),
    $T("No. $marca es un servicio independiente: no es un organismo del gobierno ni habla en nombre del $org. Muestra las alertas oficiales con el enlace a la fuente original." . ($P[5] ? " Ante una emergencia: {$P[5]}." : ' Ante una emergencia, hay que seguir a la Defensa Civil.'),
       "Não. O $marca é um serviço independente: não é um órgão do governo nem fala em nome do $org. Mostra os avisos oficiais com o link para a fonte original." . ($P[5] ? " Em emergência ligue {$P[5]}." : ' Em emergência, siga a Proteção Civil.'),
       "No. $marca is an independent service: it is not a government agency and does not speak for the $org. It shows official warnings with a link to the original source." . ($P[5] ? " In an emergency call {$P[5]}." : ' In an emergency, follow your local emergency services.'))];

$home = $L === 'en' ? 'https://hailahead.com/' : 'https://avisosul.com/';
$indice = $L === 'en' ? 'https://hailahead.com/cities/' : 'https://avisosul.com/granizo/';
$ld = ['@context' => 'https://schema.org', '@graph' => [
    ['@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => $tit, 'description' => $des, 'inLanguage' => $L, 'dateModified' => gmdate('c', $act ?: $ahora),
     'about' => ['@type' => 'City', 'name' => $n, 'containedInPlace' => ['@type' => 'Country', 'name' => $P[0]], 'geo' => ['@type' => 'GeoCoordinates', 'latitude' => $c['lat'], 'longitude' => $c['lon']]],
     'publisher' => ['@type' => 'Organization', 'name' => $marca, 'url' => $home, 'logo' => $home . 'icon-512.png']],
    ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => ['@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $faq)],
    ['@type' => 'BreadcrumbList', 'itemListElement' => [['@type' => 'ListItem', 'position' => 1, 'name' => $marca, 'item' => $home], ['@type' => 'ListItem', 'position' => 2, 'name' => $T('Granizo', 'Granizo', 'Hail'), 'item' => $indice], ['@type' => 'ListItem', 'position' => 3, 'name' => $n, 'item' => $url]]]]];
foreach ($av as $a) { $d1 = strtotime((string)($a['desde'] ?? '')) ?: 0; $h1 = strtotime((string)($a['hasta'] ?? '')) ?: 0;
    $ld['@graph'][] = ['@type' => 'SpecialAnnouncement', 'name' => $tAv($a), 'text' => $tAv($a) . ' — ' . $orgL, 'datePosted' => gmdate('c', $d1 ?: $ahora)] + ($h1 ? ['expires' => gmdate('c', $h1)] : []) + ['spatialCoverage' => ['@type' => 'City', 'name' => $n], 'announcementLocation' => ['@type' => 'City', 'name' => $n]] + (!empty($a['url']) && preg_match('~^https://~', $a['url']) ? ['url' => $a['url']] : []); }

$lang = $T(in_array($p, ['ar', 'uy', 'py', 'bo', 'cl', 'pe', 'ec'], true) ? 'es-' . strtoupper($p) : 'es', $p === 'br' ? 'pt-BR' : 'pt-' . strtoupper($p), 'en-' . strtoupper($p));
$app = '/' . $slug . '/';
header('Cache-Control: public, max-age=300');
echo '<!DOCTYPE html><html lang="' . $lang . '"' . ($L === 'es' ? ' data-pais="ar" data-lang="es"' : '') . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>' . h($tit) . '</title><meta name="description" content="' . h($des) . '"><link rel="canonical" href="' . $url . '"><meta property="og:type" content="website"><meta property="og:title" content="' . h($tit) . '"><meta property="og:description" content="' . h($des) . '"><meta property="og:url" content="' . $url . '"><meta property="og:image" content="' . $home . 'icon-512.png?v=3"><meta name="geo.placename" content="' . h($n) . '"><meta name="geo.position" content="' . $c['lat'] . ';' . $c['lon'] . '">' . $HEAD . $CSS . '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script></head><body>' . $CAB;
echo '<main class="pag"><div class="wrap gz"><p class="nota"><a href="' . h(parse_url($indice, PHP_URL_PATH)) . '">' . $T('Granizo', 'Granizo', 'Hail') . '</a> › ' . h($P[0]) . ' › ' . h($n) . '</p>';
echo '<h1>' . h($T("Granizo hoy en $n: ¿hay alerta de tormenta?", "Granizo hoje em $n: há aviso de temporal?", $inv ? "Snow, ice and storm warnings in $n today" : "Hail in $n today: is there a storm warning?")) . '</h1><p class="est">' . h($estado) . '</p>';
if ($rgTxt) echo '<p class="est">' . ($inv ? '<span class="rg" style="background:' . $RGC[$inv['d1']['n']] . '">❄️ ' . h(ucfirst($RGN[$inv['d1']['n']])) . '</span> ' : '') . ($rg && $rg[0][0] >= 0 ? '<span class="rg" style="background:' . $RGC[$rg[0][0]] . '">' . h(ucfirst($RGN[$rg[0][0]])) . '</span> ' : '') . h(trim($rgTxt)) . '</p>';
echo '<p class="nota">' . h($T('Actualizado el ', 'Atualizado ', 'Updated ') . $fh($act ?: $ahora) . ($conAvisos ? $T(" · alertas del $org", " · avisos do $org", " · warnings from the $org") : '') . $T(' · pronóstico de MET Norway', ' · previsão do MET Norway', ' · MET Norway forecast')) . '</p>';
if ($ry !== null) echo '<p class="est">⚡ ' . h(!empty($ry['n15'])
    ? $T("{$ry['n15']} rayos a menos de 40 km de $n en los últimos 15 minutos; el más cercano, a {$ry['km']} km.", "{$ry['n15']} raios a menos de 40 km de $n nos últimos 15 minutos; o mais próximo, a {$ry['km']} km.", "{$ry['n15']} lightning strikes within " . $dist(40) . " of $n in the last 15 minutes; the closest " . $dist($ry['km']) . " away.")
    : $T("Sin rayos a menos de 40 km de $n en los últimos 15 minutos.", "Sem raios a menos de 40 km de $n nos últimos 15 minutos.", "No lightning within " . $dist(40) . " of $n in the last 15 minutes.")) . ' <span class="nota">' . h($p === 'za' ? 'MTG satellite (EUMETSAT).' : $T('Satélite GOES-19 (NOAA).', 'Satélite GOES-19 (NOAA).', 'GOES-19 satellite (NOAA).')) . '</span></p>';
if (!empty($ry['llega'])) { $l = $ry['llega']; echo '<p class="est" style="color:#ff8a1f">' . h($T("Hay una tormenta a {$l['km']} km que se mueve a {$l['vel']} km/h: llegaría a $n en unos {$l['min']} minutos (estimación con los rayos del satélite).", "Há uma tempestade a {$l['km']} km a {$l['vel']} km/h: chegaria a $n em cerca de {$l['min']} minutos (estimativa com os raios do satélite).", "A storm " . $dist($l['km']) . " away is moving at " . $vel($l['vel']) . ": it could reach $n in about {$l['min']} minutes (estimate from satellite lightning).")) . '</p>'; }
echo '<div class="cta"><a class="btn btn-sol" href="' . $app . '">' . h($T("Ver $n en vivo y recibir el aviso", "Ver $n ao vivo e receber o aviso", "See $n live and get alerts")) . '</a><a class="btn" href="' . h($orgU) . '" target="_blank" rel="noopener">' . h($T("Ir al $org", "Ir ao $org", "Go to the $org")) . '</a></div>';

if ($conAvisos) {
    echo '<h2>' . h($T("Alertas del $org vigentes en $n", "Avisos do $org vigentes em $n", "$org warnings in force for $n")) . '</h2>';
    if ($av) foreach ($av as $a) { $k = $NIV[$a['nivel'] ?? ''] ?? 1; $d1 = strtotime((string)($a['desde'] ?? '')) ?: 0; $h1 = strtotime((string)($a['hasta'] ?? '')) ?: 0;
        echo '<div class="av" style="border-color:' . $COL[$k] . '"><b>' . h($tAv($a)) . '</b><small>' . h(($d1 ? $T('Desde el ', 'Desde ', 'From ') . $fh($d1) : '') . ($h1 ? $T(' hasta el ', ' até ', ' until ') . $fh($h1) : '')) . '</small>'
            . (!empty($a['url']) && preg_match('~^https://~', $a['url']) ? ' · <a href="' . h($a['url']) . '" target="_blank" rel="noopener">' . h($T("Ver la alerta original", "Ver o aviso original", "See the original warning")) . '</a>' : '') . '</div>'; }
    else echo '<p>' . h($T("Sin alertas vigentes para $n. Si el $org publica una, aparece acá en minutos.", "Sem avisos vigentes para $n. Se o $org publicar um, ele aparece aqui em minutos.", "No warnings in force for $n. If the $org issues one, it shows up here within minutes.")) . '</p>';
}

if ($horas) {
    echo '<h2>' . h($T("El tiempo en $n, próximas horas", "O tempo em $n, próximas horas", "Weather in $n, next hours")) . '</h2>';
    if (isset($w['temp'])) echo '<p>' . h(trim(($w['ahora']['ico'] ?? '') . ' ' . ($L === 'pt' ? ($w['ahora']['pt'] ?? '') : ($L === 'en' ? ($w['ahora']['en'] ?? $T('', '', 'Now')) : ($w['ahora']['es'] ?? '')))) . ', ' . $temp($w['temp']) . (isset($w['viento_kmh']) ? $T(', viento de ', ', vento de ', ', wind ') . $vel($w['viento_kmh']) : '')) . '</p>';
    echo '<table><tr><th>' . $T('Hora', 'Hora', 'Time') . '</th><th></th><th>' . $T('Temp.', 'Temp.', 'Temp.') . '</th><th>' . $T('Prob. de lluvia', 'Prob. de chuva', 'Chance of rain') . '</th><th>' . $T('Ráfagas', 'Rajadas', 'Gusts') . '</th></tr>';
    foreach ($horas as $x) echo '<tr><td>' . h($x['h'] ?? '') . '</td><td>' . h($x['ico'] ?? '') . '</td><td>' . h(isset($x['temp']) ? $temp($x['temp']) : '') . '</td><td>' . h($x['prob'] ?? 0) . ' %</td><td>' . h(isset($x['racha']) ? $vel($x['racha']) : '') . '</td></tr>';
    echo '</table>';
}

if ($conTorm) {
    echo '<h2>' . h($T("Tormentas en $n esta temporada", "Temporais em $n nesta temporada", "Storms in $n this season")) . '</h2>';
    echo '<p>' . h($T('Desde el 1 de diciembre de 2026: ' . $dD($nT) . ' con tormenta cerca' . ($nGran ? ", $nGran con granizo reportado" : '') . '.', 'Desde 1º de dezembro de 2026: ' . $dD($nT) . ' com temporal por perto' . ($nGran ? ", $nGran com granizo relatado" : '') . '.', 'Since 1 December 2026: ' . $dD($nT) . ' with storms nearby' . ($nGran ? ", $nGran with hail reported" : '') . '.')) . '</p>';
    echo '<table><tr><th>' . $T('Día', 'Dia', 'Day') . '</th><th>' . $T('Rayos (máx. en 10 min)', 'Raios (máx. em 10 min)', 'Lightning (max in 10 min)') . '</th><th>' . $T('Alertas y reportes', 'Avisos e relatos', 'Warnings and reports') . '</th></tr>';
    foreach (array_slice($conTorm, 0, 10, true) as $f => $e) {
        $tx = []; foreach ((array)($e['av'] ?? []) as $tt => $x) $tx[] = $L === 'pt' ? ($x['pt'] ?? $tt) : $tt;
        $vz = array_count_values(array_map(fn($v) => explode(':', (string)$v)[0], (array)($e['vz'] ?? [])));
        if (!empty($vz['granizo'])) $tx[] = $T("{$vz['granizo']} vecinos reportaron granizo", "{$vz['granizo']} vizinhos relataram granizo", "{$vz['granizo']} neighbours reported hail");
        echo '<tr><td style="white-space:nowrap">' . h($fecha(new DateTime($f))) . '</td><td>' . h(!empty($e['r']) ? $e['r'] . (isset($e['rkm']) ? $T(' · a ', ' · a ', ' · ') . $dist($e['rkm']) : '') : '—') . '</td><td>' . h(implode(' · ', $tx) ?: '—') . '</td></tr>';
    }
    echo '</table>';
} else {
    $hist = []; $fs = glob("$HD/$slug/*.json") ?: []; rsort($fs);
    foreach (array_slice($fs, 0, 45) as $f) { $x = leerj($f); $t = [];
        foreach ((array)($x['avisos'] ?? []) as $a) if (is_array($a)) { $tt = $tAv($a); if ($tt !== '' && !in_array($tt, $t, true)) $t[] = $tt; }
        if ($t) $hist[] = [basename($f, '.json'), $t]; if (count($hist) >= 6) break; }
    if ($hist) { echo '<h2>' . h($T("Alertas anteriores en $n", "Avisos anteriores em $n", "Previous warnings in $n")) . '</h2><table>';
        foreach ($hist as $x) echo '<tr><td style="white-space:nowrap">' . h($fecha(new DateTime($x[0]))) . '</td><td>' . h(implode($T(' y ', ' e ', ' and '), $x[1])) . '</td></tr>';
        echo '</table>'; }
}

if ($inv && isset((require "$R/snowday_ciudades.php")[$slug])) echo '<p class="est">🎒 <a href="/snow-day/' . $slug . '/">Will there be a snow day in ' . h($n) . '? See the chance for the next school day</a></p>';
echo '<h2>' . h($T('Preguntas frecuentes', 'Perguntas frequentes', 'Frequently asked questions')) . '</h2><dl>';
foreach ($faq as $q) echo '<dt>' . h($q[0]) . '</dt><dd>' . h($q[1]) . '</dd>';
echo '</dl>';

echo '<h2>' . h($T("Otras ciudades de " . $nomPais($p), "Outras cidades de " . $nomPais($p), "Other cities in " . (['us' => 'the United States', 'gb' => 'the United Kingdom'][$p] ?? $P[0]))) . '</h2><div class="ciu">';
foreach ($CIU as $x) if ($x['pais'] === $p && $x['slug'] !== $slug) echo '<a href="' . h(parse_url($urlDe($x), PHP_URL_PATH)) . '">' . h($x['nombre']) . '</a>';
echo '</div>';
echo '<p class="nota" style="margin-top:28px">' . h($T(
    'Fuentes: ' . ($conAvisos ? "alertas del $orgL, " : '') . 'pronóstico de MET Norway, ' . ($rg ? 'riesgo de granizo calculado con ECMWF, NOAA GFS e ICON (Deutscher Wetterdienst), ' : '') . 'rayos del satélite GOES-19 (NOAA). ' . $marca . " es un servicio independiente: no es un organismo del gobierno ni habla en nombre del $org. Un aviso puede demorarse o no llegar: ante una emergencia, hay que seguir a la Defensa Civil.",
    'Fontes: ' . ($conAvisos ? "avisos do $orgL, " : '') . 'previsão do MET Norway, ' . ($rg ? 'risco de granizo calculado com ECMWF, NOAA GFS e ICON (Deutscher Wetterdienst), ' : '') . 'raios do satélite GOES-19 (NOAA). ' . $marca . " é um serviço independente: não é um órgão do governo nem fala em nome do $org. Um aviso pode atrasar ou não chegar: em emergência siga a Defesa Civil.",
    'Sources: ' . ($conAvisos ? "warnings from the $orgL, " : '') . "MET Norway forecast" . ($rz === "rayos_us" ? " and GOES-19 satellite lightning (NOAA)" : ($p === "za" ? " and MTG satellite lightning (EUMETSAT)" : "")) . "." . (in_array($p, ["gb", "ie"], true) ? " Time delays between this page and www.meteoalarm.org are possible: for the most up to date warnings, see www.meteoalarm.org." : "") . " $marca is an independent service: it is not a government agency and does not speak for the $org. An alert can be delayed or fail to arrive: in an emergency, follow your local emergency services.")) . '</p>';
echo '</div></main>' . $PIE . '</html>';
