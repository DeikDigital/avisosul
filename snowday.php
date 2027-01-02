<?php
/* Hail Ahead — ¿mañana hay clases? hailahead.com/snow-day/ y /snow-day/<ciudad>/ (prueba de Ontario, 2/1/2027).
   Lo incluye granizo.php, que trae las plantillas, los avisos y las ciudades. Corte de la prueba: 28/2/2027.
   Un solo número: probabilidad estimada de que se suspendan los micros o las clases por el tiempo. Es una estimación propia con
   el pronóstico de MET Norway (bloque "esc" de invierno.py) y los avisos de Environment Canada; no está calibrada con suspensiones reales.
   Entran chicos: sin píxel ni medición de terceros, sin pedir datos; el texto les habla a los padres. */
$SD = require __DIR__ . '/snowday_ciudades.php';
/* días sin clase del calendario de Ontario 2026-27 (files.ontario.ca) */
function sd_sin_clase($f) {
    if ((int)date('N', strtotime($f)) >= 6) return true;
    foreach ([['2026-12-21', '2027-01-01'], ['2027-02-15', '2027-02-15'], ['2027-03-15', '2027-03-19'], ['2027-03-26', '2027-03-29'], ['2027-05-24', '2027-05-24'], ['2027-06-30', '2027-09-06']] as $r)
        if ($f >= $r[0] && $f <= $r[1]) return true;
    return false;
}
function sd_proximo($ahora, $tz) {
    $d = (new DateTime("@$ahora"))->setTimezone($tz); if ((int)$d->format('G') >= 9) $d->modify('+1 day');
    while (sd_sin_clase($d->format('Y-m-d'))) $d->modify('+1 day');
    return $d->format('Y-m-d');
}
function sd_escala($v, $p) {   // interpola entre pares [valor, %]
    if ($v <= $p[0][0]) return $p[0][1];
    for ($i = 1; $i < count($p); $i++) if ($v <= $p[$i][0]) return $p[$i - 1][1] + ($p[$i][1] - $p[$i - 1][1]) * ($v - $p[$i - 1][0]) / ($p[$i][0] - $p[$i - 1][0]);
    return end($p)[1];
}
/* % de 0 a 95, de a 5, y los motivos. $x = mañana de "esc"; $av = avisos vigentes; $frio = corte de sensación publicado */
function sd_prob($x, $av, $tz, $frio) {
    $cm = $x['cm'] + 0.3 * $x['mad'];   // lo que cae de madrugada pesa más: no da tiempo a limpiar
    $n = sd_escala($cm, [[1, 0], [3, 8], [6, 25], [12, 55], [20, 80], [30, 92]]);
    $h = sd_escala($x['hielo'], [[0, 0], [0.3, 30], [2, 60], [6, 88]]);
    $f = $frio !== null && $x['sens'] <= $frio ? 92 : sd_escala(-$x['sens'], [[25, 0], [30, 12], [35, 35], [42, 75]]);
    $v = $x['cm'] >= 3 ? sd_escala($x['viento'], [[30, 0], [50, 20], [70, 40]]) : 0;
    $o = 0; $of = '';
    $a = (new DateTime($x['f'] . ' 04:00', $tz))->getTimestamp(); $b = $a + 5 * 3600;
    foreach ($av as $w) if (!empty($w['inv']) && strtotime($w['desde'] ?? '') < $b && strtotime($w['hasta'] ?? '') > $a) {
        $k = ['amarillo' => 15, 'naranja' => 40, 'rojo' => 75][$w['nivel'] ?? ''] ?? 15; if ($k > $o) { $o = $k; $of = (string)($w['titulo_en'] ?? ''); } }
    $q = 1; foreach ([$n, $h, $f, $v, $o] as $k) $q *= 1 - $k / 100;
    $por = [];
    if ($x['cm'] >= 1) $por[] = 'about ' . round($x['cm']) . ' cm of snow between 6 p.m. and 9 a.m.';
    if ($x['hielo'] >= 0.3) $por[] = 'freezing rain or ice';
    if ($x['sens'] <= -20) $por[] = 'a wind chill near ' . $x['sens'] . ' at 7 a.m.';
    if ($v >= 10) $por[] = 'blowing snow with wind up to ' . $x['viento'] . ' km/h';
    if ($of !== '') $por[] = 'an Environment Canada notice (' . $of . ')';
    return [min(95, (int)(round((1 - $q) * 20) * 5)), $por];
}
$sdTxt = fn($p) => $p < 5 ? 'under 5%' : $p . '%';
$sdNom = fn($p) => $p < 15 ? ['Unlikely', '#7fd18b'] : ($p < 40 ? ['Possible', '#ffd23f'] : ($p < 70 ? ['Good chance', '#ff8a1f'] : ['Very likely', '#ff6b78']));
/* [fecha del próximo día de clase, % o null, motivos, actualizado] */
$sdDe = function ($s) use ($DD, $SD, $ahora) {
    $tz = new DateTimeZone('America/Toronto'); $f = sd_proximo($ahora, $tz); $w = leerj("$DD/{$s}_tiempo.json"); $t = strtotime((string)($w['actualizado'] ?? '')) ?: 0;
    $x = null; if ($ahora - $t < 6 * 3600) foreach ((array)($w['esc'] ?? []) as $e) if (($e['f'] ?? '') === $f) $x = $e;
    if (!$x) return [$f, null, [], $t];
    [$p, $por] = sd_prob($x, avisos_de($DD, $s, $ahora), $tz, $SD[$s][3]);
    return [$f, $p, $por, $t];
};
$nomC = []; foreach ($CIU as $x) $nomC[$x['slug']] = $x['nombre'];
$fhSD = fn($x, $tz) => ($k = strtotime((string)$x)) ? (new DateTime("@$k"))->setTimezone($tz)->format('l g:i a') : '';
$diaL = fn($f) => (new DateTime($f))->format('l, F j');

/* visitas por día y origen, sin datos de la persona: con esto se decide el 28/2 si la prueba sigue */
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
if (PHP_SAPI !== 'cli' && $ua !== '' && !preg_match('/bot|crawl|spider|slurp|preview|facebookexternal|whatsapp|curl|python|wget|headless|monitor/i', $ua)) {
    $rh = strtolower((string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
    $de = preg_match('/(^|\.)google\./', $rh) ? 'google' : (preg_match('/bing|duckduckgo|yahoo|ecosia/', $rh) ? 'otro_buscador' : (preg_match('/(^|\.)hailahead\.com$/', $rh) ? 'interno' : ($rh === '' ? 'directo' : 'otro_sitio')));
    if (isset($_GET['s']) && $de !== 'interno') $de = 'compartido';
    if ($fp = @fopen("$PRIV/snowday_visitas.json", 'c+')) { if (flock($fp, LOCK_EX)) {
        $j = json_decode(stream_get_contents($fp) ?: '{}', true) ?: []; $k = ($slug ?: 'indice') . '|' . $de; $hd = gmdate('Y-m-d');
        $j[$hd][$k] = ($j[$hd][$k] ?? 0) + 1; ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($j)); fflush($fp); flock($fp, LOCK_UN); } fclose($fp); }
}

if ($c && !isset($SD[$slug])) { http_response_code(404); $c = null; $slug = ''; }
$PIE = preg_replace('~<script[^>]*medir\.js[^>]*></script>~', '', $PIE);
$CSS .= '<style>.sd{background:rgba(255,255,255,.05);border-radius:16px;padding:20px 22px;margin:18px 0}.sd .n{font-size:clamp(52px,14vw,84px);font-weight:800;line-height:1}.sd .k{font-size:20px;font-weight:700;margin-top:6px}.sd ul{margin:10px 0 0;padding-left:20px}.sdl a{display:flex;justify-content:space-between;gap:12px;padding:12px 4px;border-bottom:1px solid rgba(255,255,255,.1);font-size:18px}.gz button.btn{font:inherit;font-weight:700;cursor:pointer}</style>';
$cab = fn($tit, $des, $url, $og, $ld) => '<!DOCTYPE html><html lang="en-CA"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>' . h($tit) . '</title><meta name="description" content="' . h($des) . '"><link rel="canonical" href="' . $url . '"><meta property="og:type" content="website"><meta property="og:title" content="' . h($og) . '"><meta property="og:description" content="' . h($des) . '"><meta property="og:url" content="' . $url . '"><meta property="og:image" content="https://hailahead.com/icon-512.png?v=3">' . $HEAD . $CSS . ($ld ? '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' : '') . '</head><body>' . $CAB . '<main class="pag"><div class="wrap gz">';
$nota = '<p class="nota" style="margin-top:28px">This is our own estimate from the MET Norway forecast and Environment and Climate Change Canada alerts. It has not been tested against past cancellations and it is not an official decision: only your school board or bus service can cancel. Hail Ahead is an independent service.</p>';
header('Cache-Control: public, max-age=300');

if (!$c) {
    $f = sd_proximo($ahora, new DateTimeZone('America/Toronto'));
    echo $cab('Snow Day Predictor Ontario: chances by city | Hail Ahead', 'Chance that school buses or classes are cancelled for winter weather on the next school day in Barrie, Orillia, Ottawa, Hamilton, Kitchener and Waterloo.', 'https://hailahead.com/snow-day/', 'Snow day chances in Ontario', null);
    echo '<h1>Snow day chances in Ontario</h1><p class="est">Estimated chance that school buses or classes are cancelled for winter weather on ' . h($diaL($f)) . ', the next school day.</p><div class="sdl">';
    foreach ($SD as $s => $_) { $r = $sdDe($s); echo '<a href="/snow-day/' . $s . '/"><span>' . h($nomC[$s] ?? $s) . '</span><b>' . ($r[1] === null ? '—' : h(ucfirst($sdTxt($r[1])))) . '</b></a>'; }
    echo '</div>' . $nota . '</div></main>' . $PIE . '</html>'; return;
}

[$f, $p, $por, $t] = $sdDe($slug); $n = $c['nombre']; $url = "https://hailahead.com/snow-day/$slug/"; $S = $SD[$slug]; $dl = $diaL($f);
$TZ = new DateTimeZone('America/Toronto'); $lejos = (strtotime($f) - strtotime((new DateTime("@$ahora"))->setTimezone($TZ)->format('Y-m-d'))) / 86400;
$av = array_values(array_filter(avisos_de($DD, $slug, $ahora), fn($a) => !empty($a['inv'])));
$res = $p === null ? "We do not have a forecast for $dl, the next school day in $n, yet." : "The chance that school buses or classes are cancelled in $n on $dl is " . $sdTxt($p) . '.';
$mot = $por ? 'The forecast shows ' . (count($por) > 1 ? implode(', ', array_slice($por, 0, -1)) . ' and ' . end($por) : $por[0]) . '.' : 'No significant snow, ice or extreme cold is in the forecast for that morning.';
$mot = preg_replace('/\.\.$/', '.', $mot);
$faq = [
    ["Will there be a snow day in $n on $dl?", $res . ($p === null ? '' : " $mot") . ' This is an estimate, not an official decision.'],
    ["Do schools in $n close when buses are cancelled?", $S[2]],
    ["Where is the official answer for $n?", 'Bus cancellations are announced by ' . $S[0] . ', usually early in the morning. Check its website and your school board before leaving home.'],
    ['How is the chance calculated?', 'We look at snow from 6 p.m. to 9 a.m. (overnight snow counts more), freezing rain, wind chill at 7 a.m., blowing snow and Environment Canada alerts. We have not tested it against past cancellations, so use it to plan, not to decide.'],
];
$ld = ['@context' => 'https://schema.org', '@graph' => [
    ['@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => "Snow Day Predictor $n", 'inLanguage' => 'en-CA', 'dateModified' => gmdate('c', $t ?: $ahora)],
    ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => ['@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $faq)]]];
echo $cab("Snow Day Predictor $n: chance for " . (new DateTime($f))->format('D, M j') . ' | Hail Ahead', $res . ($p === null ? '' : " $mot"), $url, $p === null ? "Snow day chances in $n" : "$n snow day chance for " . (new DateTime($f))->format('l') . ': ' . $sdTxt($p), $ld);
echo '<p class="nota"><a href="/snow-day/">Snow day chances</a> › ' . h($n) . '</p><h1>Will there be a snow day in ' . h($n) . '?</h1>';
if ($p === null) echo '<div class="sd"><div class="k">' . h($res) . '</div><p>Check back closer to the day.</p></div>';
else { [$nm, $col] = $sdNom($p);
    echo '<div class="sd"><div>' . h($dl) . ($lejos > 1 ? ' (next school day)' : '') . '</div><div class="n" style="color:' . $col . '">' . ($p < 5 ? '&lt;5%' : $p . '%') . '</div><div class="k">' . $nm . '</div><p style="margin:10px 0 0">' . h($mot) . '</p>'
        . ($lejos > 2 ? '<p class="nota">This is an early look: forecasts this far ahead can change a lot.</p>' : '') . '</div>'; }
echo '<p class="nota">Estimated chance that buses or classes are cancelled. ' . ($t ? 'Updated ' . h((new DateTime("@$t"))->setTimezone($TZ)->format('l g:i a')) . '.' : '') . '</p>';
echo '<div class="cta"><button class="btn btn-sol" id="sh" type="button">Share with other parents</button><a class="btn" href="/' . $slug . '/?utm_source=snowday&amp;utm_medium=web&amp;utm_content=' . $slug . '">Get free winter alerts for ' . h($n) . '</a><a class="btn" href="' . h($S[1]) . '" target="_blank" rel="noopener">Official bus status</a></div>';
echo '<p class="nota">Parents: turn on notifications in the app to hear the evening before when heavy snow, ice or dangerous cold is forecast for ' . h($n) . '. It is free.</p>';
if ($av) { echo '<h2>Environment Canada winter alerts for ' . h($n) . '</h2>';
    foreach ($av as $a) echo '<div class="av" style="border-color:' . $COL[$NIV[$a['nivel'] ?? ''] ?? 1] . '"><b>' . h($a['titulo_en'] ?? '') . '</b><small>' . h('From ' . $fhSD($a['desde'] ?? '', $TZ) . ' until ' . $fhSD($a['hasta'] ?? '', $TZ)) . '</small></div>'; }
echo '<h2>Questions parents ask</h2><dl>'; foreach ($faq as $q) echo '<dt>' . h($q[0]) . '</dt><dd>' . h($q[1]) . '</dd>'; echo '</dl>';
echo '<h2>Other Ontario cities</h2><div class="ciu">'; foreach ($SD as $s => $_) if ($s !== $slug) echo '<a href="/snow-day/' . $s . '/">' . h($nomC[$s] ?? $s) . '</a>'; echo '<a href="/hail/' . $slug . '/">' . h($n) . ' weather warnings</a></div>' . $nota . '</div></main>';
$msg = $p === null ? "Snow day chances in $n" : "$n snow day chance for " . (new DateTime($f))->format('l') . ': ' . $sdTxt($p);
echo '<script>(function(){var b=document.getElementById("sh"),t=' . json_encode($msg, JSON_HEX_TAG) . ',u=' . json_encode($url . '?s=1') . ';b.addEventListener("click",function(){if(navigator.share){navigator.share({title:t,text:t,url:u}).catch(function(){});return}var ok=function(){b.textContent="Link copied"};if(navigator.clipboard)navigator.clipboard.writeText(t+" "+u).then(ok,function(){prompt("Copy this link",u)});else prompt("Copy this link",u)})})()</script>' . $PIE . '</html>';
