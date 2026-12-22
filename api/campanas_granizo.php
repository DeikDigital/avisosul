<?php
/* Aviso Sul / Alerta Sur — el servidor prende y pausa solo la campaña de Meta de cada ciudad cuando hay granizo,
   con las reglas de Deik (pedido del 13/12/2026: "lo apruebo una vez y después corre solo").
   Hasta ahora lo hacía Claude a mano cada hora, y el control de seguridad de Claude frenaba el encendido aunque la regla lo
   cubriera (Córdoba y Asunción el 12/12, Goiânia el 12/12). Acá no pasa por Claude: lo hace el servidor cada 10 minutos.

   Lo corre agentes.sh:  php ../api/campanas_granizo.php            (de verdad)
                         php ../api/campanas_granizo.php --prueba   (muestra qué haría, no toca Meta ni guarda nada)

   REGLAS (las de Deik al 12/12; todas se pueden ajustar en datos_privados/meta_ads.json, clave "reglas"):
     1. Solo ciudades de la lista con campaña propia en Meta y VIDEO con la ciudad nombrada (10/12). Argentina y Brasil,
        más Montevideo y Asunción (10/12). Una ciudad de otro país o sin video nunca se prende: queda anotada como propuesta.
     2. Qué cuenta como alerta:
          - "vivo": granizo encima (gv >= 2 sobre la ciudad) con rayos a menos de 15 km, o una celda con granizo (gr >= 2)
            que llega en 45 min o menos con rayos ya a menos de 15 km. Sin rayos cerca, una marca vieja de gv no alcanza (10/12).
          - "pronóstico": pronóstico propio de granizo >= 2 en el paso de 3 h que está corriendo AHORA
            (idx = (ahora - pasos[0]) / 10800; el 12/12 se leyó mal el paso de Santa Fe), o aviso oficial naranja/rojo vigente
            de granizo, tormenta o viento para la ciudad.
     3. Horario, en hora local de la ciudad (11/12 y 9/12):
          - de 7 a 12 h: solo "vivo";  de 12 a 15 h: también solo "vivo";  desde las 15 h: "vivo" o "pronóstico";
          - de 0 a 1 h: no se prende nada nuevo; la que está prendida sigue si la alerta sigue;
          - a la 1 h se pausa sí o sí; de 1 a 7 h no se prende nada.
     4. Plata (regla CONSERVADORA que eligió Deik el 14/12, vigente hasta fin de febrero; cuenta en ARS):
          - una sola alerta: ARS 7.000 por día (CBO 700.000); dos alertas: ARS 3.500 cada una (CBO 350.000);
          - entre todas, como mucho ARS 7.000 por día (gasto real de la cuenta según Meta, cuenta todo lo prendido);
          - antes de las 18 h, como mucho 3.500 entre todas, salvo granizo "vivo" (guardar el tope para 18–01 h);
          - corte por costo: con ARS 1.000 o más gastados hoy, si el registro sale más de ARS 90 se pausa;
            con ARS 800 gastados y cero registros, también. Una ciudad cortada por costo no se vuelve a prender ese día;
          - como mucho 2 ciudades prendidas a la vez. Si hay más candidatas: primero "vivo", después Asunción, Rosario y
            Londrina (11/12), después las más grandes.
          El presupuesto de cada campaña se ajusta para que la suma no pase el tope del día; al pausar vuelve a 10.000.
     5. Se pausa cuando pasan 2 vueltas seguidas (unos 20 min) sin la alerta y sin tormenta con granizo a menos de 20 km.
        Si alguien la pausa a mano en Meta, el servidor la respeta: no la vuelve a prender en las próximas 3 horas.
     6. Curitiba solo con granizo "vivo" o aviso oficial de viento/granizo (11/12), nunca solo por pronóstico propio.
     7. Ciudades caras apagadas (13/12, "solo seguir con las acciones de los costos más bajos"): Belo Horizonte, Curitiba,
        São Paulo, Campo Grande y Goiânia no se prenden nunca ('apagada'). Para volver a usarlas, Deik tiene que decidirlo.
     8. Meta puede gastar hasta un 25 % más que el presupuesto diario y el gasto de "hoy" llega con atraso: cuando lo que
        queda del día manda, el presupuesto se pone en lo que queda dividido por 1,25.
   La exclusión de registrados ya está en cada conjunto de anuncios (6/12): este archivo no crea campañas ni toca públicos,
   solo prende, pausa y mueve el presupuesto diario de campañas que ya existen.

   Cada cambio queda en datos_privados/meta_ads_log.json (se ve en /admin/) y le llega un mail a los administradores.
   Para apagarlo: "reglas": {"activo": false} en meta_ads.json. Para simular sin tocar Meta: "reglas": {"prueba": true}.
   Usa el token de Meta que ya está cargado en /admin/ (meta_ads.json "token"); nunca lo escribe en el registro. */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/_admins.php';
require_once __DIR__ . '/rayos.php';
require_once __DIR__ . '/pronostico.php';

const CG_EVENTOS = '/(granizo|tempestade|tormenta|vendaval|viento|vento|rajada|el[eé]ctric|tornado)/iu';

function cg_cfg() {
    $f = dir_privado() . '/meta_ads.json';
    $m = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    $base = [
        'activo' => true, 'prueba' => false,
        'cuenta' => '1946856972962522',
        'tope_campana' => 3500, 'tope_sola' => 7000, 'tope_dia' => 7000, 'tope_antes_18' => 3500,   // regla conservadora (14/12)
        'base_pausada' => 3500,              // presupuesto que queda al pausar (el de dos alertas: nunca arranca más alto)
        'costo_max_registro' => 90, 'costo_min_gasto' => 1000, 'cero_registros_gasto' => 800,
        'min_para_prender' => 1700,          // con menos que esto libre en el día no vale la pena prender
        'min_meta' => 1700,                  // Meta no acepta presupuestos diarios de menos de ~ARS 1.636 (21/12: 30 errores al prender con 1.000/1.400)
        // arranque chico (19/12: Asunción gastó ARS 3.619 en 20 min con 3.500 de presupuesto y el corte llegó tarde):
        // al prender, el presupuesto queda en 'arranque' (cerca del mínimo de Meta) hasta que haya registros a <= costo_max_registro
        'arranque' => 1700,
        'max_prendidas' => 2,
        'vivo_km' => 15, 'llega_min' => 45, 'sigue_km' => 20, 'vueltas_calma' => 2,
        'respeto_manual_h' => 3,
        'prioridad' => ['asuncion', 'rosario', 'londrina'],
        // pais, habitantes (ciudad o área), video listo, zona horaria; 'solo_vivo' = sin pronóstico propio
        'ciudades' => [
            'asuncion'      => ['campana' => '120250837968050513', 'pais' => 'py', 'hab' => 2300000, 'video' => true, 'tz' => 'America/Asuncion'],
            'rosario'       => ['campana' => '120250836524330513', 'pais' => 'ar', 'hab' => 1300000, 'video' => true],
            'londrina'      => ['campana' => '120250865562150513', 'pais' => 'br', 'hab' => 580000,  'video' => true],
            'cordoba'       => ['campana' => '120250914639890513', 'pais' => 'ar', 'hab' => 1500000, 'video' => true],
            'santafe'       => ['campana' => '120250917787070513', 'pais' => 'ar', 'hab' => 550000,  'video' => true],
            'montevideo'    => ['campana' => '120250837968020513', 'pais' => 'uy', 'hab' => 1400000, 'video' => true, 'tz' => 'America/Montevideo'],
            'belohorizonte' => ['campana' => '120250907146550513', 'pais' => 'br', 'hab' => 2500000, 'video' => true, 'apagada' => true],
            'curitiba'      => ['campana' => '120250757646370513', 'pais' => 'br', 'hab' => 1800000, 'video' => true, 'apagada' => true, 'solo_vivo' => true],
            'saopaulo'      => ['campana' => '120250752620810513', 'pais' => 'br', 'hab' => 12000000, 'video' => true, 'apagada' => true],
            'portoalegre'   => ['campana' => '120250874982270513', 'pais' => 'br', 'hab' => 1300000, 'video' => true],
            'campogrande'   => ['campana' => '120250821449070513', 'pais' => 'br', 'hab' => 900000,  'video' => true, 'apagada' => true, 'tz' => 'America/Campo_Grande', 'nombre' => 'Campo Grande', 'lat' => -20.4697, 'lon' => -54.6201],
            'goiania'       => ['campana' => '120250869312260513', 'pais' => 'br', 'hab' => 1400000, 'video' => true, 'apagada' => true],
        ],
        'paises_solos' => ['ar', 'br', 'uy', 'py'],   // fuera de estos, siempre propuesta para Deik (9/12)
    ];
    $c = array_replace_recursive($base, (array)($m['reglas'] ?? []));
    $c['token'] = (string)($m['token'] ?? ''); $c['api'] = (string)($m['api'] ?? 'v23.0');
    return $c;
}

function cg_log($linea) {
    con_archivo('meta_ads_log.json', function ($d) use ($linea) { $d[] = ['t' => date('c'), 'm' => $linea]; return [array_slice($d, -200), true]; });
}
function cg_graph($cfg, $metodo, $ruta, $params = []) {
    $url = (getenv('AVISOSUL_GRAPH_URL') ?: 'https://graph.facebook.com') . '/' . $cfg['api'] . '/' . ltrim($ruta, '/');   // la variable es solo para pruebas
    $params['access_token'] = $cfg['token'];
    $ch = curl_init();
    if ($metodo === 'GET') curl_setopt($ch, CURLOPT_URL, $url . '?' . http_build_query($params));
    else { curl_setopt($ch, CURLOPT_URL, $url); curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params)); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode((string)$r, true) ?: [];
    if ($code >= 400 || isset($j['error']) || $r === false) throw new Exception(($j['error']['message'] ?? "HTTP $code") . (isset($j['error']['error_user_msg']) ? ' — ' . $j['error']['error_user_msg'] : ''));
    return $j;
}

function cg_km($a, $b, $c, $d) { $k = cos(deg2rad(($a + $c) / 2)); return hypot(($a - $c) * 111.2, ($b - $d) * 111.2 * $k); }
function cg_tz($s, $c) {
    if (!empty($c['tz'])) return $c['tz'];
    return ['ar' => 'America/Argentina/Cordoba', 'br' => 'America/Sao_Paulo', 'uy' => 'America/Montevideo', 'py' => 'America/Asuncion'][$c['pais']] ?? 'UTC';
}
function cg_hora($tz, $ahora) { $d = new DateTime('@' . $ahora); $d->setTimezone(new DateTimeZone($tz)); return (int)$d->format('G') + (int)$d->format('i') / 60; }

/* Datos de entrada. Para probar sin red: AVISOSUL_RAYOS_JSON, AVISOSUL_PRON_JSON (archivos) y AVISOSUL_AHORA (epoch). */
function cg_ahora() { return getenv('AVISOSUL_AHORA') ? (int)getenv('AVISOSUL_AHORA') : time(); }
function cg_rayos() { $f = getenv('AVISOSUL_RAYOS_JSON'); return $f ? json_decode((string)file_get_contents($f), true) : rayos_datos(); }
function cg_pron() { $f = getenv('AVISOSUL_PRON_JSON'); return $f ? json_decode((string)file_get_contents($f), true) : pronostico_datos(); }
function cg_dir_datos() { $r = dirname(__DIR__); return getenv('AVISOSUL_VIVO') ? getenv('AVISOSUL_VIVO') . '/datos' : (is_dir("$r/vivo/datos") ? "$r/vivo/datos" : "$r/datos"); }

/* Aviso oficial naranja/rojo vigente de granizo, tormenta o viento en la ciudad (vivo/datos/<slug>.json, lo bajan los agentes). */
function cg_aviso_oficial($s, $ahora) {
    $a = json_decode((string)@file_get_contents(cg_dir_datos() . "/$s.json"), true) ?: [];
    foreach ((array)($a['avisos'] ?? []) as $x) {
        $d = strtotime($x['desde'] ?? '') ?: 0; $h = strtotime($x['hasta'] ?? '') ?: 0;
        if ($d > $ahora || $h <= $ahora) continue;
        if (!in_array($x['nivel'] ?? '', ['naranja', 'rojo'], true)) continue;
        $t = ($x['titulo_es'] ?? '') . ' ' . ($x['titulo_pt'] ?? '');
        if (preg_match(CG_EVENTOS, $t)) return trim($x['titulo_es'] ?? $x['titulo_pt'] ?? 'aviso oficial') . ' (' . $x['nivel'] . ')';
    }
    return '';
}

/* Cómo está cada ciudad ahora: clase de alerta ('vivo', 'pronostico' o ''), si la tormenta sigue cerca, y el motivo en texto. */
function cg_situacion($cfg, $ahora) {
    $ry = cg_rayos(); $pr = cg_pron();
    $ry_ok = $ry && $ahora - (int)($ry['ultimo'] ?? 0) <= 20 * 60;           // datos de rayos de hace más de 20 min: no se usan
    $pr_ok = $pr && !empty($pr['pasos']) && $ahora - (int)($pr['t'] ?? $pr['pasos'][0]) <= 12 * 3600;
    $idx = $pr_ok ? intdiv($ahora - (int)$pr['pasos'][0], 10800) : -1;
    $todas = []; foreach (json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json') ?: '[]', true) ?: [] as $x) $todas[$x['slug']] = $x;
    $out = [];
    foreach ($cfg['ciudades'] as $s => $c) {
        $c += $todas[$s] ?? []; $c['nombre'] = $c['nombre'] ?? $s;
        $e = ['slug' => $s, 'nombre' => $c['nombre'], 'clase' => '', 'motivo' => '', 'sigue' => false, 'km' => null, 'gv' => 0, 'rayos_ok' => $ry_ok];
        if ($ry_ok) {
            $y = (array)($ry['ciudades'][$s] ?? []);
            if (!isset($y['km']) && isset($c['lat'])) {                           // ciudad que agente_rayos todavía no conoce (Campo Grande): se calcula acá
                $cerca = null; $n = 0;
                foreach ((array)($ry['rayos'] ?? []) as $r) { $d = cg_km($c['lat'], $c['lon'], $r[0], $r[1]); if ($d <= 30) { $n++; $cerca = $cerca === null ? $d : min($cerca, $d); } }
                if ($n) { $y['km'] = round($cerca); $y['n15'] = $n; }
            }
            $km = isset($y['km']) && (int)($y['n15'] ?? 0) > 0 ? (float)$y['km'] : null;
            $gv = (int)($y['gv']['n'] ?? 0); $gmin = (int)($y['gv']['min'] ?? 999); $ll = (array)($y['llega'] ?? []);
            $e['km'] = $km; $e['gv'] = $gv;
            $cerca = $km !== null && $km <= (float)$cfg['vivo_km'];
            if ($gv >= 2 && $gmin === 0 && $cerca) { $e['clase'] = 'vivo'; $e['motivo'] = "granizo encima (nivel $gv) con rayos a " . round($km) . ' km'; }
            elseif ((int)($ll['gr'] ?? 0) >= 2 && (int)($ll['min'] ?? 999) <= (int)$cfg['llega_min'] && $cerca) {
                $e['clase'] = 'vivo'; $e['motivo'] = "celda con granizo (nivel {$ll['gr']}) llegando en ~{$ll['min']} min, rayos a " . round($km) . ' km'; }
            $e['sigue'] = $e['clase'] === 'vivo' || ($gv >= 1 && $km !== null && $km <= (float)$cfg['sigue_km']);
        }
        if ($e['clase'] === '') {
            $of = cg_aviso_oficial($s, $ahora);
            $g = $pr_ok && empty($c['solo_vivo']) ? (int)(($pr['ciudades'][$s]['g'] ?? '')[$idx] ?? 0) : 0;   // '-' o fuera de rango = 0
            if ($of !== '' && (empty($c['solo_vivo']) || preg_match('/(granizo|vendaval|viento|vento|rajada)/iu', $of))) { $e['clase'] = 'pronostico'; $e['motivo'] = $of; }
            elseif ($g >= 2) { $e['clase'] = 'pronostico'; $e['motivo'] = "pronóstico propio de granizo nivel $g para estas 3 h"; }
            if ($e['clase'] !== '') $e['sigue'] = true;
        }
        $e['cfg'] = $c; $e['tz'] = cg_tz($s, $c); $e['hora'] = cg_hora($e['tz'], $ahora);
        $out[$s] = $e;
    }
    return ['ciudades' => $out, 'rayos_ok' => $ry_ok, 'pron_ok' => $pr_ok, 'idx' => $idx];
}

/* ¿Se puede prender ahora según el horario de Deik? */
function cg_horario_ok($clase, $h) {
    if ($h < 7) return false;                     // de 0 a 7 no se prende nada nuevo
    if ($clase === 'vivo') return true;
    return $clase === 'pronostico' && $h >= 15;
}
function cg_permitida($cfg, $c) { return !empty($c['campana']) && !empty($c['video']) && in_array($c['pais'] ?? '', $cfg['paises_solos'], true); }

/* Gasto de hoy (ARS) en la cuenta y por campaña, según Meta. */
function cg_gasto($cfg) {
    $tot = 0.0; $por = []; $reg = [];
    $r = cg_graph($cfg, 'GET', 'act_' . $cfg['cuenta'] . '/insights', ['level' => 'campaign', 'fields' => 'campaign_id,spend,actions', 'date_preset' => 'today', 'limit' => 200]);
    foreach ((array)($r['data'] ?? []) as $x) {
        $v = (float)($x['spend'] ?? 0); $por[$x['campaign_id']] = $v; $tot += $v; $n = 0;
        foreach ((array)($x['actions'] ?? []) as $a)                         // registros del píxel (CompleteRegistration)
            if (in_array($a['action_type'] ?? '', ['offsite_conversion.fb_pixel_complete_registration', 'complete_registration'], true)) $n = max($n, (int)$a['value']);
        $reg[$x['campaign_id']] = $n;
    }
    return [$tot, $por, $reg];
}
function cg_estados_meta($cfg, $ids) {
    if (!$ids) return [];
    // ?ids= ya no existe desde la v26 de la API (15/12: "The ids query parameter is deprecated"): se piden las campañas de la cuenta
    $r = cg_graph($cfg, 'GET', 'act_' . $cfg['cuenta'] . '/campaigns', ['fields' => 'id,status,effective_status,daily_budget', 'limit' => 500]);
    // devuelve todas las de la cuenta: las que no son del servidor (las maneja la rutina) también cuentan para el tope del día
    $o = []; foreach ((array)($r['data'] ?? []) as $x) if (!empty($x['id'])) $o[$x['id']] = ['status' => $x['status'] ?? '', 'efectivo' => $x['effective_status'] ?? '', 'budget' => (int)($x['daily_budget'] ?? 0), 'nuestra' => in_array($x['id'], $ids, true)];
    return $o;
}

/* Una vuelta: decide y (si no es prueba) aplica. Devuelve las líneas de lo hecho. */
function cg_vuelta($prueba = false) {
    $cfg = cg_cfg(); $ahora = cg_ahora(); $hechos = [];
    if (empty($cfg['activo'])) return ['campañas: reglas apagadas en meta_ads.json'];
    $simular = $prueba || !empty($cfg['prueba']) || $cfg['token'] === '';
    $sit = cg_situacion($cfg, $ahora); $C = $sit['ciudades'];
    $est = $prueba ? (json_decode((string)@file_get_contents(dir_privado() . '/campanas_granizo.json'), true) ?: [])
                   : con_archivo('campanas_granizo.json', fn($d) => [$d, $d]);
    $est += ['c' => []];

    // lo que dice Meta: gasto de hoy y estado real de cada campaña (si alguien la pausó a mano, se respeta)
    $gasto = 0.0; $gpor = []; $greg = []; $meta = [];
    if (!$simular) {
        try { [$gasto, $gpor, $greg] = cg_gasto($cfg); $meta = cg_estados_meta($cfg, array_values(array_filter(array_column($cfg['ciudades'], 'campana')))); }
        catch (Exception $x) { cg_log('ERROR campañas: no pude leer Meta: ' . $x->getMessage()); return ['ERROR leyendo Meta: ' . $x->getMessage()]; }
    }
    foreach ($est['c'] as $s => &$x) {
        $id = $cfg['ciudades'][$s]['campana'] ?? '';
        if (!empty($x['on']) && isset($meta[$id]) && $meta[$id]['status'] !== 'ACTIVE') {
            $x = ['on' => false, 'manual_hasta' => $ahora + 3600 * (float)$cfg['respeto_manual_h']];
            $hechos[] = "{$C[$s]['nombre']}: la pausaron a mano en Meta; no la vuelvo a prender por {$cfg['respeto_manual_h']} h";
        }
    } unset($x);

    // granizo en vivo levanta el tope de antes de las 18 h solo si es de una ciudad que está prendida o que se puede prender ahora
    // (20/12: Asunción solo con pronóstico subió a 4.900 a las 15:42 por un vivo de otra ciudad que no corría)
    $dia_ar = gmdate('Ymd', $ahora - 3 * 3600);
    $hay_vivo = false;
    foreach ($C as $s => $e) {
        if ($e['clase'] !== 'vivo' || !cg_permitida($cfg, $e['cfg']) || !empty($e['cfg']['apagada'])) continue;
        $x = $est['c'][$s] ?? [];
        if (!empty($x['on']) || (cg_horario_ok('vivo', $e['hora']) && (int)($x['manual_hasta'] ?? 0) <= $ahora && ($x['corte_dia'] ?? '') !== $dia_ar)) $hay_vivo = true;
    }
    // tope del día: antes de las 18 h (hora de Argentina) 10.000 entre todas, salvo granizo en vivo
    $h_ar = cg_hora('America/Argentina/Cordoba', $ahora);
    $tope = ($h_ar >= 7 && $h_ar < 18 && !$hay_vivo) ? (float)$cfg['tope_antes_18'] : (float)$cfg['tope_dia'];
    // regla del diario compartido (15/12): gasto × 1,10 y, de cada campaña activa que no es del servidor, lo que todavía puede gastar
    $ajenas = 0.0;
    foreach ($meta as $id => $m)
        if (empty($m['nuestra']) && $m['status'] === 'ACTIVE' && in_array($m['efectivo'], ['ACTIVE', ''], true) && $m['budget'] > 0)
            $ajenas += max(0, $m['budget'] / 100 * 1.25 - (float)($gpor[$id] ?? 0));
    $libre = $tope - $gasto * 1.10 - $ajenas;

    $pausar = function ($s, $porque, $bloquear = false) use (&$est, &$hechos, $cfg, $C, $simular, $ahora) {
        $id = $cfg['ciudades'][$s]['campana']; $txt = "PAUSAR {$C[$s]['nombre']}: $porque";
        if (!$simular) {
            try { cg_graph($cfg, 'POST', $id, ['status' => 'PAUSED', 'daily_budget' => (int)$cfg['base_pausada'] * 100]); }
            catch (Exception $x) { $hechos[] = "ERROR $txt: " . $x->getMessage(); return; }   // se reintenta en la próxima vuelta
        }
        $est['c'][$s] = ['on' => false, 'ult_pausa' => time()] + ($bloquear ? ['corte_dia' => gmdate('Ymd', $ahora - 3 * 3600)] : []); $hechos[] = ($simular ? '[prueba] ' : '') . $txt;
    };

    // 1) pausas: horario, tope del día y fin de la tormenta
    foreach ($est['c'] as $s => $x) {
        if (empty($x['on']) || !isset($C[$s])) continue; $e = $C[$s];
        if ($e['hora'] >= 1 && $e['hora'] < 7) { $pausar($s, 'es la 1 de la mañana o más tarde (hora local), de 1 a 7 no corre nada'); continue; }
        if (!$simular && $libre <= 0) { $pausar($s, 'se llegó al tope del día (ARS ' . number_format($gasto, 0, ',', '.') . ($ajenas > 0 ? ' gastados + ' . number_format($ajenas, 0, ',', '.') . ' reservados por otras campañas activas' : '') . ' de ' . number_format($tope, 0, ',', '.') . ')'); continue; }
        $id = $cfg['ciudades'][$s]['campana']; $g = (float)($gpor[$id] ?? 0); $n = (int)($greg[$id] ?? 0);
        if (!$simular && $n === 0 && $g >= (float)$cfg['cero_registros_gasto']) { $pausar($s, 'ARS ' . number_format($g, 0, ',', '.') . ' gastados hoy y ningún registro', true); continue; }
        if (!$simular && $n > 0 && $g >= (float)$cfg['costo_min_gasto'] && $g / $n > (float)$cfg['costo_max_registro']) {
            $pausar($s, 'el registro sale ARS ' . round($g / $n) . ' (más de ' . $cfg['costo_max_registro'] . "; $n registros con ARS " . number_format($g, 0, ',', '.') . ')', true); continue; }
        if (!$e['rayos_ok'] && $x['clase'] === 'vivo' && !$e['sigue']) continue;           // sin rayos frescos no se pausa por calma
        // Fuera del horario del pronóstico (antes de las 15 h), un aviso o pronóstico solo no la mantiene prendida: hace falta
        // granizo vivo o tormenta con granizo a menos de 'sigue_km' (18/12: Santa Fe siguió a las 8 h por un aviso SMN sin rayos cerca).
        $cerca = $e['gv'] >= 1 && $e['km'] !== null && $e['km'] <= (float)$cfg['sigue_km'];
        $sigue = $e['clase'] === 'vivo' || $cerca || ($e['clase'] === 'pronostico' && ($e['hora'] >= 15 || $e['hora'] < 1));
        $calma = $sigue ? 0 : (int)($x['calma'] ?? 0) + 1; $est['c'][$s]['calma'] = $calma;
        if ($calma >= (int)$cfg['vueltas_calma']) $pausar($s, "terminó la alerta ($calma vueltas sin granizo ni tormenta a menos de {$cfg['sigue_km']} km)");
    }

    // 2) candidatas a prender, en orden de prioridad
    $cand = [];
    foreach ($C as $s => $e) {
        if ($e['clase'] === '' || !empty($est['c'][$s]['on']) || !empty($e['cfg']['apagada'])) continue;   // apagada: ni propuesta
        if (!cg_permitida($cfg, $e['cfg'])) {
            $k = 'prop:' . $s . ':' . gmdate('Ymd', $ahora);
            if (empty($est['avisado'][$k])) { $hechos[] = "PROPUESTA para Deik (no se prende sola: " . (empty($e['cfg']['video']) ? 'sin video' : 'fuera de la regla') . "): {$e['nombre']}, {$e['motivo']}"; $est['avisado'][$k] = 1; }
            continue;
        }
        if (!cg_horario_ok($e['clase'], $e['hora'])) continue;
        if ((int)($est['c'][$s]['manual_hasta'] ?? 0) > $ahora) continue;
        if (($est['c'][$s]['corte_dia'] ?? '') === gmdate('Ymd', $ahora - 3 * 3600)) continue;   // cortada por costo hoy (día de Argentina)
        $p = array_search($s, $cfg['prioridad'], true);
        $cerca = $e['gv'] >= 1 && $e['km'] !== null && $e['km'] <= (float)$cfg['sigue_km'];   // granizo o tormenta encima pesa más que un aviso
        $cand[] = [$e['clase'] === 'vivo' ? 0 : ($cerca ? 1 : 2), $p === false ? 99 : $p, -(int)$e['cfg']['hab'], $s];
    }
    sort($cand);
    $prendidas = count(array_filter($est['c'], fn($x) => !empty($x['on'])));
    foreach ($cfg['ciudades'] as $s => $c)                                   // las que alguien prendió a mano también cuentan
        if (empty($est['c'][$s]['on']) && ($meta[$c['campana']]['status'] ?? '') === 'ACTIVE') $prendidas++;
    foreach ($cand as [, , , $s]) {
        $e = $C[$s];
        $espera = '';
        if ($prendidas >= (int)$cfg['max_prendidas']) $espera = "ya hay $prendidas prendidas";
        elseif (!$simular && $libre < (float)$cfg['min_para_prender']) $espera = 'quedan ARS ' . number_format(max(0, $libre), 0, ',', '.') . ' del tope del día';
        if ($espera !== '') {                                                  // se anota una vez por ciudad, día y motivo
            $k = 'esp:' . md5($s . preg_replace('/\d/', '', $espera)) . ':' . gmdate('Ymd', $ahora);
            if (empty($est['avisado'][$k])) { $hechos[] = "EN ESPERA {$e['nombre']} ({$e['motivo']}): $espera"; $est['avisado'][$k] = 1; }
            continue;
        }
        $est['c'][$s] = ['on' => true, 'desde' => $ahora, 'clase' => $e['clase'], 'motivo' => $e['motivo'], 'calma' => 0, 'nuevo' => 1];
        $prendidas++;
    }

    // 3) presupuesto de cada prendida: tope por campaña, sin pasar entre todas lo que queda del día
    $on = array_keys(array_filter($est['c'], fn($x) => !empty($x['on'])));
    $n = count($on);
    foreach ($on as $s) {
        $c = $cfg['ciudades'][$s]; $id = $c['campana']; $x = $est['c'][$s];
        $tc = $n === 1 ? (float)$cfg['tope_sola'] : (float)$cfg['tope_campana'];
        $ya = (float)($gpor[$id] ?? 0);
        $pres = $simular ? $tc : min($tc, $ya + max(0, $libre) / max(1, $n) / 1.25);   // margen por el 25 % de más que puede gastar Meta
        $nr = (int)($greg[$id] ?? 0);
        $probada = $nr > 0 && $ya / $nr <= (float)$cfg['costo_max_registro'];          // ya trajo registros a buen costo hoy
        if (!$probada && (float)$cfg['arranque'] > 0) $pres = min($pres, (float)$cfg['arranque']);
        $nuevo = !empty($x['nuevo']);
        if (!$simular && $nuevo && $pres < (float)$cfg['min_meta']) {           // no alcanza para el mínimo de Meta: no se intenta prender
            $k = 'esp:' . md5($s . 'min_meta') . ':' . gmdate('Ymd', $ahora);
            if (empty($est['avisado'][$k])) { $hechos[] = "EN ESPERA {$C[$s]['nombre']} ({$x['motivo']}): quedan ARS " . number_format(max(0, $pres), 0, ',', '.') . ' para ella, menos que el mínimo de Meta (' . number_format($cfg['min_meta'], 0, ',', '.') . ')'; $est['avisado'][$k] = 1; }
            $est['c'][$s] = ['on' => false] + array_intersect_key($est['c'][$s], ['manual_hasta' => 1, 'corte_dia' => 1, 'ult_pausa' => 1]);
            continue;
        }
        $pres = max((float)$cfg['min_meta'], round($pres / 100) * 100); $cent = (int)$pres * 100; $cambia = $nuevo || abs(($meta[$id]['budget'] ?? 0) - $cent) > 0.05 * $cent;
        if (!$cambia) continue;
        $txt = $nuevo ? "PRENDER {$C[$s]['nombre']}: {$x['motivo']} (" . ($probada ? 'tope de hoy' : 'arranque chico, sube si el registro sale bien:') . ' ARS ' . number_format($pres, 0, ',', '.') . ')'
                      : "AJUSTAR {$C[$s]['nombre']}: presupuesto ARS " . number_format($pres, 0, ',', '.')
                        . ($probada ? (': ' . $nr . ' registros a ARS ' . round($ya / $nr) . ', sin pasar el tope del día') : ' (arranque chico hasta que haya registros a buen costo)');
        if (!$simular) {
            try { cg_graph($cfg, 'POST', $id, $nuevo ? ['status' => 'ACTIVE', 'daily_budget' => $cent] : ['daily_budget' => $cent]); }
            catch (Exception $ex) { $hechos[] = "ERROR $txt: " . $ex->getMessage(); if ($nuevo) $est['c'][$s] = ['on' => false]; continue; }
        }
        unset($est['c'][$s]['nuevo']); $hechos[] = ($simular ? '[prueba] ' : '') . $txt;
    }
    foreach ($est['c'] as $s => $x) if (!empty($x['nuevo'])) unset($est['c'][$s]['nuevo']);

    if (isset($est['avisado'])) $est['avisado'] = array_filter($est['avisado'], fn($k) => substr($k, -8) >= gmdate('Ymd', $ahora - 86400), ARRAY_FILTER_USE_KEY);
    if (!$prueba) {
        con_archivo('campanas_granizo.json', fn($d) => [$est, true]);
        foreach ($hechos as $h) cg_log($h);
        $imp = array_values(array_filter($hechos, fn($h) => preg_match('/^(\[prueba\] )?(PRENDER|PAUSAR|PROPUESTA|ERROR)/', $h)));
        if ($imp) {
            $txt = "El servidor de Aviso Sul acaba de hacer esto con las campañas de Meta (reglas de Deik):\n\n- " . implode("\n- ", $imp)
                 . "\n\nGasto de hoy en la cuenta: ARS " . number_format($gasto, 0, ',', '.') . ' (tope ' . number_format($tope, 0, ',', '.') . ").\n"
                 . "Registro completo en https://avisosul.com/admin/ . Para apagarlo: \"reglas\": {\"activo\": false} en meta_ads.json.";
            foreach (ADMINS as $a) @enviar_mail($a, 'Campañas: ' . mb_substr($imp[0], 0, 80), $txt);
        }
    }
    return $hechos;
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $prueba = in_array('--prueba', $argv, true);
    if ($prueba) {
        $cfg = cg_cfg(); $s = cg_situacion($cfg, cg_ahora());
        echo 'rayos ' . ($s['rayos_ok'] ? 'frescos' : 'VIEJOS') . ' · pronóstico ' . ($s['pron_ok'] ? "ok (paso {$s['idx']})" : 'sin dato') . "\n";
        foreach ($s['ciudades'] as $e) printf("  %-15s %5.1f h  %-10s %s\n", $e['nombre'], $e['hora'], $e['clase'] ?: '-', $e['motivo']);
    }
    $h = cg_vuelta($prueba);
    echo $h ? implode("\n", $h) . "\n" : "campañas: sin cambios\n";
}
