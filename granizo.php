<?php
/* Aviso Sul / Alerta Sur — una página pública por ciudad, armada en el servidor con los datos en vivo (para buscadores).
   /granizo/            -> índice de ciudades
   /granizo/<slug>/     -> avisos oficiales vigentes, tiempo de las próximas horas, avisos anteriores y preguntas frecuentes
   /sitemap.xml         -> mapa del sitio (portada, páginas fijas y una por ciudad)
   Solo muestra datos que el sitio ya tiene: avisos del INMET / SMN (con enlace a la fuente) y pronóstico de MET Norway. */
$R = __DIR__;
$DD = is_dir("$R/vivo/datos") ? "$R/vivo/datos" : "$R/datos";
$HD = is_dir("$R/vivo/historial") ? "$R/vivo/historial" : "$R/historial";
$CIU = json_decode(@file_get_contents("$R/ciudades.json") ?: '[]', true) ?: [];
$CIU = array_values(array_filter($CIU, fn($x) => in_array($x['pais'] ?? '', ['ar', 'br'], true)));   // páginas públicas solo de Argentina y Brasil
$TZ = new DateTimeZone('America/Argentina/Cordoba');
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function leerj($f) { return json_decode(@file_get_contents($f) ?: '', true) ?: []; }

if (isset($_GET['sitemap'])) {
    header('Content-Type: application/xml; charset=utf-8'); header('Cache-Control: public, max-age=3600');
    $hoy = (new DateTime('now', $TZ))->format('Y-m-d');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach (['/', '/planos/', '/instalar/', '/granizo/'] as $u) echo "<url><loc>https://avisosul.com$u</loc><changefreq>daily</changefreq></url>\n";
    foreach ($CIU as $c) echo '<url><loc>https://avisosul.com/granizo/' . h($c['slug']) . "/</loc><lastmod>$hoy</lastmod><changefreq>hourly</changefreq></url>\n";
    // la app de cada ciudad de Sudamérica (las de EE.UU., Canadá, Australia y Sudáfrica son de Hail Ahead)
    foreach (json_decode(@file_get_contents("$R/ciudades.json") ?: '[]', true) ?: [] as $c) if (in_array($c['pais'] ?? '', ['ar', 'br', 'uy', 'py', 'bo'], true)) echo '<url><loc>https://avisosul.com/' . h($c['slug']) . "/</loc><changefreq>hourly</changefreq></url>\n";
    echo '</urlset>'; exit;
}

/* cabecera, pie y estilos: los mismos de las páginas fijas (se toman de /instalar/) */
$base = @file_get_contents("$R/instalar/index.html") ?: '';
preg_match('~<meta name="theme-color".*?(?=</head>)~s', $base, $m); $HEAD = $m[0] ?? '';
preg_match('~<header class="top">.*?</header>~s', $base, $m); $CAB = $m[0] ?? '';
preg_match('~<footer class="pie">.*?</body>~s', $base, $m); $PIE = $m[0] ?? '</body>';

$slug = preg_replace('/[^a-z0-9]/', '', strtolower((string)($_GET['c'] ?? '')));
$c = null; foreach ($CIU as $x) if ($x['slug'] === $slug) $c = $x;
if ($slug !== '' && !$c) { http_response_code(404); $slug = ''; }

$ahora = time();
$NIV = ['amarillo' => 1, 'naranja' => 2, 'rojo' => 3];
$COL = [1 => '#ffd23f', 2 => '#ff8a1f', 3 => '#ff3b4e'];
function avisos_de($DD, $s, $ahora) {
    $o = [];
    foreach ((array)(leerj("$DD/$s.json")['avisos'] ?? []) as $a) { $hh = strtotime((string)($a['hasta'] ?? '')) ?: 0; if ($hh && $hh < $ahora) continue; $o[] = $a; }
    return $o;
}
$CSS = '<style>.gz{max-width:860px}.gz h1{font-size:clamp(30px,5vw,46px);margin:8px 0 10px}.gz h2{font-size:22px;margin:34px 0 10px}.gz .est{font-size:19px;line-height:1.45;margin:0 0 6px}
.gz .av{border-left:5px solid #ffd23f;background:rgba(255,255,255,.05);border-radius:0 12px 12px 0;padding:12px 16px;margin:10px 0}.gz .av b{display:block;font-size:18px}.gz .av small{opacity:.8}
.gz table{border-collapse:collapse;width:100%;font-size:15px}.gz td,.gz th{padding:7px 8px;border-bottom:1px solid rgba(255,255,255,.1);text-align:left}.gz th{font-weight:600;opacity:.75;font-size:13px}
.gz .cta{display:flex;gap:12px;flex-wrap:wrap;margin:18px 0 6px}.gz .ciu{display:flex;flex-wrap:wrap;gap:8px 14px;font-size:15px}.gz .nota{font-size:13.5px;opacity:.75;line-height:1.5}.gz dt{font-weight:700;margin-top:14px}.gz dd{margin:4px 0 0;opacity:.9}
.gz .pais{font-size:13px;opacity:.7;margin:18px 0 6px}</style>';

if (!$c) {   /* ---------- índice ---------- */
    $tit = 'Granizo hoje, cidade por cidade | Aviso Sul';
    $des = 'Avisos oficiais de granizo e temporal vigentes agora em cada cidade do Sul do Brasil e do centro da Argentina, com link para o INMET e o SMN.';
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>' . h($tit) . '</title><meta name="description" content="' . h($des) . '"><link rel="canonical" href="https://avisosul.com/granizo/">' . $HEAD . $CSS . '</head><body data-tit-es="Granizo hoy, ciudad por ciudad | Alerta Sur">' . $CAB;
    echo '<main class="pag"><div class="wrap gz"><h1 data-es="Granizo hoy, ciudad por ciudad">Granizo hoje, cidade por cidade</h1><p class="est" data-es="Elegí tu ciudad para ver si hay un aviso oficial vigente y cómo viene el tiempo en las próximas horas.">Escolha a sua cidade para ver se há um aviso oficial vigente e como fica o tempo nas próximas horas.</p>';
    foreach (['br' => 'Brasil', 'ar' => 'Argentina'] as $p => $np) {
        echo '<p class="pais">' . $np . '</p><div class="ciu">';
        foreach ($CIU as $x) if ($x['pais'] === $p) { $n = 0; foreach (avisos_de($DD, $x['slug'], $ahora) as $a) $n = max($n, $NIV[$a['nivel'] ?? ''] ?? 1);
            echo '<a href="/granizo/' . h($x['slug']) . '/">' . ($n ? '<span style="color:' . $COL[$n] . '">●</span> ' : '') . h($x['nombre']) . '</a>'; }
        echo '</div>';
    }
    echo '<p class="nota" style="margin-top:26px" data-es="El punto de color marca las ciudades con aviso oficial vigente. Servicio independiente: los avisos son del INMET y del SMN.">O ponto colorido marca as cidades com aviso oficial vigente. Serviço independente: os avisos são do INMET e do SMN.</p></div></main>' . $PIE . '</html>';
    exit;
}

/* ---------- página de una ciudad ---------- */
$es = $c['pais'] === 'ar'; $n = $c['nombre']; $marca = $es ? 'Alerta Sur' : 'Aviso Sul'; $org = $es ? 'SMN' : 'INMET';
$orgL = $es ? 'Servicio Meteorológico Nacional' : 'Instituto Nacional de Meteorologia';
$orgU = $es ? 'https://www.smn.gob.ar/alertas' : 'https://avisos.inmet.gov.br/';
$av = avisos_de($DD, $slug, $ahora); $w = leerj("$DD/{$slug}_tiempo.json"); $dat = leerj("$DD/$slug.json");
$act = strtotime((string)($dat['actualizado'] ?? '')) ?: 0;
$ry = null; $rf = (getenv('AVISOSUL_DATOS') ?: dirname($R) . '/datos_privados') . '/rayos.json';
if (is_file($rf)) { $rj = leerj($rf); if ($ahora - (int)($rj['ultimo'] ?? 0) < 30 * 60) $ry = $rj['ciudades'][$slug] ?? ['n15' => 0]; }
$fh = function ($t, $conDia = true) use ($TZ, $es) { if (!$t) return ''; $d = (new DateTime("@$t"))->setTimezone($TZ);
    $dias = $es ? ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'] : ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
    return ($conDia ? $dias[(int)$d->format('w')] . ' ' . $d->format('j/n') . ($es ? ' a las ' : ' às ') : '') . $d->format('H:i'); };
$max = 0; foreach ($av as $a) $max = max($max, $NIV[$a['nivel'] ?? ''] ?? 1);
$tAv = function ($a) use ($es) { return $es ? ($a['titulo_es'] ?? ($a['titulo_pt'] ?? '')) : ($a['titulo_pt'] ?? ($a['titulo_es'] ?? '')); };
if ($av) $estado = $es ? "Sí: hay " . (count($av) > 1 ? count($av) . " alertas vigentes" : "una alerta vigente") . " del $org para $n. La más fuerte es «" . $tAv($av[0]) . "»."
                       : "Sim: há " . (count($av) > 1 ? count($av) . " avisos vigentes" : "um aviso vigente") . " do $org para $n. O mais forte é “" . $tAv($av[0]) . "”.";
else $estado = $es ? "Ahora no hay alertas del $org vigentes para $n." : "Agora não há avisos do $org vigentes para $n.";
$tit = $es ? "Granizo en $n hoy: alertas del SMN y pronóstico | Alerta Sur" : "Granizo em $n hoje: avisos do INMET e previsão | Aviso Sul";
$des = $estado . ($es ? " Tiempo de las próximas horas y avisos anteriores, con enlace a la fuente oficial." : " Tempo das próximas horas e avisos anteriores, com link para a fonte oficial.");
$url = "https://avisosul.com/granizo/$slug/";

$horas = array_slice((array)($w['horas'] ?? []), 0, 8); $pmax = 0; $hmax = '';
$conProb = $horas && isset($horas[0]['prob']);   // con MET Norway no hay probabilidad: se usan los mm previstos
$mmax = 0.0; $hmm = '';
foreach ($horas as $x) { if (($x['prob'] ?? 0) > $pmax) { $pmax = (int)$x['prob']; $hmax = (string)($x['h'] ?? ''); }
    if ((float)($x['mm'] ?? 0) > $mmax) { $mmax = (float)$x['mm']; $hmm = (string)($x['h'] ?? ''); } }
$mmTxt = str_replace('.', ',', (string)round($mmax, 1));
$faq = [];
$faq[] = [$es ? "¿Hay alerta de granizo o tormenta hoy en $n?" : "Há aviso de granizo ou temporal hoje em $n?", $estado . ($es ? " Las alertas las emite el $orgL; esta página las muestra apenas se publican." : " Os avisos são emitidos pelo $orgL; esta página os mostra assim que são publicados.")];
if ($horas && !$conProb) $faq[] = [$es ? "¿A qué hora puede llover en $n?" : "A que horas pode chover em $n?", $mmax >= 0.5 ? ($es ? "En las próximas horas, la lluvia más fuerte prevista es de $mmTxt mm en una hora, cerca de las $hmm, según el pronóstico de MET Norway." : "Nas próximas horas, a chuva mais forte prevista é de $mmTxt mm em uma hora, por volta das $hmm, segundo a previsão do MET Norway.") : ($es ? "Para las próximas horas el pronóstico de MET Norway no prevé lluvia importante." : "Para as próximas horas a previsão do MET Norway não indica chuva importante.")];
elseif ($horas) $faq[] = [$es ? "¿A qué hora puede llover en $n?" : "A que horas pode chover em $n?", $pmax >= 30 ? ($es ? "En las próximas horas, la mayor probabilidad de lluvia es de $pmax % cerca de las $hmax, según el pronóstico de MET Norway." : "Nas próximas horas, a maior probabilidade de chuva é de $pmax % por volta das $hmax, segundo a previsão do MET Norway.") : ($es ? "Para las próximas horas el pronóstico de MET Norway da poca probabilidad de lluvia (máximo $pmax %)." : "Para as próximas horas a previsão do MET Norway indica pouca probabilidade de chuva (máximo $pmax %).")];
$faq[] = [$es ? "¿Cómo recibo el aviso en el celular?" : "Como recebo o aviso no celular?", $es ? "Abrí $marca, elegí $n y activá las notificaciones: te llega el aviso cuando el $org publica una alerta para tu ciudad. Es gratis." : "Abra o $marca, escolha $n e ative as notificações: o aviso chega quando o $org publica um alerta para a sua cidade. É grátis."];
$faq[] = [$es ? "¿$marca es un servicio oficial?" : "O $marca é um serviço oficial?", $es ? "No. $marca es un servicio independiente: no es un organismo del gobierno ni habla en nombre del SMN. Muestra las alertas oficiales con el enlace a la fuente original. En una emergencia llamá al 103 (Defensa Civil) o al 100 (Bomberos)." : "Não. O $marca é um serviço independente: não é um órgão do governo nem fala em nome do INMET. Mostra os avisos oficiais com o link para a fonte original. Em emergência ligue 199 (Defesa Civil) ou 193 (Bombeiros)."];
$ld = ['@context' => 'https://schema.org', '@graph' => [
    ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => ['@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $faq)],
    ['@type' => 'BreadcrumbList', 'itemListElement' => [['@type' => 'ListItem', 'position' => 1, 'name' => $marca, 'item' => 'https://avisosul.com/'], ['@type' => 'ListItem', 'position' => 2, 'name' => 'Granizo', 'item' => 'https://avisosul.com/granizo/'], ['@type' => 'ListItem', 'position' => 3, 'name' => $n, 'item' => $url]]]]];

header('Cache-Control: public, max-age=300');
echo '<!DOCTYPE html><html lang="' . ($es ? 'es-AR' : 'pt-BR') . '"' . ($es ? ' data-pais="ar"' : '') . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>' . h($tit) . '</title><meta name="description" content="' . h($des) . '"><link rel="canonical" href="' . $url . '"><meta property="og:title" content="' . h($tit) . '"><meta property="og:description" content="' . h($des) . '"><meta property="og:url" content="' . $url . '"><meta property="og:image" content="https://avisosul.com/icon-512.png?v=3">' . $HEAD . $CSS . '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script></head><body>' . $CAB;
echo '<main class="pag"><div class="wrap gz"><p class="nota"><a href="/granizo/">Granizo</a> › ' . h($n) . '</p>';
echo '<h1>' . h($es ? "¿Hay alerta de tormenta o granizo hoy en $n?" : "Há aviso de temporal ou granizo hoje em $n?") . '</h1><p class="est">' . h($estado) . '</p>';
echo '<p class="nota">' . h(($es ? 'Actualizado el ' : 'Atualizado ') . $fh($act ?: $ahora) . ($es ? " · alertas del $org y pronóstico de MET Norway" : " · avisos do $org e previsão do MET Norway")) . '</p>';
if ($ry !== null) echo '<p class="est">⚡ ' . h(!empty($ry['n15']) ? ($es ? "{$ry['n15']} rayos a menos de 40 km de $n en los últimos 15 minutos; el más cercano, a {$ry['km']} km." : "{$ry['n15']} raios a menos de 40 km de $n nos últimos 15 minutos; o mais próximo, a {$ry['km']} km.") : ($es ? "Sin rayos a menos de 40 km de $n en los últimos 15 minutos." : "Sem raios a menos de 40 km de $n nos últimos 15 minutos.")) . ' <span class="nota">' . ($es ? 'Satélite GOES-19 (NOAA).' : 'Satélite GOES-19 (NOAA).') . '</span></p>';
if (!empty($ry['llega'])) { $l = $ry['llega']; echo '<p class="est" style="color:#ff8a1f">' . h($es ? "Hay una tormenta a {$l['km']} km que se mueve hacia el {$l['hacia']} a {$l['vel']} km/h: llegaría a $n en unos {$l['min']} minutos (estimación con los rayos del satélite)." : "Há uma tempestade a {$l['km']} km a {$l['vel']} km/h: chegaria a $n em cerca de {$l['min']} minutos (estimativa com os raios do satélite).") . '</p>'; }
echo '<div class="cta"><a class="btn btn-sol" href="/app/">' . h($es ? 'Recibir el aviso en mi celular' : 'Receber o aviso no meu celular') . '</a><a class="btn" href="' . $orgU . '" target="_blank" rel="noopener">' . h($es ? "Ver las alertas en el $org" : "Ver os avisos no $org") . '</a></div>';

echo '<h2>' . h($es ? "Alertas del $org vigentes" : "Avisos do $org vigentes") . '</h2>';
if ($av) foreach ($av as $a) { $k = $NIV[$a['nivel'] ?? ''] ?? 1; $d1 = strtotime((string)($a['desde'] ?? '')) ?: 0; $h1 = strtotime((string)($a['hasta'] ?? '')) ?: 0;
    echo '<div class="av" style="border-color:' . $COL[$k] . '"><b>' . h($tAv($a)) . '</b><small>' . h(($d1 ? ($es ? 'Desde el ' : 'Desde ') . $fh($d1) : '') . ($h1 ? ($es ? ' hasta el ' : ' até ') . $fh($h1) : '')) . '</small>'
        . (!empty($a['url']) && preg_match('~^https://~', $a['url']) ? ' · <a href="' . h($a['url']) . '" target="_blank" rel="noopener">' . h($es ? "Ver la alerta original en el $org" : "Ver o aviso original no $org") . '</a>' : '') . '</div>'; }
else echo '<p>' . h($es ? "Sin alertas vigentes para $n. Si el $org publica una, aparece acá en minutos." : "Sem avisos vigentes para $n. Se o $org publicar um, ele aparece aqui em minutos.") . '</p>';

if ($horas) {
    echo '<h2>' . h($es ? "El tiempo en $n, próximas horas" : "O tempo em $n, próximas horas") . '</h2>';
    if (isset($w['temp'])) echo '<p>' . h(($w['ahora']['ico'] ?? '') . ' ' . ($es ? ($w['ahora']['es'] ?? '') : ($w['ahora']['pt'] ?? '')) . ', ' . $w['temp'] . '°' . (isset($w['viento_kmh']) ? ($es ? ', viento de ' : ', vento de ') . $w['viento_kmh'] . ' km/h' : '')) . '</p>';
    echo '<table><tr><th>' . ($es ? 'Hora' : 'Hora') . '</th><th></th><th>' . ($es ? 'Temp.' : 'Temp.') . '</th><th>' . ($conProb ? ($es ? 'Prob. de lluvia' : 'Prob. de chuva') : ($es ? 'Lluvia' : 'Chuva')) . '</th><th>' . ($conProb ? ($es ? 'Ráfagas' : 'Rajadas') : ($es ? 'Viento' : 'Vento')) . '</th></tr>';
    foreach ($horas as $x) echo '<tr><td>' . h($x['h'] ?? '') . '</td><td>' . h($x['ico'] ?? '') . '</td><td>' . h($x['temp'] ?? '') . '°</td><td>' . ($conProb ? h($x['prob'] ?? 0) . ' %' : h(str_replace('.', ',', (string)round((float)($x['mm'] ?? 0), 1))) . ' mm') . '</td><td>' . h($conProb ? ($x['racha'] ?? '') : ($x['viento'] ?? '')) . ' km/h</td></tr>';
    echo '</table>';
}

$hist = []; $fs = glob("$HD/$slug/*.json") ?: []; rsort($fs);
foreach (array_slice($fs, 0, 45) as $f) { $x = leerj($f); $t = [];
    foreach ((array)($x['avisos'] ?? []) as $a) if (is_array($a)) { $tt = $tAv($a); if ($tt !== '' && !in_array($tt, $t, true)) $t[] = $tt; }
    if ($t) $hist[] = [basename($f, '.json'), $t]; if (count($hist) >= 6) break; }
if ($hist) { echo '<h2>' . h($es ? "Alertas anteriores en $n" : "Avisos anteriores em $n") . '</h2><table>';
    foreach ($hist as $x) echo '<tr><td style="white-space:nowrap">' . h((new DateTime($x[0], $TZ))->format('j/n/Y')) . '</td><td>' . h(implode($es ? ' y ' : ' e ', $x[1])) . '</td></tr>';
    echo '</table>'; }

echo '<h2>' . h($es ? 'Preguntas frecuentes' : 'Perguntas frequentes') . '</h2><dl>';
foreach ($faq as $q) echo '<dt>' . h($q[0]) . '</dt><dd>' . h($q[1]) . '</dd>';
echo '</dl>';

echo '<h2>' . h($es ? 'Otras ciudades' : 'Outras cidades') . '</h2><div class="ciu">';
foreach ($CIU as $x) if ($x['pais'] === $c['pais'] && $x['slug'] !== $slug) echo '<a href="/granizo/' . h($x['slug']) . '/">' . h($x['nombre']) . '</a>';
echo '</div>';
echo '<p class="nota" style="margin-top:28px">' . ($es
    ? 'Fuentes: alertas del <a href="https://www.smn.gob.ar/alertas" target="_blank" rel="noopener">Servicio Meteorológico Nacional</a> y pronóstico de MET Norway. Alerta Sur es un servicio independiente: no es un organismo del gobierno ni habla en nombre del SMN. Un aviso puede demorarse o no llegar: ante una emergencia seguí a Defensa Civil.'
    : 'Fontes: avisos do <a href="https://avisos.inmet.gov.br/" target="_blank" rel="noopener">INMET</a> e previsão do MET Norway. O Aviso Sul é um serviço independente: não é um órgão do governo nem fala em nome do INMET. Um aviso pode atrasar ou não chegar: em emergência siga a Defesa Civil.') . '</p>';
echo '</div></main>' . $PIE . '</html>';
