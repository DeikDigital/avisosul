<?php
/* Calendario de países (rotación por temporada de tormentas), para /admin/ y la sala de control.
   Objetivo de Deik (6/12/2026): tener siempre activas como mínimo 1 y como máximo 2 alertas/campañas por día, todo el año,
   rotando países por hemisferio y temporada. Detalle en el Claude Doc "Calendario de países de Aviso Sul / Hail Ahead".
   Necesita leer() (admin.php) y ma_cfg() (anuncios_auto.php). Solo lectura. */

function calendario_paises($ahora = null) {
    $ahora = $ahora ?: time();
    $mes = (int)(new DateTime('@' . $ahora))->setTimezone(new DateTimeZone('America/Argentina/Cordoba'))->format('n');
    // temporada por mes (índice 1..12): 2 = fuerte, 1 = algo, 0 = baja
    $P = [
        ['c' => 'ar', 'n' => 'Argentina', 'f' => '🇦🇷', 'app' => 'Aviso Sul', 'disp' => 'rayos', 'est' => 'activo',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 1, 2, 2, 2], 'pago' => 'Mercado Pago'],
        ['c' => 'br', 'n' => 'Brasil', 'f' => '🇧🇷', 'app' => 'Aviso Sul', 'disp' => 'rayos', 'est' => 'activo',
         'm' => [0, 2, 2, 2, 1, 0, 0, 0, 0, 1, 2, 2, 2], 'pago' => 'Hotmart'],
        ['c' => 'au', 'n' => 'Australia', 'f' => '🇦🇺', 'app' => 'Hail Ahead', 'disp' => 'pronóstico', 'est' => 'listo',
         'm' => [0, 2, 2, 1, 0, 0, 0, 0, 0, 1, 2, 2, 2], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo y campañas en Meta'],
        ['c' => 'us', 'n' => 'Estados Unidos', 'f' => '🇺🇸', 'app' => 'Hail Ahead', 'disp' => 'rayos + NWS', 'est' => 'base lista',
         'm' => [0, 0, 0, 1, 2, 2, 2, 1, 1, 1, 0, 0, 0], 'pago' => 'Paddle', 'falta' => 'Paddle en vivo, probar NWS en el servidor, campañas (para marzo)'],
        ['c' => 'mx', 'n' => 'México', 'f' => '🇲🇽', 'app' => 'Aviso Sul (es)', 'disp' => 'rayos', 'est' => 'a futuro',
         'm' => [0, 0, 0, 0, 0, 1, 2, 2, 2, 2, 1, 0, 0], 'pago' => 'Mercado Pago o Paddle', 'falta' => 'ciudades, pago y campañas (para mayo)'],
        ['c' => 'eu', 'n' => 'Europa (IT, ES, FR, DE)', 'f' => '🇪🇺', 'app' => 'Hail Ahead', 'disp' => 'pronóstico', 'est' => 'a futuro',
         'm' => [0, 0, 0, 0, 0, 1, 2, 2, 2, 1, 0, 0, 0], 'pago' => 'Paddle', 'falta' => 'idiomas, ciudades y campañas (para mayo)'],
        ['c' => 'za', 'n' => 'Sudáfrica', 'f' => '🇿🇦', 'app' => 'Hail Ahead', 'disp' => 'pronóstico', 'est' => 'a futuro',
         'm' => [0, 1, 1, 0, 0, 0, 0, 0, 0, 0, 1, 2, 2], 'pago' => 'Paddle', 'falta' => 'ciudades y campañas (respaldo de verano)'],
    ];
    // pagos: Paddle (Australia, EE.UU. y resto) depende de la aprobación de la cuenta en vivo
    $pd = leer('paddle.json'); $vivo = ($pd['entorno'] ?? 'sandbox') === 'live';
    $pd_txt = $vivo ? 'Paddle en vivo' : 'Paddle en revisión (respuesta ~9/12)';
    // campañas prendidas ahora (estado del agente de anuncios) y a qué grupo/país pertenecen
    $grupos = []; $mx = 2;
    if (function_exists('ma_cfg')) {
        $mc = ma_cfg(); $mx = (int)($mc['max_prendidas'] ?? 2);
        $pc = []; foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $c) $pc[$c['slug']] = $c['pais'];
        foreach ((array)($mc['rayos']['grupos'] ?? []) as $g) {
            $ps = array_values(array_unique(array_filter(array_map(fn($s) => $pc[$s] ?? '', $g['ciudades']))));
            $grupos[$g['campana']] = ['n' => $g['nombre'], 'p' => count($ps) === 1 ? $ps[0] : 'ar+br', 'campana' => true];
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
    $out = [];
    foreach ($P as $x) {
        $t = $x['m'][$mes]; $prox = 0;
        for ($k = 1; $k <= 12 && !$prox; $k++) if ($x['m'][(($mes - 1 + $k) % 12) + 1] === 2) $prox = (($mes - 1 + $k) % 12) + 1;
        $pago = in_array($x['c'], ['au', 'us'], true) ? $pd_txt : ($x['pago'] === 'Paddle' ? 'Paddle (cuando esté en vivo)' : $x['pago']);
        $cobra = in_array($x['c'], ['ar', 'br'], true) || ($vivo && in_array($x['c'], (array)($pd['paises'] ?? []), true));
        $out[] = ['c' => $x['c'], 'n' => $x['n'], 'f' => $x['f'], 'app' => $x['app'], 'disp' => $x['disp'], 'est' => $x['est'], 'falta' => $x['falta'] ?? '',
                  'temporada' => $t, 'meses' => array_slice($x['m'], 1), 'proxima' => $t === 2 ? $mes : $prox, 'pago' => $pago, 'cobra' => $cobra,
                  'prendidas' => count(array_filter($on, fn($o) => in_array($x['c'], explode('+', $o['p']), true)))];
    }
    $n = count($on);
    $sem = $n === 0 ? 'falta' : ($n > $mx ? 'pasado' : 'ok');
    // países que hoy pueden sumar campañas: en temporada fuerte y cobrando
    $listos = array_values(array_map(fn($x) => $x['c'], array_filter($out, fn($x) => $x['temporada'] === 2 && $x['cobra'])));
    return ['mes' => $mes, 'objetivo' => ['min' => 1, 'max' => $mx], 'prendidas' => $on, 'propuestas' => $prop, 'n' => $n, 'semaforo' => $sem,
            'listos_hoy' => $listos, 'paddle_vivo' => $vivo, 'paises' => $out];
}
