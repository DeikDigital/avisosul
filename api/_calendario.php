<?php
/* Calendario de países (rotación por temporada de tormentas), para /admin/ y la sala de control.
   Objetivo de Deik (6/12/2026): tener siempre activas como mínimo 1 y como máximo 2 alertas/campañas por día, todo el año,
   rotando países por hemisferio y temporada. Detalle en el Claude Doc "Calendario de países de Aviso Sul / Hail Ahead".
   Necesita leer() (admin.php) y ma_cfg() (anuncios_auto.php). Solo lectura. */

function calendario_paises($ahora = null, $real = null) {   // $real: campañas ACTIVAS en Meta (meta_campanas_activas), si se pudo preguntar
    $ahora = $ahora ?: time();
    $mes = (int)(new DateTime('@' . $ahora))->setTimezone(new DateTimeZone('America/Argentina/Cordoba'))->format('n');
    // temporada por mes (índice 1..12): 2 = fuerte, 1 = algo, 0 = baja
    $P = [
        ['c' => 'ar', 'n' => 'Argentina', 'f' => '🇦🇷', 'app' => 'Aviso Sul', 'disp' => 'rayos', 'est' => 'activo',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 1, 2, 2, 2], 'pago' => 'Mercado Pago'],
        ['c' => 'br', 'n' => 'Brasil', 'f' => '🇧🇷', 'app' => 'Aviso Sul', 'disp' => 'rayos', 'est' => 'activo',
         'm' => [0, 2, 2, 2, 1, 0, 0, 0, 0, 1, 2, 2, 2], 'pago' => 'Hotmart'],
        ['c' => 'uy', 'n' => 'Uruguay', 'f' => '🇺🇾', 'app' => 'Alerta Sur', 'disp' => 'rayos', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 2, 1, 0, 0, 0, 0, 1, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo y campañas en Meta'],
        ['c' => 'py', 'n' => 'Paraguay', 'f' => '🇵🇾', 'app' => 'Alerta Sur', 'disp' => 'rayos', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 2, 1, 1, 0, 0, 0, 1, 2, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo y campañas en Meta'],
        ['c' => 'bo', 'n' => 'Bolivia', 'f' => '🇧🇴', 'app' => 'Alerta Sur', 'disp' => 'rayos', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo y campañas en Meta (Santa Cruz)'],
        // Chile (13/12/2026): ciudades completas en la app (Alerta Sur, textos con tú), Premium gratis hasta que Paddle cobre.
        // Temporada: sistemas frontales con lluvia y viento de mayo a agosto; tormentas del invierno altiplánico en el norte en enero y febrero.
        ['c' => 'cl', 'n' => 'Chile', 'f' => '🇨🇱', 'app' => 'Alerta Sur', 'disp' => 'rayos', 'est' => 'abierto gratis',
         'm' => [0, 1, 1, 0, 0, 1, 2, 2, 1, 0, 0, 0, 0], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo; sin avisos oficiales automáticos (DMC/SENAPRED)'],
        // Perú y Ecuador (13/12/2026): ciudades en la app con textos con tú; la caja de rayos llega a -82° (ola 2, El Niño: lluvias en la costa norte).
        ['c' => 'pe', 'n' => 'Perú', 'f' => '🇵🇪', 'app' => 'Alerta Sur', 'disp' => 'rayos', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 2, 1, 0, 0, 0, 0, 0, 0, 1, 1], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo; sin avisos oficiales automáticos (SENAMHI)'],
        ['c' => 'ec', 'n' => 'Ecuador', 'f' => '🇪🇨', 'app' => 'Alerta Sur', 'disp' => 'rayos', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 2, 2, 1, 0, 0, 0, 0, 0, 1, 1], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo; sin avisos oficiales automáticos (INAMHI)'],
        ['c' => 'mz', 'n' => 'Mozambique', 'f' => '🇲🇿', 'app' => 'Aviso Sul (pt)', 'disp' => 'pronóstico', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 2, 1, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo; sin avisos oficiales automáticos (INAM)'],
        ['c' => 'ao', 'n' => 'Angola', 'f' => '🇦🇴', 'app' => 'Aviso Sul (pt)', 'disp' => 'pronóstico', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 2, 1, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo; sin avisos oficiales automáticos (INAMET)'],
        // Zambia, Zimbabue y Malaui (13/12/2026): Hail Ahead en inglés, alerta por pronóstico (GOES-19 no llega a África), Premium gratis hasta que Paddle cobre.
        ['c' => 'zm', 'n' => 'Zambia', 'f' => '🇿🇲', 'app' => 'Hail Ahead', 'disp' => 'pronóstico', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo; sin avisos oficiales automáticos (ZMD)'],
        ['c' => 'zw', 'n' => 'Zimbabue', 'f' => '🇿🇼', 'app' => 'Hail Ahead', 'disp' => 'pronóstico', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo; sin avisos oficiales automáticos (MSD)'],
        ['c' => 'mw', 'n' => 'Malaui', 'f' => '🇲🇼', 'app' => 'Hail Ahead', 'disp' => 'pronóstico', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo; sin avisos oficiales automáticos (DCCMS)'],
        ['c' => 'au', 'n' => 'Australia', 'f' => '🇦🇺', 'app' => 'Hail Ahead', 'disp' => 'pronóstico', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 1, 2, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo y campañas en Meta'],
        ['c' => 'us', 'n' => 'Estados Unidos', 'f' => '🇺🇸', 'app' => 'Hail Ahead', 'disp' => 'rayos + NWS', 'est' => 'abierto gratis',
         'm' => [0, 0, 0, 1, 2, 2, 2, 1, 1, 1, 0, 0, 0], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo y campañas (para marzo)'],
        ['c' => 'ca', 'n' => 'Canadá', 'f' => '🇨🇦', 'app' => 'Hail Ahead', 'disp' => 'rayos + Environment Canada', 'est' => 'abierto gratis',
         'm' => [0, 0, 0, 0, 0, 1, 2, 2, 2, 1, 0, 0, 0], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo y campañas (para junio)'],
        ['c' => 'mx', 'n' => 'México', 'f' => '🇲🇽', 'app' => 'Aviso Sul (es)', 'disp' => 'rayos', 'est' => 'a futuro',
         'm' => [0, 0, 0, 0, 0, 1, 2, 2, 2, 2, 1, 0, 0], 'pago' => 'Mercado Pago o Paddle', 'falta' => 'ciudades, pago y campañas (para mayo)'],
        ['c' => 'eu', 'n' => 'Europa (IT, ES, FR, DE)', 'f' => '🇪🇺', 'app' => 'Hail Ahead', 'disp' => 'pronóstico', 'est' => 'a futuro',
         'm' => [0, 0, 0, 0, 0, 1, 2, 2, 2, 1, 0, 0, 0], 'pago' => 'Paddle', 'falta' => 'idiomas, ciudades y campañas (para mayo)'],
        ['c' => 'gb', 'n' => 'Reino Unido', 'f' => '🇬🇧', 'app' => 'Hail Ahead', 'disp' => 'avisos Met Office (MeteoAlarm)', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'videos y campañas en Meta'],
        ['c' => 'ie', 'n' => 'Irlanda', 'f' => '🇮🇪', 'app' => 'Hail Ahead', 'disp' => 'avisos Met Éireann (MeteoAlarm)', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'videos y campañas en Meta'],
        ['c' => 'za', 'n' => 'Sudáfrica', 'f' => '🇿🇦', 'app' => 'Hail Ahead', 'disp' => 'avisos SAWS', 'est' => 'abierto gratis',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'videos y campañas en Meta (Johannesburg, Pretoria)'],
    ];
    // pagos: Paddle (Australia, EE.UU. y resto) depende de la aprobación de la cuenta en vivo
    $pd = leer('paddle.json'); $vivo = ($pd['entorno'] ?? 'sandbox') === 'live';
    $pd_txt = $vivo ? 'Paddle en vivo' : 'Paddle en revisión (~9/12); mientras, Premium gratis por tiempo limitado';
    // desde el 10/12 esos países cobran por Hotmart en dólares mientras Paddle no esté en vivo (checkout_usd en hotmart.json)
    $hm = leer('hotmart.json'); $usd = count((array)($hm['checkout_usd'] ?? [])) === 3;
    if (!$vivo && $usd) $pd_txt = 'Hotmart en dólares (US$ 3,49 / 9,99 / 19,99 con 7 días gratis en el anual)';
    // campañas prendidas ahora (estado del agente de anuncios) y a qué grupo/país pertenecen
    $grupos = []; $mx = 2;
    if (function_exists('ma_cfg')) {
        $mc = ma_cfg(); $mx = (int)($mc['max_prendidas'] ?? 2);
        $pc = []; foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $c) $pc[$c['slug']] = $c['pais'];
        foreach (array_merge((array)($mc['rayos']['grupos'] ?? []), (array)($mc['rayos_extra']['grupos'] ?? [])) as $g) {
            $ps = array_values(array_unique(array_filter(array_map(fn($s) => $pc[$s] ?? '', $g['ciudades']))));
            $k = $g['campana'] !== '' ? $g['campana'] : 'grupo:' . $g['nombre'];
            $grupos[$k] = ['n' => $g['nombre'], 'p' => count($ps) === 1 ? $ps[0] : implode('+', $ps), 'campana' => $g['campana'] !== ''];
        }
        foreach ((array)($mc['pronostico']['grupos'] ?? []) as $g)
            $grupos[$g['campana'] !== '' ? $g['campana'] : 'grupo:' . $g['nombre']] = ['n' => $g['nombre'], 'p' => 'au', 'campana' => $g['campana'] !== ''];
    }
    $on = []; $prop = [];
    foreach (leer('meta_ads_rayos.json') as $k => $v) {
        if (empty($v['on'])) continue;
        $g = $grupos[$k] ?? ['n' => (string)$k, 'p' => '', 'campana' => strpos((string)$k, 'grupo:') !== 0];
        if ($g['campana']) $on[] = ['n' => $g['n'], 'p' => $g['p']]; else $prop[] = ['n' => $g['n'], 'p' => $g['p']];
    }
    // 11/12: lo que dice Meta manda. El registro del agente no se entera de las que se prenden desde la rutina o a mano.
    if (is_array($real)) $on = array_map(fn($x) => ['n' => $x['n'] ?: $x['campana'], 'p' => $x['p'], 'campana' => $x['campana'], 'gasto' => $x['gasto'], 'tope' => $x['tope']], $real);
    // en vivo por país: ciudades abiertas, con aviso oficial vigente y con tormenta en el pronóstico de las próximas 6 h
    $raiz = dirname(__DIR__); $dd = is_dir("$raiz/vivo/datos") ? "$raiz/vivo/datos" : "$raiz/datos"; $viv = [];
    foreach (json_decode(@file_get_contents("$raiz/ciudades.json") ?: '[]', true) ?: [] as $c) {
        $v = &$viv[$c['pais']]; $v = ($v ?? []) + ['ciudades' => 0, 'aviso' => 0, 'torm' => 0, 'donde' => []]; $v['ciudades']++;
        $a = json_decode((string)@file_get_contents("$dd/{$c['slug']}.json"), true) ?: [];
        foreach ((array)($a['avisos'] ?? []) as $q) { $h = strtotime((string)($q['hasta'] ?? '')) ?: 0; $d = strtotime((string)($q['desde'] ?? '')) ?: 0;
            if ($h > $ahora && $d <= $ahora) { $v['aviso']++; break; } }
        $w = json_decode((string)@file_get_contents("$dd/{$c['slug']}_tiempo.json"), true) ?: [];
        if (!empty($w['tormenta']) && $ahora - (strtotime((string)($w['actualizado'] ?? '')) ?: 0) < 5400) { $v['torm']++; if (count($v['donde']) < 3) $v['donde'][] = $c['nombre']; }
        unset($v);
    }
    $out = [];
    foreach ($P as $x) {
        $t = $x['m'][$mes]; $prox = 0;
        for ($k = 1; $k <= 12 && !$prox; $k++) if ($x['m'][(($mes - 1 + $k) % 12) + 1] === 2) $prox = (($mes - 1 + $k) % 12) + 1;
        $pago = in_array($x['c'], ['au', 'us', 'ca', 'za', 'gb', 'ie', 'zm', 'zw', 'mw', 'mz', 'ao', 'uy', 'py', 'bo', 'cl', 'pe', 'ec'], true) ? $pd_txt : ($x['pago'] === 'Paddle' ? 'Paddle (cuando esté en vivo)' : $x['pago']);
        $cobra = in_array($x['c'], ['ar', 'br'], true) || ($usd && in_array($x['c'], ['au', 'us', 'ca', 'za', 'gb', 'ie', 'zm', 'zw', 'mw', 'mz', 'ao', 'uy', 'py', 'bo', 'cl', 'pe', 'ec'], true)) || ($vivo && in_array(in_array($x['c'], ['uy', 'py', 'bo', 'cl', 'pe', 'ec', 'mz', 'ao'], true) ? 'us' : $x['c'], (array)($pd['paises'] ?? []), true));   // UY, PY y BO pagan en dólares (cuenta 'us' de Paddle)
        if ($cobra && $x['est'] === 'abierto gratis') { $x['est'] = 'activo'; $x['falta'] = str_replace(['Paddle en vivo y campañas', 'Paddle en vivo y '], ['campañas', ''], $x['falta'] ?? ''); }
        $out[] = ['c' => $x['c'], 'n' => $x['n'], 'f' => $x['f'], 'app' => $x['app'], 'disp' => $x['disp'], 'est' => $x['est'], 'falta' => $x['falta'] ?? '',
                  'temporada' => $t, 'meses' => array_slice($x['m'], 1), 'proxima' => $t === 2 ? $mes : $prox, 'pago' => $pago, 'cobra' => $cobra,
                  'vivo' => $viv[$x['c']] ?? null, 'prendidas' => count(array_filter($on, fn($o) => in_array($x['c'], explode('+', $o['p']), true)))];
    }
    $n = count($on);
    $sem = $n === 0 ? 'falta' : ($n > $mx ? 'pasado' : 'ok');
    // países que hoy pueden sumar campañas: en temporada fuerte y cobrando
    $listos = array_values(array_map(fn($x) => $x['c'], array_filter($out, fn($x) => $x['temporada'] === 2 && $x['cobra'])));
    return ['mes' => $mes, 'objetivo' => ['min' => 1, 'max' => $mx], 'prendidas' => $on, 'propuestas' => $prop, 'n' => $n, 'semaforo' => $sem,
            'tormenta_paises' => array_values(array_map(fn($x) => $x['c'], array_filter($out, fn($x) => !empty($x['vivo']['torm'])))),
            'listos_hoy' => $listos, 'paddle_vivo' => $vivo, 'paises' => $out];
}
