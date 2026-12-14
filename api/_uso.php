<?php
/* Aviso Sul — informe de uso para /admin/ (acción "uso"). Lo llama api/admin.php.
   Dos fuentes:
   1) Historia (desde siempre): cuentas.json y cuentas_nv.json guardan cuándo se creó cada cuenta ("creado") y la última vez que abrió la app ("visto",
      la app lo renueva cada 2 minutos mientras está abierta). Con eso se sabe cuántos volvieron 1, 7 o 30 días después de registrarse y cuántos abrieron
      la app en el último día, semana y mes.
   2) Seguimiento día por día (desde que se publicó api/uso.php): uso.json — activos por día, por dónde entran y qué funciones usan.
   Todo cortado por país, ciudad y origen (anuncio/página de entrada), con el embudo uso → vio Premium → abrió el pago → pagó. Sin emails en la respuesta. */
require_once __DIR__ . '/uso.php';

function uso_reporte($e) {
    $dir = dir_privado(); $raiz = dirname(__DIR__);
    $lee = function ($n) use ($dir) { $f = "$dir/$n"; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; };
    $ahora = time(); $hoy = uso_dia_n($ahora); $D = 86400;
    $pais_de = []; $nom = [];
    foreach (json_decode(@file_get_contents("$raiz/ciudades.json") ?: '[]', true) ?: [] as $c) { $pais_de[$c['slug']] = $c['pais'] ?? ''; $nom[$c['slug']] = $c['nombre'] ?? $c['slug']; }
    $U = $lee('uso.json'); $uu = (array)($U['u'] ?? []); $inicio = (int)($U['inicio'] ?? $hoy);

    // ---- cuentas (verificadas + sin verificar, una vez por email) ----
    $cu = [];
    foreach ($lee('cuentas.json') as $em => $c) $cu[strtolower($em)] = ['t' => (int)($c['creado'] ?? 0), 'v' => (int)($c['visto'] ?? ($c['creado'] ?? 0)), 'aj' => (array)($c['ajustes'] ?? []), 'o' => $c['origen'] ?? null];
    foreach ($lee('cuentas_nv.json') as $x) {
        $em = strtolower((string)($x['email'] ?? '')); if ($em === '') continue;
        $t = (int)($x['t'] ?? 0); $v = (int)($x['visto'] ?? $t);
        if (!isset($cu[$em])) { $cu[$em] = ['t' => $t, 'v' => $v, 'aj' => (array)($x['ajustes'] ?? []), 'o' => $x['origen'] ?? null]; continue; }
        $cu[$em]['v'] = max($cu[$em]['v'], $v);
        if (empty($cu[$em]['aj']['c']) && !empty($x['ajustes']['c'])) $cu[$em]['aj'] = (array)$x['ajustes'];
        if (empty($cu[$em]['o']) && !empty($x['origen'])) $cu[$em]['o'] = $x['origen'];
    }
    $prem = $lee('premium.json'); $ini = [];
    foreach ($lee('pagos_inicio.json') as $x) if (!empty($x['e'])) $ini[strtolower($x['e'])] = true;
    $pago = function ($em) use ($prem) { $p = $prem[$em] ?? null; return $p && !in_array($p['estado'] ?? '', ['regalo', 'revision'], true) && !empty($p['tx']); };
    $origen = function ($o) {
        $x = is_array($o) ? ($o['pri'] ?? ($o['ult'] ?? $o)) : null; if (!$x || !is_array($x)) return 'sin dato';
        $s = $x['src'] ?? 'directo'; $p = trim((string)($x['pag'] ?? ''), '/');
        return $s . ($p && $p !== 'app' && $p !== 'app.html' ? ' · /' . $p : '');
    };

    // ---- filas por segmento ----
    $seg = ['pais' => [], 'ciudad' => [], 'origen' => []]; $tot = null;
    $fila = fn($k) => ['k' => $k, 'cuentas' => 0, 'act1' => 0, 'act7' => 0, 'act30' => 0, 'b1' => 0, 'v1' => 0, 'b7' => 0, 'v7' => 0, 'b30' => 0, 'v30' => 0, 'vio_premium' => 0, 'abrio_pago' => 0, 'pago' => 0, 'seguidas' => 0];
    $tot = $fila('total');
    $sumar = function (&$r, $c, $u) use ($ahora, $D) {
        $r['cuentas']++; $edad = $ahora - $c['t']; $vuelta = $c['v'] - $c['t'];
        if ($c['v'] > $ahora - $D) $r['act1']++; if ($c['v'] > $ahora - 7 * $D) $r['act7']++; if ($c['v'] > $ahora - 30 * $D) $r['act30']++;
        foreach ([1, 7, 30] as $n) if ($edad >= $n * $D) { $r["b$n"]++; if ($vuelta >= $n * $D) $r["v$n"]++; }
        if ($u) { $r['seguidas']++; if (!empty($u['f']['premium_ver'])) $r['vio_premium']++; }
        if ($c['ini']) $r['abrio_pago']++; if ($c['pago']) $r['pago']++;
    };
    $porClave = [];   // hash de email -> fila de uso
    foreach ($cu as $em => $c) {
        $u = $uu[uso_clave_email($em)] ?? null;
        $c['ini'] = !empty($ini[$em]); $c['pago'] = $pago($em);
        $s = is_string($c['aj']['c'] ?? null) ? trim($c['aj']['c'], "\" \t\n") : ''; if (!$s && $u) $s = $u['c'] ?? '';
        $lg = (string)($c['aj']['lang'] ?? '');
        $p = $pais_de[$s] ?? ($u['pa'] ?? ($lg === 'es' ? 'ar' : ($lg === 'en' ? 'en' : 'br')));
        $o = $origen($c['o'] ?: ($u['o'] ?? null));
        foreach (['pais' => $p, 'ciudad' => $s ? ($nom[$s] ?? $s) : 'sin ciudad', 'origen' => $o] as $g => $k) {
            if (!isset($seg[$g][$k])) $seg[$g][$k] = $fila($k);
            $sumar($seg[$g][$k], $c, $u);
        }
        $sumar($tot, $c, $u);
    }
    $pct = function ($r) {
        $q = fn($a, $b) => $b ? round(100 * $a / $b, 1) : null;
        return ['k' => $r['k'], 'cuentas' => $r['cuentas'], 'activos_1d' => $r['act1'], 'activos_7d' => $r['act7'], 'activos_30d' => $r['act30'],
            'volvio_1d' => $q($r['v1'], $r['b1']), 'volvio_7d' => $q($r['v7'], $r['b7']), 'volvio_30d' => $q($r['v30'], $r['b30']),
            'base_1d' => $r['b1'], 'base_7d' => $r['b7'], 'base_30d' => $r['b30'],
            'vio_premium' => $r['vio_premium'], 'seguidas' => $r['seguidas'], 'abrio_pago' => $r['abrio_pago'], 'pago' => $r['pago'],
            'pago_pct' => $q($r['pago'], $r['cuentas'])];
    };
    $out = [];
    foreach ($seg as $g => $L) { usort($L, fn($a, $b) => $b['cuentas'] <=> $a['cuentas']); $out[$g] = array_map($pct, array_slice(array_values($L), 0, $g === 'pais' ? 20 : 30)); }

    // ---- seguimiento día por día (uso.json) ----
    $dias = []; $dd = (array)($U['dia'] ?? []);
    for ($i = 29; $i >= 0; $i--) {
        $f = gmdate('Y-m-d', ($hoy - $i) * $D); $x = $dd[$f] ?? null; if (!$x && $hoy - $i < $inicio) continue;
        $c = 0; $a = 0; foreach ((array)($x['dau'] ?? []) as $v) { $c += (int)($v['c'] ?? 0); $a += (int)($v['a'] ?? 0); }
        $ab = []; foreach (USO_AB as $k) $ab[$k] = array_sum(array_map('intval', (array)($x['ab'][$k] ?? [])));
        $dias[] = ['dia' => $f, 'cuentas' => $c, 'sin_cuenta' => $a, 'aperturas' => $ab];
    }
    $act = function ($desde, $tipo) use ($uu) { $n = 0; foreach ($uu as $k => $u) if ($k[0] === $tipo && (int)end($u['d']) >= $desde) $n++; return $n; };
    $act_n = [];
    foreach ([1 => 0, 7 => 6, 30 => 29] as $n => $back) $act_n["d$n"] = ['cuentas' => $act($hoy - $back, 'e'), 'sin_cuenta' => $act($hoy - $back, 'd')];
    // funciones: usuarios distintos que la usaron en 7 y 30 días; cuántos de ellos son Premium
    $fun = [];
    foreach ($uu as $k => $u) foreach ((array)($u['f'] ?? []) as $fn => $v) {
        $q = $fun[$fn] ?? ['f' => $fn, 'u7' => 0, 'u30' => 0, 'premium30' => 0, 'dias_uso' => 0];
        if ((int)$v[1] >= $hoy - 6) $q['u7']++;
        if ((int)$v[1] >= $hoy - 29) { $q['u30']++; if (!empty($u['pr'])) $q['premium30']++; }
        $q['dias_uso'] += (int)$v[2]; $fun[$fn] = $q;
    }
    usort($fun, fn($a, $b) => $b['u30'] <=> $a['u30']);
    // retención medida día por día: cuentas creadas desde el inicio del seguimiento (las anteriores solo aparecen si vuelven)
    $ret = ['d1' => [0, 0], 'd7' => [0, 0], 'd30' => [0, 0]];
    foreach ($cu as $em => $c) {
        $p0 = uso_dia_n($c['t']); if ($p0 < $inicio) continue; $u = $uu[uso_clave_email($em)] ?? null; $ds = $u ? (array)$u['d'] : [];
        foreach ([1, 7, 30] as $n) if ($hoy - $p0 >= $n) { $ret["d$n"][0]++; foreach ($ds as $x) if ($x >= $p0 + $n) { $ret["d$n"][1]++; break; } }
    }
    // embudo de los activos (30 días, con cuenta): usó → vio Premium → abrió el pago → pagó
    $emb = ['activos' => 0, 'vio_premium' => 0, 'abrio_pago' => 0, 'pago' => 0];
    foreach ($cu as $em => $c) {
        if ($c['v'] < $ahora - 30 * $D) continue; $u = $uu[uso_clave_email($em)] ?? null;
        $emb['activos']++; if ($u && !empty($u['f']['premium_ver'])) $emb['vio_premium']++;
        if (!empty($ini[$em])) $emb['abrio_pago']++; if ($pago($em)) $emb['pago']++;
    }
    // ---- vista mini (vista en vivo) vs clásica (14/12): por día y por grupo de personas según qué vista usaron ----
    $vd = [];
    for ($i = 13; $i >= 0; $i--) {
        $f = gmdate('Y-m-d', ($hoy - $i) * $D); $x = $dd[$f] ?? null; if (!$x) continue;
        $sf = fn($k) => array_sum(array_map('intval', (array)($x['f'][$k] ?? [])));
        $sv = fn($k) => array_sum(array_map('intval', (array)($x['v'][$k] ?? [])));
        $vd[] = ['dia' => $f, 'mini' => $sf('vista_mini'), 'clasica' => $sf('vista_clasica'), 'pasaron_a_clasica' => $sf('vv_clasica'), 'aperturas_mini' => $sv('mini'), 'aperturas_clasica' => $sv('clasica')];
    }
    $MED = ['premium_ver', 'pago_inicio', 'push_ok', 'vv_ia_preg', 'nimbus', 'vv_rep', 'vv_comp', 'vv_wa', 'vv_clasica'];
    $gr = [];
    foreach ($uu as $k => $u) {
        $fm = !empty($u['f']['vista_mini']); $fc = !empty($u['f']['vista_clasica']); if (!$fm && !$fc) continue;
        $g = $fm && $fc ? 'ambas' : ($fm ? 'solo_mini' : 'solo_clasica');
        $q = $gr[$g] ?? ['grupo' => $g, 'personas' => 0, 'con_cuenta' => 0, 'dias_activos' => 0, 'base_volvio' => 0, 'volvio' => 0, 'funciones' => array_fill_keys($MED, 0)];
        $q['personas']++; if ($k[0] === 'e') $q['con_cuenta']++;
        $nd = count((array)$u['d']); $q['dias_activos'] += $nd;
        if ((int)($u['p'] ?? $hoy) < $hoy) { $q['base_volvio']++; if ($nd >= 2) $q['volvio']++; }
        foreach ($MED as $m) if (!empty($u['f'][$m])) $q['funciones'][$m]++;
        $gr[$g] = $q;
    }
    foreach ($gr as &$q) { $q['dias_promedio'] = $q['personas'] ? round($q['dias_activos'] / $q['personas'], 2) : null; $q['volvio_pct'] = $q['base_volvio'] ? round(100 * $q['volvio'] / $q['base_volvio'], 1) : null; } unset($q);
    return ['ok' => true, 'hoy' => gmdate('Y-m-d', $hoy * $D), 'seguimiento_desde' => isset($U['inicio']) ? gmdate('Y-m-d', $inicio * $D) : null,
        'total' => $pct($tot), 'segmentos' => $out,
        'seguimiento' => ['activos' => $act_n, 'dias' => $dias, 'funciones' => array_slice(array_values($fun), 0, 30),
            'retencion' => array_map(fn($x) => ['base' => $x[0], 'volvieron' => $x[1], 'pct' => $x[0] ? round(100 * $x[1] / $x[0], 1) : null], $ret)],
        'embudo_30d' => $emb, 'vistas' => ['dias' => $vd, 'grupos' => array_values($gr)]];
}
