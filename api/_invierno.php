<?php
/* Hail Ahead - invierno del hemisferio norte (2/1/2027): textos compartidos por push.php y asistente.php.
   Los datos salen de invierno.py (bloque "inv" de datos/<ciudad>_tiempo.json) y de los avisos oficiales marcados con inv=1. */
function inv_leer($raiz, $slug, $ahora) {
    $f = "$raiz/{$slug}_tiempo.json"; $d = json_decode(@file_get_contents($f) ?: 'null', true);
    return $d && !empty($d['inv']['d1']) && $ahora - (strtotime($d['actualizado'] ?? '') ?: 0) < 6 * 3600 ? $d['inv'] : null;
}
function inv_grados($c, $us) { return $us ? (int)round($c * 9 / 5 + 32) . '°F' : (int)round($c) . '°C'; }
function inv_nieve($cm, $us) {   // altura en palabras cortas: "5 in", "12 cm"; menos de media pulgada o 1 cm, "<"
    if ($us) { $i = $cm / 2.54; return $i < 0.5 ? '<1 in' : round($i) . ' in'; }
    return $cm < 1 ? '<1 cm' : round($cm) . ' cm';
}
/* lo importante de un tramo en una línea, en inglés o español: "about 7 in of snow, ice on roads, feels like 1°F" */
function inv_texto($x, $us, $es = false) {
    $p = []; $m = $es ? ['unos ', ' de nieve', 'lluvia que se congela', 'la calle se puede congelar', 'sensación de ', 'viento de '] : ['about ', ' of snow', 'freezing rain', 'wet roads may freeze', 'feels like ', 'wind '];
    if (($x['cm'] ?? 0) >= 1) $p[] = $m[0] . inv_nieve($x['cm'], $us) . $m[1];
    if (($x['hielo'] ?? 0) >= 0.3) $p[] = $m[2]; elseif (!empty($x['rehielo'])) $p[] = $m[3];
    if (isset($x['sens']) && $x['sens'] <= -5) $p[] = $m[4] . inv_grados($x['sens'], $us);
    if (($x['viento'] ?? 0) >= 50) $p[] = $m[5] . ($us ? round($x['viento'] * 0.621371) . ' mph' : $x['viento'] . ' km/h');
    return implode(', ', $p);
}
/* qué hacer según el aviso. $lg: en, es, pt, fr */
function inv_consejo($titulo, $lg) {
    $k = preg_match('/squall/i', $titulo) ? 0 : (preg_match('/ice|icy|freezing|sleet/i', $titulo) ? 1 : (preg_match('/cold|chill|freeze|frost|low.temp/i', $titulo) ? 2 : 3));
    return [
        'en' => ['Visibility can drop to near zero in seconds: avoid driving until it passes.', 'Stay off the roads if you can and charge your phone: ice can cut the power.', 'Cover exposed skin, bring pets in and let faucets drip.', 'Get what you need before it starts and avoid driving during the worst of it.'],
        'es' => ['La visibilidad puede caer a casi cero en segundos: no manejes hasta que pase.', 'Evitá manejar y cargá el celular: el hielo puede cortar la luz.', 'Cubrite bien la piel, entrá a las mascotas y dejá gotear las canillas.', 'Comprá lo que necesites antes de que empiece y no manejes en lo peor.'],
        'pt' => ['A visibilidade pode cair a quase zero em segundos: não dirija até passar.', 'Evite dirigir e carregue o celular: o gelo pode cortar a luz.', 'Cubra bem a pele, recolha os pets e deixe as torneiras pingando.', 'Compre o que precisar antes de começar e não dirija no pior momento.'],
        'fr' => ['La visibilité peut devenir presque nulle en quelques secondes : évitez de conduire.', 'Évitez la route et chargez votre téléphone : la glace peut couper le courant.', 'Couvrez votre peau, rentrez vos animaux et laissez couler un filet d’eau.', 'Préparez-vous avant le début et évitez de conduire au plus fort.'],
    ][$lg][$k];
}
function inv_emoji($titulo) { return preg_match('/ice|icy|freezing|sleet/i', $titulo) ? '🧊 ' : (preg_match('/cold|chill|freeze|frost|low.temp/i', $titulo) ? '🥶 ' : '❄️ '); }
