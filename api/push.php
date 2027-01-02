<?php
/* Aviso Sul / Alerta Sur — notificaciones push (llegan con la app o la web cerradas).
   GET  ?clave=1                                   -> {"key": clave pública VAPID}
   POST {"acao":"suscribir","sub":{endpoint,keys},"slugs":[…],"lang","pais","token"?}
   POST {"acao":"baja","endpoint"}
   CLI  php api/push.php enviar   (lo corre agentes.sh cada 10 min): manda cada aviso oficial nuevo de las ciudades
        que sigue cada suscripción, una sola vez por aviso. A quien no es Premium, como mucho una vez por día, el
        aviso suma una invitación suave a Premium ("te llega también por WhatsApp").
        Además, si el satélite (GOES-19, NOAA) ve tormenta eléctrica sobre una ciudad (RAYO_MIN rayos a menos de
        RAYO_KM km en los últimos 10 min), manda "Tormenta eléctrica sobre X" aclarando que no es un aviso oficial.
        Como mucho una vez cada 3 horas por ciudad y suscripción.
        Tormenta que ya pasó: a quien le llegó la alerta, "¿Cayó granizo?" con Sí y No (api/cayo.php).
        Granizo en vivo (api/granizo_vivo.php): si el satélite ve granizo sobre la ciudad o llegando, sale como un aviso
        más ("🧊 Granizo en vivo sobre X"), una vez por episodio, con las mismas alarmas y silencio que los oficiales.
   Granizo de vecinos (13/12/2026): si 2 o más personas marcan granizo (reporte + confirmación, o dos reportes juntos)
        a menos de VEC_KM km de un lugar en los últimos VEC_MIN min, manda "Vecinos reportan granizo cerca de X".
        Una vez cada 2 horas por lugar; se calla en el silencio y respeta la alarma "Granizo".
   Premium elige la distancia de los rayos (10, 25 o 50 km, campo rkm); el resto usa RAYO_KM.
   Premium: aviso la noche anterior. Entre las 21:00 y las 21:59 (hora de Brasilia/Buenos Aires, UTC-3) mira el
        pronóstico de mañana de cada lugar (datos/<slug>_tiempo.json, MET Norway) y, si trae tormenta, manda
        "Mañana puede haber tormenta en X" una sola vez por lugar y fecha. Se apaga con nant=0 en la suscripción.
        Es un pronóstico, no un aviso oficial: el texto lo dice.
   Alarmas y horario de silencio de Ajustes (campo pf de la suscripción: n = nivel mínimo 1-3, f = fenómenos,
        q = silencio de noche, d/h = desde/hasta en la hora del teléfono, tz = minutos respecto de UTC, rj = Premium
        silencia también los extremos). Un aviso oficial que cae en el silencio no se marca como enviado: sale al
        terminar el silencio si sigue vigente. Rayos y aviso de la noche anterior no son oficiales: se callan en el
        silencio y los rayos solo salen si eligió "Tormenta eléctrica". Suscripciones sin pf (viejas): sin filtro.
   Luna llena y luna nueva (13/12/2026, pedido de Deik): a las 20 h de cada teléfono (tz de pf, si no UTC-3), la noche
        más cercana a la luna llena o nueva manda "🌕 Esta noche hay luna llena" / "🌑 Luna nueva: noche de estrellas".
        Una vez por luna. Se calla en el silencio. Se apaga para todos con datos_privados/luna.json {"activo":false};
        cada suscripción se apaga con luna=0. Probar: php api/push.php enviar --prueba --luna-ahora.
   Las suscripciones se guardan en datos_privados/push.json. */
const RAYO_MIN = 10; const RAYO_KM = 15;   // gratis: fijo. Premium elige 10, 25 o 50 km (campo 'rkm' de la suscripción)
const RAYO_KMS = [10, 25, 50];
function rayo_min($km) { return $km <= 10 ? 5 : ($km >= 50 ? 15 : RAYO_MIN); }   // a menos distancia alcanzan menos rayos
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/_push.php';
require_once __DIR__ . '/rayos.php';
require_once __DIR__ . '/_invierno.php';   // nieve, hielo y frío en el hemisferio norte (2/1/2027)
require_once __DIR__ . '/granizo_vivo.php';
require_once __DIR__ . '/pronostico.php';   // riesgo de granizo de mañana por franja de 3 h, gratis para todos (15/12/2026)   // granizo en vivo del satélite, aunque no haya aviso oficial (12/12/2026)
const NOCHE_HORA = 21;   // hora local (UTC-3) del aviso de la noche anterior

/* Pronóstico de mañana de un lugar si trae tormenta (null si no, o si el archivo es viejo). $dia = fecha de mañana Y-m-d. */
/* luna: [tipo 'llena'|'nueva', id del evento] si la luna llena o nueva cae a menos de 12 h de esta noche, si no null */
const SINODICO = 29.530588853;
const NOVEDAD_ID = 'vista-2026-12';
function luna_evento($t) {
    $e = fmod(($t / 86400 + 2440587.5 - 2451550.1) / SINODICO, 1); if ($e < 0) $e += 1;
    foreach (['nueva' => 0.0, 'llena' => 0.5] as $tipo => $fase) {
        $d = $e - $fase; if ($d > 0.5) $d -= 1; if ($d < -0.5) $d += 1;   // días hasta/desde el evento, en fracción del ciclo
        $dias = $d * SINODICO;
        if (abs($dias) <= 0.5) return [$tipo, $tipo . '-' . gmdate('Y-m-d', (int)round($t - $dias * 86400))];
    }
    return null;
}
function tormenta_manana($slug, $dia, $ahora) {
    $f = raiz_datos() . "/{$slug}_tiempo.json";
    if (!file_exists($f) || filemtime($f) < $ahora - 6 * 3600) return null;   // pronóstico de hace más de 6 h: no avisamos
    $d = json_decode(@file_get_contents($f), true) ?: [];
    foreach ($d['dias'] ?? [] as $x) if (($x['f'] ?? '') === $dia) return ($x['k'] ?? '') === 'tormenta' ? $x : null;
    return null;
}

/* Riesgo de granizo de mañana según el pronóstico propio (3 modelos, pasos de 3 h). Devuelve ['n'=>nivel máx, 'd'=>hora desde, 'h'=>hora hasta]
   si algún paso de ese día local llega a nivel 2 (alto) o más; si no, null. Gratis para todos (Deik 15/12/2026). */
function granizo_manana($slug, $dia, $c) {
    static $p = false; if ($p === false) $p = pronostico_datos();
    if (!$p || empty($p['ciudades'][$slug]['g']) || ($p['t'] ?? 0) < time() - 18 * 3600) return null;
    $tz = new DateTimeZone($c['tz'] ?? (($c['pais'] ?? '') === 'ar' ? 'America/Argentina/Buenos_Aires' : 'America/Sao_Paulo'));
    $g = $p['ciudades'][$slug]['g']; $n = 0; $d = null; $h = null;
    foreach ($p['pasos'] as $k => $t) {
        $v = $g[$k] ?? '-'; if ($v === '-' || (int)$v < 2) continue;
        $lo = (new DateTime('@' . $t))->setTimezone($tz); if ($lo->format('Y-m-d') !== $dia) continue;
        $n = max($n, (int)$v); $hh = (int)$lo->format('G'); if ($d === null || $hh < $d) $d = $hh; $h = max($h ?? 0, min(24, $hh + 3));
    }
    return $n >= 2 ? ['n' => $n, 'd' => $d, 'h' => $h] : null;
}

/* ---- alarmas y silencio (mismo criterio que avisoPasa() de app.html y pasa() de agente_whatsapp.py) ---- */
const FENS = ['granizo', 'chuva', 'vento', 'raios', 'calor', 'frio', 'neve'];
function fen_de($a) {
    $t = mb_strtolower(($a['titulo_pt'] ?? '') . ' ' . ($a['titulo_es'] ?? '') . ' ' . ($a['evento'] ?? '') . ' ' . ($a['titulo_en'] ?? '') . ' ' . ($a['titulo_fr'] ?? '')); $f = [];
    if (preg_match('/granizo/u', $t)) $f[] = 'granizo';
    if (preg_match('/chuva|lluvia|alag|inunda|acumulado/u', $t)) $f[] = 'chuva';
    if (preg_match('/vento|viento|vendaval|ventania|r[aá]faga/u', $t)) $f[] = 'vento';
    if (preg_match('/tempestade|tormenta|raio|rayo|el[eé]tric/u', $t)) $f[] = 'raios';
    if (preg_match('/calor|temperaturas? (muito )?altas?|temperaturas? extremas?/u', $t)) $f[] = 'calor';
    if (preg_match('/fr[ií]o|geada|helada|freeze|frost|cold|chill/u', $t)) $f[] = 'frio';
    if (preg_match('/neve|nieve|nevada|nevasca|ventisca|snow|blizzard|winter storm|ice storm|winter weather|squall|sleet|freezing|hielo|gelo|\bice\b|icy/u', $t)) $f[] = 'neve';
    return $f;
}
/* hora local de la ciudad para los avisos en inglés: "Dec 14, 6:00 PM" */
function hora_en($iso, $tz) {
    if (!($x = strtotime($iso ?? ''))) return '';
    try { $d = new DateTime('@' . $x); $d->setTimezone(new DateTimeZone($tz)); return $d->format('M j, g:i A'); } catch (Exception $e) { return gmdate('M j, H:i', $x) . ' UTC'; }
}
/* hora de la ciudad (Bolivia, Perú y Ecuador no están en UTC-3) */
function hora_ciudad($t, $tz, $f = 'H:i') {
    try { return (new DateTime('@' . (int)$t))->setTimezone(new DateTimeZone($tz ?: 'America/Argentina/Buenos_Aires'))->format($f); } catch (Exception $e) { return gmdate($f, (int)$t - 3 * 3600); }
}
const FR_CIUDADES = ['montreal', 'quebec'];   // ciudades donde la mayoría habla francés
function hora_fr($iso, $tz) {   // "14 déc. à 18 h 00"
    if (!($x = strtotime($iso ?? ''))) return '';
    $m = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    try { $d = new DateTime('@' . $x); $d->setTimezone(new DateTimeZone($tz)); return $d->format('j') . ' ' . $m[(int)$d->format('n') - 1] . ' à ' . $d->format('G') . ' h ' . $d->format('i'); } catch (Exception $e) { return ''; }
}
function nivel_num($a) { return ($a['nivel'] ?? '') === 'rojo' ? 3 : (($a['nivel'] ?? '') === 'naranja' ? 2 : 1); }
/* ¿Es horario de silencio para esta suscripción? (hora del teléfono, con su zona horaria) */
function en_silencio($pf, $ahora) {
    if (!$pf || empty($pf['q'])) return false;
    $h = (int)gmdate('G', $ahora + 60 * (int)($pf['tz'] ?? -180)); $d = (int)($pf['d'] ?? 23); $hs = (int)($pf['h'] ?? 7);
    return $d > $hs ? ($h >= $d || $h < $hs) : ($h >= $d && $h < $hs);
}
/* Aviso oficial: 'si' se manda, 'no' no corresponde nunca, 'luego' cae en el silencio (se reintenta) */
function aviso_pasa($a, $pf, $esPrem, $ahora) {
    if (!$pf) return 'si';
    $n = nivel_num($a); if ($n < (int)($pf['n'] ?? 2)) return 'no';
    $f = fen_de($a); if ($f && !array_intersect($f, $pf['f'] ?? FENS)) return 'no';
    /* inminente (18/12/2026): aviso a muy corto plazo del SMN o granizo en vivo del satélite = la tormenta está encima o llega
       en menos de 2 h. Pasa el silencio de noche (como Piedra Libre): esperar a la mañana es avisar tarde. Solo lo calla rj. */
    $urge = ($a['tipo'] ?? '') === 'corto_plazo' || !empty($a['gv']);
    if (en_silencio($pf, $ahora) && (($n < 3 && !$urge) || ($esPrem && !empty($pf['rj'])))) return 'luego';
    return 'si';
}
function limpiar_pf($x) {   // lo que manda la app al suscribirse -> lo que se guarda
    if (!is_array($x)) return null;
    $f = array_values(array_intersect(FENS, (array)($x['f'] ?? [])));
    $tz = (int)($x['tz'] ?? -180); if ($tz < -720 || $tz > 840) $tz = -180;
    $pf = ['n' => max(1, min(3, (int)($x['n'] ?? 2))), 'f' => $f ?: FENS, 'q' => empty($x['q']) ? 0 : 1,
           'd' => max(0, min(23, (int)($x['d'] ?? 23))), 'h' => max(0, min(23, (int)($x['h'] ?? 7))), 'tz' => $tz];
    if (!empty($x['rj'])) $pf['rj'] = 1;   // solo cuenta si es Premium (se revisa al enviar)
    return $pf;
}

function raiz_datos() { $r = dirname(__DIR__); return is_dir("$r/vivo/datos") ? "$r/vivo/datos" : "$r/datos"; }
function email_de_token($tok) {
    if (!$tok) return [null, false];
    $h = hash('sha256', (string)$tok);
    foreach (['cuentas.json' => false, 'cuentas_nv.json' => true] as $f => $nv) {
        $p = dir_privado() . "/$f"; if (!file_exists($p)) continue;
        $d = json_decode(file_get_contents($p), true) ?: [];
        if ($nv) { if (isset($d[$h])) return [$d[$h]['email'], true]; }
        else foreach ($d as $em => $c) if (isset($c['ses'][$h])) return [$em, false];
    }
    return [null, false];
}

/* Granizo de vecinos (api/reportes.php): reportes de granizo de los últimos VEC_MIN minutos que otra persona confirmó
   (botón "Confirmar" o un segundo reporte de granizo a 10 km o menos y 30 min o menos). Un solo reporte suelto no avisa.
   Devuelve [lat, lon, t, tam, n] de cada uno. */
const VEC_KM = 20; const VEC_MIN = 45;
function vecinos_granizo($ahora) {
    $d = json_decode(@file_get_contents(dir_privado() . '/vecinos.json') ?: '{}', true) ?: [];
    $g = array_values(array_filter($d['rep'] ?? [], fn($x) => ($x['tipo'] ?? '') === 'granizo' && ($x['t'] ?? 0) >= $ahora - VEC_MIN * 60 && count($x['dn'] ?? []) < 3));
    $out = [];
    foreach ($g as $x) {
        $n = 1 + count($x['c'] ?? []); $k = cos(deg2rad($x['lat']));
        foreach ($g as $y) if ($y['id'] !== $x['id'] && ($y['v'] ?? '') !== ($x['v'] ?? '') && abs($y['t'] - $x['t']) <= 1800
            && hypot(($y['lat'] - $x['lat']) * 111, ($y['lon'] - $x['lon']) * 111 * $k) <= 10) $n++;
        if ($n >= 2) $out[] = [$x['lat'], $x['lon'], $x['t'], $x['tam'] ?? null, $n];
    }
    return $out;
}

/* ---------- envío (cron) ---------- */
if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') !== 'enviar') { echo "uso: php push.php enviar [--prueba]\n"; exit(1); }
    $prueba = in_array('--prueba', $argv, true);
    $local = new DateTime('now', new DateTimeZone('America/Sao_Paulo'));
    foreach ($argv as $x) if (preg_match('/^--hora=(\d{1,2})$/', $x, $m) && $prueba) $local->setTime((int)$m[1], 5);   // solo para probar
    $esNoche = (int)$local->format('G') === NOCHE_HORA;
    $manana = (clone $local)->modify('+1 day')->format('Y-m-d');
    $ciud = []; foreach ((json_decode(@file_get_contents(dirname(__DIR__) . '/ciudades.json'), true) ?: []) as $c) $ciud[$c['slug']] = $c;
    $prem = json_decode(@file_get_contents(dir_privado() . '/premium.json') ?: '{}', true) ?: [];
    $hoy = (new DateTime('now', new DateTimeZone('America/Argentina/Cordoba')))->format('Y-m-d');
    $cache = []; $env = 0; $mal = 0; $borr = 0; $ahora = time();
    $avisos = function ($slug) use (&$cache, $ahora) {
        if (!isset($cache[$slug])) {
            $d = json_decode(@file_get_contents(raiz_datos() . "/$slug.json") ?: '{}', true) ?: [];
            $cache[$slug] = array_merge(gv_avisos_de($slug),   // primero el granizo en vivo (api/granizo_vivo.php)
                array_values(array_filter($d['avisos'] ?? [], fn($a) => strtotime($a['hasta'] ?? '') > $ahora && (strtotime($a['desde'] ?? '') ?: 0) <= $ahora + (empty($a['inv']) ? 3 : 48) * 3600)));
        }
        return $cache[$slug];
    };
    $vg = vecinos_granizo($ahora);
    $ry = rayos_todos(); $rfresco = $ry && ($ahora - (int)($ry['ultimo'] ?? 0)) <= 20 * 60; $rcache = [];
    $rayos = function ($slug, $km = RAYO_KM) use ($ry, $rfresco, $ciud, &$rcache) {   // rayos de los últimos 10 min a menos de $km km
        if (!$rfresco || !isset($ciud[$slug])) return 0;
        $ck = "$slug|$km";
        if (!isset($rcache[$ck])) { $la = $ciud[$slug]['lat']; $lo = $ciud[$slug]['lon']; $k = cos(deg2rad($la)); $n = 0;
            foreach ($ry['rayos'] ?? [] as $r) if ($r[2] <= 10 && hypot(($r[0] - $la) * 111, ($r[1] - $lo) * 111 * $k) <= $km) $n++;
            $rcache[$ck] = $n; }
        return $rcache[$ck];
    };
    /* Novedad de Nimbus (asistente con IA): se cuenta una sola vez a cada suscripción, el primer momento en que alguno
       de sus lugares tiene inestabilidad (aviso oficial vigente, rayos cerca, o lluvia/tormenta ahora o en las próximas horas).
       Solo si el asistente está encendido en /admin/. */
    $ia = json_decode(@file_get_contents(dir_privado() . '/anthropic.json') ?: '{}', true) ?: [];
    $nimbusOn = !empty($ia['api_key']) && !empty($ia['activo']);
    $lunaCfg = json_decode(@file_get_contents(dir_privado() . '/luna.json') ?: '{}', true) ?: [];
    $novCfg = json_decode(@file_get_contents(dir_privado() . '/novedad.json') ?: '{}', true) ?: [];
    $novOn = (($novCfg['activo'] ?? true) && time() < strtotime('2026-12-21 03:00 UTC')) || ($prueba && in_array('--novedad-ahora', $argv ?? [], true));
    $lunaOn = ($lunaCfg['activo'] ?? true) || ($prueba && in_array('--luna-ahora', $argv ?? [], true));
    $inestable = function ($slug) use ($avisos, $rayos, $ahora) {
        if ($avisos($slug) || $rayos($slug) >= rayo_min(RAYO_KM)) return true;
        $t = json_decode(@file_get_contents(raiz_datos() . "/{$slug}_tiempo.json") ?: '{}', true) ?: [];
        if (!$t || $ahora - (strtotime($t['actualizado'] ?? '') ?: 0) > 3 * 3600) return false;
        if (preg_match('/rain|thunder|shower|drizzle|sleet/i', (string)($t['ahora']['code'] ?? ''))) return true;
        foreach (array_slice($t['horas'] ?? [], 0, 3) as $h) if ((int)($h['prob'] ?? 0) >= 70) return true;
        return false;
    };
    $cay = cayo_leer();   // alertas que ya pasaron, para preguntar si cayó granizo (api/cayo.php)
    $reg = [];   // registro por episodio de alerta (alertas_registro.json, 15/12/2026): push que salieron y cuántos siguen la ciudad
    con_archivo('push.json', function ($d) use ($avisos, $rayos, $ry, $rfresco, $vg, $ciud, $prem, $hoy, $prueba, $ahora, $esNoche, $manana, $nimbusOn, $inestable, $lunaOn, $novOn, $argv, $cay, &$env, &$mal, &$borr, &$reg) {
        foreach ($d as $id => &$s) {
            $sl0 = array_slice($s['slugs'] ?? [], 0, 11);
            $en = in_array($s['lang'] ?? '', ['en', 'fr'], true) || ($sl0 && !array_filter($sl0, fn($x) => ($ciud[$x]['lang'] ?? '') !== 'en'));   // Hail Ahead (14/12/2026): avisos en inglés y con la hora de la ciudad
            $es = !$en && ($s['lang'] ?? 'pt') === 'es'; $n = 0;
            /* francés (14/12/2026): teléfono en francés, o suscripción vieja con solo Montréal/Québec. Solo cambia el aviso oficial;
               lo demás (rayos, Nimbus, luna) sigue en inglés hasta que la app tenga francés */
            $fr = $en && (($s['lang'] ?? '') === 'fr' || (($s['lang'] ?? '') !== 'en' && !array_diff($sl0, FR_CIUDADES)));
            /* todo lo de esta vuelta para esta persona se junta en UNA notificación (pedido de Deik 13/12): cada envío va a la cola,
               se da por bueno y al final sale uno solo; si falla, se deshacen las marcas (env, nimbus, nov) para reintentar en la próxima vuelta */
            $Q = []; $tom = []; $antes = ['env' => $s['env'] ?? null, 'nimbus' => $s['nimbus'] ?? null, 'nov' => $s['nov'] ?? null, 'upsell' => $s['upsell'] ?? null]; $envAntes = $env;
            $cola = function (array $m, $ttl = 21600) use (&$Q) { $Q[] = [$m, $ttl]; return 201; };
            $esPrem = !empty($s['email']) && empty($s['nv']) && (int)($prem[$s['email']]['hasta'] ?? 0) > $ahora;
            $pf = $s['pf'] ?? null; $calla = en_silencio($pf, $ahora); $callaTodo = $calla && $esPrem && !empty($pf['rj']);   // rayos y noche anterior no son oficiales: se callan en el silencio
            $quiereRayos = !$pf || in_array('raios', $pf['f'] ?? FENS, true);
            foreach (array_slice($s['slugs'] ?? [], 0, 11) as $slug) foreach ($avisos($slug) as $a) {
                $k = substr(sha1($slug . '|' . ($a['id'] ?? (($a['url'] ?? '') . '|' . ($a['desde'] ?? '')))), 0, 16);
                $rk = $a['id'] ?? ('of:' . $slug . ':' . $k);
                if (!isset($reg[$rk])) $reg[$rk] = ['slug' => $slug, 'titulo' => $a['titulo_es'] ?? ($a['titulo_pt'] ?? ''), 'nivel' => $a['nivel'] ?? '', 'push' => 0, 'seguidores' => 0];
                $reg[$rk]['seguidores']++;
                if (isset($s['env'][$k]) || $n >= 3) continue;
                if (aviso_pasa($a, $pf, $esPrem, $ahora) !== 'si') { if ($prueba) echo "prueba → $id: filtrado " . ($a['nivel'] ?? '') . ' ' . ($a['titulo_es'] ?? '') . "\n"; continue; }
                $acp = ($a['tipo'] ?? '') === 'corto_plazo' ? 'acp-' . $slug : null;   // el SMN renueva estos avisos cada tanto: uno cada 90 min por ciudad, salvo que suba de nivel
                if ($acp && array_filter(range(nivel_num($a), 3), fn($x) => (int)($s['env'][$acp . '-' . $x] ?? 0) > $ahora - 90 * 60)) { $s['env'][$k] = $ahora; continue; }
                $nom = $ciud[$slug]['nombre'] ?? $slug; $t = $en ? ($a['titulo_en'] ?? ($a['titulo_es'] ?? '')) : ($es ? ($a['titulo_es'] ?? '') : ($a['titulo_pt'] ?? ''));
                $tzs = $ciud[$slug]['tz'] ?? null; $hs = fn($x) => ($x = strtotime($x ?? '')) ? hora_ciudad($x, $tzs, 'd/m H:i') : '';
                if ($fr && !empty($a['titulo_fr'])) $t = $a['titulo_fr'];
                if ($fr) $nom = ['quebec' => 'Québec'][$slug] ?? $nom;
                $cuerpo = $fr ? 'Jusqu’à ' . hora_fr($a['hasta'] ?? null, $ciud[$slug]['tz'] ?? 'America/Toronto') . '. Touchez pour voir la carte et quoi faire.'
                    : ($en ? 'Until ' . hora_en($a['hasta'] ?? null, $ciud[$slug]['tz'] ?? 'America/New_York') . '. Tap to see the map and what to do.'
                    : ($es ? 'Hasta ' : 'Até ') . $hs($a['hasta'] ?? null) . '. ' . ($es ? 'Tocá para ver el mapa y qué hacer.' : 'Toque para ver o mapa e o que fazer.'));
                if (($a['tipo'] ?? '') === 'corto_plazo' && !$en && !$fr) {   // aviso a muy corto plazo (tormenta encima o por llegar): qué hacer ya y, si el satélite la sigue, en cuánto llega (18/12/2026)
                    $ll = $rfresco ? ($ry['ciudades'][$slug]['llega'] ?? null) : null; $mn = $ll ? max(5, (int)($ll['min'] ?? 0)) : 0;
                    $cuerpo = ($mn ? ($es ? "La tormenta podría llegar en unos $mn min, cerca de las " : "A tempestade pode chegar em uns $mn min, perto das ") . hora_ciudad($ahora + $mn * 60, $ciud[$slug]['tz'] ?? null) . '. ' : '')
                        . ($es ? 'Guardá el auto y buscá un techo mientras pase. Vale hasta las ' : 'Guarde o carro e procure abrigo enquanto passa. Vale até as ') . substr($hs($a['hasta'] ?? null), -5) . '. '
                        . ($es ? 'Tocá para ver el radar.' : 'Toque para ver o radar.');
                }
                $ti = $a['titulo_en'] ?? '';
                if (!empty($a['inv'])) {   // nieve, hielo o frío: llega hasta 48 h antes, así que dice cuándo empieza y qué conviene hacer antes
                    $fut = (strtotime($a['desde'] ?? '') ?: 0) > $ahora + 1800; $tzi = $ciud[$slug]['tz'] ?? 'America/New_York';
                    $hh = $fr ? fn($x) => hora_fr($x, $tzi) : ($en ? fn($x) => hora_en($x, $tzi) : $hs);
                    $w = $fr ? ['Du ', ' au ', 'Jusqu’à '] : ($en ? ['From ', ' to ', 'Until '] : ($es ? ['Desde ', ' hasta ', 'Hasta '] : ['De ', ' até ', 'Até ']));
                    $cuerpo = ($fut ? $w[0] . $hh($a['desde']) . $w[1] : $w[2]) . $hh($a['hasta']) . '. ' . inv_consejo($ti, $fr ? 'fr' : ($en ? 'en' : ($es ? 'es' : 'pt')));
                }
                $tit = !empty($a['inv']) ? inv_emoji($ti) . $t . ' · ' . $nom : (($a['tipo'] ?? '') === 'corto_plazo' ? '⚠️ ' . $nom . ': ' . mb_strtolower(mb_substr($t, 0, 1)) . mb_substr($t, 1) : '⚠️ ' . $t . ' · ' . $nom);   // la ciudad primero: el iPhone corta los títulos largos
                $msg = ['title' => $tit, 'body' => $cuerpo, 'url' => '/' . $slug . '/', 'tag' => 'aviso-' . $k];
                if (!empty($a['gv'])) $msg = ['title' => '🧊 ' . $t, 'body' => $en
                    ? 'The satellite sees it now. Park your car under cover and stay away from windows. Not an official warning. Tap to see the radar.'
                    : ($es
                    ? 'Lo ve el satélite ahora. Guardá el auto y alejate de las ventanas. No es un aviso oficial. Tocá para ver el radar.'
                    : 'O satélite está vendo agora. Guarde o carro e fique longe das janelas. Não é um aviso oficial. Toque para ver o radar.'),
                    'url' => '/' . $slug . '/', 'tag' => 'aviso-' . $k];
                if (!empty($a['fuerte'])) { $msg['title'] = '⛈️ ' . $t; $msg['body'] = $en   // tormenta fuerte sin señal clara de granizo (24/12/2026)
                    ? 'The satellite sees a lot of lightning. Get indoors and park under cover if you can. If we see signs of hail, we will let you know. Not an official warning.'
                    : ($es
                    ? 'El satélite ve muchos rayos. Quedate bajo techo y guardá el auto si podés. Si vemos señales de granizo, te avisamos de nuevo. No es un aviso oficial.'
                    : 'O satélite está vendo muitos raios. Fique em local coberto e guarde o carro se puder. Se houver sinais de granizo, avisamos de novo. Não é um aviso oficial.'); }
                if (!$esPrem && !$en && ($s['upsell'] ?? '') !== $hoy) {   // en inglés no hay WhatsApp: sin esta invitación   // invitación a Premium: como mucho una vez por día
                    $msg['body'] .= $es ? ' Con Premium te llega también por WhatsApp.' : ' Com o Premium chega também pelo WhatsApp.';
                    $msg['premium'] = '/app/#premium'; $msg['accion'] = $es ? 'Ver Premium' : 'Ver Premium';
                    $s['upsell'] = $hoy;
                }
                $code = $cola($msg);
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']}\n";
                if ($code === 404 || $code === 410) { $s['_borrar'] = 1; $borr++; break 2; }
                if ($code >= 200 && $code < 300) { $s['env'][$k] = $ahora; $env++; $n++; $tom[] = $rk; if ($acp) $s['env'][$acp . '-' . nivel_num($a)] = $ahora; } else $mal++;
            }
            $km = ($esPrem && in_array((int)($s['rkm'] ?? 0), RAYO_KMS, true)) ? (int)$s['rkm'] : RAYO_KM;
            if (empty($s['_borrar']) && !$calla && $quiereRayos) foreach (array_slice($s['slugs'] ?? [], 0, 11) as $slug) {
                $nr = $rayos($slug, $km); $k = 'r-' . $slug;
                if ($nr < rayo_min($km) || $n >= 3 || (int)($s['env'][$k] ?? 0) > $ahora - 3 * 3600) continue;
                $nom = $ciud[$slug]['nombre'] ?? $slug;
                $msg = $en ? ['title' => '⚡ Lightning over ' . $nom, 'body' => "The satellite detected $nr lightning strikes within $km km in the last 10 minutes. Not an official warning. Tap to see the radar."]
                    : ($es
                    ? ['title' => '⚡ Tormenta eléctrica sobre ' . $nom, 'body' => "El satélite detectó $nr rayos a menos de $km km en los últimos 10 minutos. No es un aviso oficial. Tocá para ver el radar."]
                    : ['title' => '⚡ Tempestade com raios sobre ' . $nom, 'body' => "O satélite detectou $nr raios a menos de $km km nos últimos 10 minutos. Não é um aviso oficial. Toque para ver o radar."]);
                $msg += ['url' => '/' . $slug . '/', 'tag' => 'rayos-' . $slug . '-' . $ahora];   // tag nuevo cada vez: en iPhone un tag repetido reemplaza el aviso viejo sin sonar
                $code = $cola($msg);
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']}\n";
                if ($code === 404 || $code === 410) { $s['_borrar'] = 1; $borr++; break; }
                if ($code >= 200 && $code < 300) { $s['env'][$k] = $ahora; $env++; $n++; } else $mal++;
            }
            /* Granizo que marcan los vecinos cerca de uno de sus lugares (confirmado por al menos 2 personas).
               Una vez cada 2 horas por lugar. No es oficial, pero es inminente: desde el 18/12/2026 pasa el silencio de noche
               (solo lo calla rj de Premium) y respeta la alarma "Granizo". Si el satélite sigue la tormenta, dice en cuánto llega. */
            $quiereGranizo = !$pf || in_array('granizo', $pf['f'] ?? FENS, true);
            if ($vg && empty($s['_borrar']) && !$callaTodo && $quiereGranizo) foreach (array_slice($s['slugs'] ?? [], 0, 11) as $slug) {
                $k = 'v-' . $slug;
                if ($n >= 3 || !isset($ciud[$slug]) || (int)($s['env'][$k] ?? 0) > $ahora - 2 * 3600) continue;
                $la = $ciud[$slug]['lat']; $lo = $ciud[$slug]['lon']; $kc = cos(deg2rad($la)); $mejor = null;
                foreach ($vg as $r) { $dk = hypot(($r[0] - $la) * 111, ($r[1] - $lo) * 111 * $kc);
                    if ($dk <= VEC_KM && (!$mejor || $dk < $mejor[0])) $mejor = [$dk, $r]; }
                if (!$mejor) continue;
                [$dk, $r] = $mejor; $nom = $ciud[$slug]['nombre'] ?? $slug;
                $min = max(1, (int)round(($ahora - $r[2]) / 60)); $dist = $dk < 2 ? '' : (string)round($dk);
                $tam = ['ervilha' => ['arveja', 'ervilha', 'pea'], 'gude' => ['bolita', 'bola de gude', 'marble'], 'noz' => ['nuez', 'noz', 'walnut'], 'ovo' => ['huevo', 'ovo', 'egg']][$r[3]] ?? null;
                $msg = $en ? ['title' => '🧊 Neighbors report hail near ' . $nom, 'body' => "{$r[4]} people marked hail" . ($tam ? " ({$tam[2]} size)" : '') . ($dist ? " $dist km away" : ' right there') . " $min min ago. Not an official warning. Tap to see the map."]
                    : ($es ? ['title' => '🧊 Vecinos reportan granizo cerca de ' . $nom, 'body' => "{$r[4]} personas marcaron granizo" . ($tam ? " tamaño {$tam[0]}" : '') . ($dist ? " a $dist km" : ' ahí mismo') . " hace $min min. No es un aviso oficial. Tocá para ver el mapa."]
                           : ['title' => '🧊 Vizinhos relatam granizo perto de ' . $nom, 'body' => "{$r[4]} pessoas marcaram granizo" . ($tam ? " tamanho {$tam[1]}" : '') . ($dist ? " a $dist km" : ' aí mesmo') . " há $min min. Não é um aviso oficial. Toque para ver o mapa."]);
                $ll = $rfresco ? ($ry['ciudades'][$slug]['llega'] ?? null) : null; $mn = $ll ? max(5, (int)($ll['min'] ?? 0)) : 0;
                if ($mn && !$en) $msg['body'] = ($es ? "La tormenta podría llegar en unos $mn min, cerca de las " : "A tempestade pode chegar em uns $mn min, perto das ") . hora_ciudad($ahora + $mn * 60, $ciud[$slug]['tz'] ?? null) . '. ' . $msg['body'];
                $msg += ['url' => '/' . $slug . '/#vecinos', 'tag' => 'vecinos-' . $slug . '-' . $ahora];
                $code = $cola($msg, 3600);
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']}\n";
                if ($code === 404 || $code === 410) { $s['_borrar'] = 1; $borr++; break; }
                if ($code >= 200 && $code < 300) { $s['env'][$k] = $ahora; $env++; $n++; } else $mal++;
            }
            if ($nimbusOn && empty($s['_borrar']) && !$calla && empty($s['nimbus']) && $n < 3) foreach (array_slice($s['slugs'] ?? [], 0, 11) as $slug) {
                if (!$inestable($slug)) continue;
                $nom = $ciud[$slug]['nombre'] ?? $slug;
                $msg = $en ? ['title' => '☁️ Meet Nimbus, your weather buddy', 'body' => "Unsettled weather around $nom today. Ask Nimbus if it will rain, whether to head out, or how to use the app. Tap to chat."]
                    : ($es ? ['title' => '☁️ Conocé a Nimbus, tu asistente del tiempo', 'body' => "Hoy hay inestabilidad en $nom. Preguntale a Nimbus si va a llover, si conviene salir o cómo usar la app. Tocá para hablar con él."]
                           : ['title' => '☁️ Conheça o Nimbus, seu assistente do tempo', 'body' => "Hoje tem instabilidade em $nom. Pergunte ao Nimbus se vai chover, se dá para sair ou como usar o app. Toque para falar com ele."]);
                if (!$esPrem) { $msg['body'] .= $en ? ' Premium feature.' : ($es ? ' Exclusivo de Premium.' : ' Exclusivo do Premium.'); $msg['premium'] = '/app/#premium'; $msg['accion'] = 'Ver Premium'; }
                $msg += ['url' => '/' . $slug . '/#nimbus', 'tag' => 'nimbus'];
                $code = $cola($msg);
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']}\n";
                if ($code === 404 || $code === 410) { $s['_borrar'] = 1; $borr++; }
                elseif ($code >= 200 && $code < 300) { $s['nimbus'] = $ahora; $env++; $n++; } else $mal++;
                break;
            }
            /* Todos (gratis y Premium): mañana riesgo alto de granizo según el pronóstico, con la franja horaria (15/12/2026).
               Uno por lugar y fecha; gratis solo su primer lugar. Si sale, el de "tormenta mañana" de Premium no se repite. */
            if ($esNoche && !$calla && empty($s['_borrar']) && ($s['nant'] ?? 1)) foreach (array_slice($s['slugs'] ?? [], 0, $esPrem ? 11 : 1) as $slug) {
                $k = 'g-' . $slug . '-' . $manana;
                if (isset($s['env'][$k]) || !isset($ciud[$slug]) || !($t = granizo_manana($slug, $manana, $ciud[$slug]))) continue;
                $nom = $ciud[$slug]['nombre'] ?? $slug; $fj = sprintf('%02d', $t['d']) . ' a ' . sprintf('%02d', $t['h']) . ' h';
                $nv = $t['n'] >= 3 ? ($en ? 'very high' : ($es ? 'muy alto' : 'muito alto')) : ($en ? 'high' : 'alto');
                $msg = $en ? ['title' => '🧊 Hail risk ' . $nv . ' tomorrow in ' . $nom, 'body' => 'Most likely from ' . sprintf('%02d', $t['d']) . ':00 to ' . sprintf('%02d', $t['h']) . ':00. Forecast, not an official warning: keep the car under cover. Tap for details.']
                    : ($es ? ['title' => '🧊 Mañana riesgo ' . $nv . ' de granizo en ' . $nom, 'body' => "Más probable de $fj. Es pronóstico, no aviso oficial: dejá el auto bajo techo." . ($esPrem ? ' Tocá para ver el detalle.' : ' Con Premium te llega también por WhatsApp.')]
                           : ['title' => '🧊 Amanhã risco ' . $nv . ' de granizo em ' . $nom, 'body' => "Mais provável das " . str_replace(' a ', ' às ', $fj) . ". É previsão, não aviso oficial: deixe o carro coberto." . ($esPrem ? ' Toque para ver os detalhes.' : ' Com o Premium chega também pelo WhatsApp.')]);
                $msg += ['url' => '/' . $slug . '/', 'tag' => 'gzm-' . $slug . '-' . $manana];
                if (!$esPrem && !$en) { $msg['premium'] = '/app/#premium'; $msg['accion'] = 'Ver Premium'; }
                $code = $cola($msg);
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']}\n";
                if ($code === 404 || $code === 410) { $s['_borrar'] = 1; $borr++; break; }
                if ($code >= 200 && $code < 300) { $s['env'][$k] = $ahora; $s['env']['n-' . $slug . '-' . $manana] = $ahora; $env++; } else $mal++;
            }
            /* Invierno (2/1/2027): la tarde anterior, si mañana el pronóstico trae nieve, hielo o frío fuerte (nivel alto o más) y todavía no hay
               aviso oficial de invierno para ese lugar. Mismas reglas que el de granizo: uno por lugar y fecha; gratis, solo su primer lugar. */
            if ($esNoche && !$calla && empty($s['_borrar']) && ($s['nant'] ?? 1) && (!$pf || array_intersect(['neve', 'frio'], $pf['f'] ?? FENS))) foreach (array_slice($s['slugs'] ?? [], 0, $esPrem ? 11 : 1) as $slug) {
                $k = 'i-' . $slug . '-' . $manana; $x = isset($ciud[$slug]) ? (inv_leer(raiz_datos(), $slug, $ahora)['man'] ?? null) : null;
                if (isset($s['env'][$k]) || !$x || ($x['f'] ?? '') !== $manana || ($x['n'] ?? 0) < 2 || array_filter($avisos($slug), fn($a) => !empty($a['inv']))) continue;
                $nom = $ciud[$slug]['nombre'] ?? $slug; $us = ($ciud[$slug]['pais'] ?? '') === 'us'; $q = $x['por'][0] ?? 'nieve'; $det = inv_texto($x, $us, !$en);
                $tt = $en ? ['nieve' => '❄️ Snow likely tomorrow in ', 'hielo' => '🧊 Icy roads likely tomorrow in ', 'frio' => '🥶 Dangerous cold tomorrow in ', 'viento' => '💨 Strong wind tomorrow in ']
                    : ['nieve' => '❄️ Mañana puede nevar en ', 'hielo' => '🧊 Mañana puede haber hielo en ', 'frio' => '🥶 Mañana, frío peligroso en ', 'viento' => '💨 Mañana, viento fuerte en '];
                $msg = ['title' => $tt[$q] . $nom, 'body' => ($det ? mb_strtoupper(mb_substr($det, 0, 1)) . mb_substr($det, 1) . '. ' : '') . ($en ? 'Forecast, not an official warning: if one is issued, we will let you know.' : 'Es pronóstico, no aviso oficial: si sale uno, te avisamos.'),
                    'url' => '/' . $slug . '/', 'tag' => 'inv-' . $slug . '-' . $manana];
                $code = $cola($msg);
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']}\n";
                if ($code >= 200 && $code < 300) { $s['env'][$k] = $ahora; $env++; } else $mal++;
            }
            /* Premium: aviso la noche anterior si mañana hay tormenta en alguno de sus lugares (uno por lugar y fecha) */
            if ($esNoche && $esPrem && !$calla && empty($s['_borrar']) && ($s['nant'] ?? 1)) foreach (array_slice($s['slugs'] ?? [], 0, 11) as $slug) {
                $k = 'n-' . $slug . '-' . $manana;
                if (isset($s['env'][$k]) || !($t = tormenta_manana($slug, $manana, $ahora))) continue;
                $nom = $ciud[$slug]['nombre'] ?? $slug; $f = substr($manana, 8, 2) . '/' . substr($manana, 5, 2);
                $mm = (float)($t['mm'] ?? 0); $lluvia = $mm >= 1 ? ($es ? ", unos " : ", uns ") . round($mm) . ' mm' : '';
                $us = ($ciud[$slug]['pais'] ?? '') === 'us'; $g = fn($c) => $us ? round($c * 9 / 5 + 32) . '°F' : $c . '°C';
                $msg = $en ? ['title' => '⛈️ Storms possible tomorrow in ' . $nom, 'body' => 'The forecast shows storms tomorrow (high ' . $g($t['mx']) . ', low ' . $g($t['mn']) . '). This is a forecast, not an official warning: if one is issued, we will let you know. Tap for details.']
                    : ($es
                    ? ['title' => '⛈️ Mañana puede haber tormenta en ' . $nom, 'body' => "El pronóstico da tormenta para mañana $f (máx {$t['mx']}°, mín {$t['mn']}°$lluvia). Es un pronóstico, no un aviso oficial: si sale uno, te avisamos. Tocá para ver el detalle."]
                    : ['title' => '⛈️ Amanhã pode ter tempestade em ' . $nom, 'body' => "A previsão indica tempestade para amanhã $f (máx {$t['mx']}°, mín {$t['mn']}°$lluvia). É uma previsão, não um aviso oficial: se sair um, avisamos. Toque para ver os detalhes."]);
                $msg += ['url' => '/' . $slug . '/', 'tag' => 'noche-' . $slug . '-' . $manana];
                $code = $cola($msg);
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']}\n";
                if ($code === 404 || $code === 410) { $s['_borrar'] = 1; $borr++; break; }
                if ($code >= 200 && $code < 300) { $s['env'][$k] = $ahora; $env++; } else $mal++;
            }
            /* luna llena y luna nueva: a las 20 h del teléfono, una vez por luna, para disfrutar el cielo */
            $tzm = isset($pf['tz']) ? (int)$pf['tz'] : -180; $hLoc = (int)gmdate('G', $ahora + $tzm * 60);
            if ($lunaOn && empty($s['_borrar']) && !$calla && ($s['luna'] ?? 1) && $n < 3 && ($hLoc === 20 || ($prueba && in_array('--luna-ahora', $argv ?? [], true)))
                && ($ev = luna_evento($prueba && in_array('--luna-ahora', $argv ?? [], true) ? strtotime('2026-12-24 01:28 UTC') : $ahora)) && !isset($s['env']['luna-' . $ev[1]])) {
                $slug = ($s['slugs'] ?? [])[0] ?? ''; $nom = $ciud[$slug]['nombre'] ?? '';
                $msg = $ev[0] === 'llena'
                    ? ($en ? ['title' => '🌕 Full moon tonight', 'body' => 'Step outside and look east after sunset' . ($nom ? " in $nom" : '') . '. Tap to see the moon in Aviso Sul.']
                        : ($es ? ['title' => '🌕 Esta noche hay luna llena', 'body' => 'Salí a mirarla: aparece por el este cuando se pone el sol' . ($nom ? " en $nom" : '') . '. Tocá para ver la luna en Alerta Sur.']
                               : ['title' => '🌕 Hoje tem lua cheia', 'body' => 'Saia para olhar: ela nasce no leste quando o sol se põe' . ($nom ? " em $nom" : '') . '. Toque para ver a lua no Aviso Sul.']))
                    : ($en ? ['title' => '🌑 New moon: a night for stars', 'body' => 'The sky is at its darkest. Away from city lights you can see the Milky Way. Tap to see the moon in Aviso Sul.']
                        : ($es ? ['title' => '🌑 Luna nueva: noche de estrellas', 'body' => 'El cielo está bien oscuro. Lejos de las luces se ve la Vía Láctea. Tocá para ver la luna en Alerta Sur.']
                               : ['title' => '🌑 Lua nova: noite de estrelas', 'body' => 'O céu está bem escuro. Longe das luzes dá para ver a Via Láctea. Toque para ver a lua no Aviso Sul.']));
                $msg += ['url' => '/vista/?c=' . rawurlencode($slug) . '&luna=1', 'tag' => 'luna-' . $ev[1]];
                $code = $cola($msg, 6 * 3600);
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']}\n";
                if ($code === 404 || $code === 410) { $s['_borrar'] = 1; $borr++; }
                elseif ($code >= 200 && $code < 300) { $s['env']['luna-' . $ev[1]] = $ahora; $env++; } else $mal++;
            }
            /* novedad (13/12/2026, pedido de Deik): "conocé la vista en vivo", una sola vez por suscripción (campo 'nov', no en env que se borra),
               de 10 a 21 h del teléfono y hasta el 20/12. Desde el 13/12 también en inglés (Hail Ahead). Apagar: datos_privados/novedad.json {"activo":false} */
            if ($novOn && empty($s['_borrar']) && !$calla && $n < 3 && ($s['nov'] ?? '') !== NOVEDAD_ID
                && (($hLoc >= 10 && $hLoc <= 21) || ($prueba && in_array('--novedad-ahora', $argv ?? [], true)))) {
                $slug = ($s['slugs'] ?? [])[0] ?? ''; $esN = $es;
                $marca = $esN ? 'Alerta Sur' : 'Aviso Sul'; $enN = $en;
                $msg = $esN ? ['title' => "🗺️ Conocé la vista en vivo de $marca", 'body' => 'Radar, granizo y rayos en un solo mapa, tu riesgo de hoy y dónde guardar el auto. Tocá para verla.']
                            : ['title' => "🗺️ Conheça a visão ao vivo do $marca", 'body' => 'Radar, granizo e raios num só mapa, seu risco de hoje e onde guardar o carro. Toque para ver.'];
                if ($enN) $msg = ['title' => '🗺️ Meet the Hail Ahead live view', 'body' => 'Radar, hail and lightning on one map, your risk today and where to park your car. Tap to see it.'];
                $msg += ['url' => ($slug ? '/' . rawurlencode($slug) . '/' : '/app/') . '?vista=1', 'tag' => NOVEDAD_ID];
                $code = $cola($msg, 12 * 3600);
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']} | {$msg['url']}\n";
                if ($code === 404 || $code === 410) { $s['_borrar'] = 1; $borr++; }
                elseif ($code >= 200 && $code < 300) { $s['nov'] = NOVEDAD_ID; $env++; } else $mal++;
            }
            /* "¿Cayó granizo?" (24/12/2026): cuando la tormenta ya pasó (20 min sin verla), a quien le llegó la alerta. Va sola, una por alerta
               y como mucho una cada 12 h, de 8 a 22 h del teléfono. La respuesta va a api/cayo.php. */
            if (!$Q && empty($s['_borrar']) && !$calla && $hLoc >= 8 && $hLoc < 22 && (int)($s['env']['cayo'] ?? 0) < $ahora - 12 * 3600) foreach (array_slice($s['slugs'] ?? [], 0, 11) as $slug) {
                if (!($ep = cayo_pendiente($slug, $ahora, $cay)) || !isset($s['env'][substr(sha1($slug . '|' . $ep['id']), 0, 16)]) || isset($s['env']['cayo-' . $ep['id']])) continue;
                $nom = $ciud[$slug]['nombre'] ?? $slug; $u = '/vista/?c=' . rawurlencode($slug) . '&cayo=' . rawurlencode($ep['id']);
                $msg = $en ? ['title' => '❓ Did it hail in ' . $nom . '?', 'body' => 'The storm has passed. One tap helps us make the next alerts more accurate.']
                    : ($es ? ['title' => '❓ ¿Cayó granizo en ' . $nom . '?', 'body' => 'La tormenta ya pasó. Con un toque nos ayudás a que los próximos avisos sean más precisos.']
                           : ['title' => '❓ Caiu granizo em ' . $nom . '?', 'body' => 'A tempestade já passou. Com um toque você ajuda a deixar os próximos avisos mais precisos.']);
                $msg += ['url' => $u, 'tag' => 'cayo-' . $ep['id'], 'cayo' => ['id' => $ep['id'], 'si' => $en ? 'Yes' : ($es ? 'Sí' : 'Sim'), 'no' => $en ? 'No' : ($es ? 'No' : 'Não')]];
                $cola($msg, 6 * 3600); $s['env']['cayo'] = $s['env']['cayo-' . $ep['id']] = $ahora; $env++;
                if ($prueba) echo "prueba → $id: {$msg['title']} | {$msg['body']}\n";
                break;
            }
            if ($Q) {
                $m = $Q[0][0]; $ttl = min(array_column($Q, 1));
                if (count($Q) > 1) {   // el primero es el más importante (avisos oficiales y granizo van primero); los demás se nombran abajo
                    $otros = array_map(fn($q) => trim(preg_replace('/^\W+/u', '', $q[0]['title'] ?? '')), array_slice($Q, 1));
                    $m['body'] = rtrim($m['body'] ?? '') . "\n" . ($en ? 'Also: ' : ($es ? 'Además: ' : 'Também: ')) . implode(' · ', array_filter($otros));
                    $m['tag'] = 'junto-' . substr(sha1(implode('|', array_map(fn($q) => $q[0]['tag'] ?? '', $Q))), 0, 12);
                }
                $code = $prueba ? 201 : push_enviar($s['sub'], $m, $ttl);
                if ($prueba) echo "prueba → $id JUNTO (" . count($Q) . "): {$m['title']} | {$m['body']}\n";
                if (!($code >= 200 && $code < 300)) {
                    foreach ($antes as $kk => $vv) { if ($vv === null) unset($s[$kk]); else $s[$kk] = $vv; }
                    $env = $envAntes; $mal++;
                    if ($code === 404 || $code === 410) { $s['_borrar'] = 1; $borr++; $mal--; }
                } else { $env = $envAntes + 1; foreach ($tom as $rk) $reg[$rk]['push']++; }
            }
            foreach (($s['env'] ?? []) as $k => $t) if ($t < $ahora - 5 * 86400) unset($s['env'][$k]);
        }
        unset($s);
        foreach ($d as $id => $s) if (!empty($s['_borrar']) || ($s['t'] ?? 0) < $ahora - 120 * 86400) unset($d[$id]);
        return [$d, true];
    });
    if (!$prueba) alertas_registrar(array_filter($reg, fn($x, $k) => $x['push'] > 0 || strpos((string)$k, 'gv:') === 0, ARRAY_FILTER_USE_BOTH));
    $rs = array_filter($reg, fn($x) => $x['push'] > 0);
    echo "push: $env enviados, $mal con error, $borr suscripciones vencidas" . ($rs ? ' · alertas: ' . implode(', ', array_map(fn($x) => $x['slug'] . ' ' . $x['push'] . '/' . $x['seguidores'], $rs)) : '') . "\n";
    exit(0);
}

/* ---------- API ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($_GET['clave'])) salir(['ok' => true, 'key' => vapid()['pub']]);
    salir(['ok' => false], 400);
}
$e = entrada(); $acao = $e['acao'] ?? '';
if ($acao === 'suscribir') {
    $sub = $e['sub'] ?? null; $ep = (string)($sub['endpoint'] ?? '');
    if (!preg_match('#^https://[a-z0-9.-]+(:\d+)?/#i', $ep) || strlen($ep) > 1000 || empty($sub['keys']['p256dh']) || empty($sub['keys']['auth'])) salir(['ok' => false, 'error' => 'sub'], 400);
    $slugs = array_values(array_unique(array_filter(array_map(fn($x) => preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$x)), (array)($e['slugs'] ?? [])))));
    $slugs = array_slice($slugs, 0, 11); if (!$slugs) salir(['ok' => false, 'error' => 'slugs'], 400);
    [$em, $nv] = email_de_token($e['token'] ?? null);
    $id = sha1($ep);
    $r = con_archivo('push.json', function ($d) use ($id, $sub, $ep, $slugs, $e, $em, $nv) {
        if (!isset($d[$id]) && count($d) > 200000) return [$d, false];
        $x = $d[$id] ?? ['env' => (object)[]];
        $x['sub'] = ['endpoint' => $ep, 'keys' => ['p256dh' => (string)$sub['keys']['p256dh'], 'auth' => (string)$sub['keys']['auth']]];
        $x['slugs'] = $slugs; $x['lang'] = in_array($e['lang'] ?? '', ['es', 'en', 'fr'], true) ? $e['lang'] : 'pt'; $x['pais'] = ($e['pais'] ?? '') === 'ar' ? 'ar' : 'br';
        $x['email'] = $em; $x['nv'] = $nv; $x['t'] = time();
        $rk = (int)($e['rkm'] ?? 0); if (in_array($rk, RAYO_KMS, true)) $x['rkm'] = $rk; else unset($x['rkm']);   // solo cuenta si es Premium (se revisa al enviar)
        if (array_key_exists('nant', $e) && $e['nant'] !== null && !$e['nant']) $x['nant'] = 0; else unset($x['nant']);   // aviso la noche anterior: prendido salvo que lo apague
        if (array_key_exists('pf', $e)) { $pf = limpiar_pf($e['pf']); if ($pf) $x['pf'] = $pf; else unset($x['pf']); }   // alarmas y silencio de Ajustes
        $d[$id] = $x; return [$d, true];
    });
    salir(['ok' => (bool)$r]);
}
if ($acao === 'prueba') {   // solo el administrador: manda una notificación de prueba a sus propios dispositivos
    [$em, $nv] = email_de_token($e['token'] ?? null);
    if (!$em || $nv || $em !== 'deikdigital@gmail.com') salir(['ok' => false, 'error' => 'sesion'], 401);
    $para = strtolower(trim((string)($e['para'] ?? '')));   // el administrador puede probar en otra cuenta suya (p. ej. la de tester del iPhone)
    if ($para !== '' && filter_var($para, FILTER_VALIDATE_EMAIL)) $em = $para;
    $f = dir_privado() . '/push.json'; $d = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    $n = 0; $r = []; $tipo = [];
    foreach ($d as $s) if (($s['email'] ?? '') === $em) { $c = push_enviar($s['sub'], ['title' => '⚠️ Prueba de aviso · ' . ($s['slugs'][0] ?? ''), 'body' => 'Si ves esto con la app cerrada, las notificaciones funcionan. Con Premium te llega también por WhatsApp.', 'url' => '/app/', 'tag' => 'prueba-' . time(), 'premium' => '/app/#premium', 'accion' => 'Ver Premium'], 600); $r[] = $c; $h = parse_url($s['sub']['endpoint'], PHP_URL_HOST); $tipo[] = strpos($h, 'apple') !== false ? 'iPhone/Safari' : (strpos($h, 'mozilla') !== false ? 'Firefox' : (strpos($h, 'windows') !== false || strpos($h, 'notify') !== false ? 'Edge' : 'Chrome (Android o PC)')); if ($c >= 200 && $c < 300) $n++; }
    salir(['ok' => true, 'dispositivos' => count($r), 'enviadas' => $n, 'codigos' => $r, 'tipos' => $tipo]);
}
if ($acao === 'baja') {
    $id = sha1((string)($e['endpoint'] ?? ''));
    con_archivo('push.json', function ($d) use ($id) { unset($d[$id]); return [$d, true]; });
    salir(['ok' => true]);
}
salir(['ok' => false, 'error' => 'acao'], 400);
