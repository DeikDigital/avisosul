<?php
/* Aviso Sul — uso de la app (13/12/2026): días activos por usuario, por dónde entra y qué funciones usa. Lo manda assets/medir.js.
   POST {"k":"abrir","ab":push|mail|wa|meta|google|buscador|otro|app|directo, "id", "em", "pais", "c", "pr", "o":{src,camp,ad,pag}}
   POST {"k":"f","f":"nimbus"|"premium_ver"|…, …lo mismo}   ("abrir" lleva también "v": mini|clasica desde el 14/12)
   Con cuenta (em) se guarda bajo un hash del email (no el email); sin cuenta, bajo el id al azar del dispositivo.
   Cuando un dispositivo sin cuenta crea la cuenta, su historia se pasa a la cuenta.
   Registro: datos_privados/uso.json  {inicio, poda, u:{clave:{p,d[],pa,c,pr,o,ab{},f{}}}, dia:{fecha:{dau{pais:{c,a}}, ab{fuente:{pais:n}}, f{func:{pais:n}}}}
   El informe lo arma api/_uso.php (acción "uso" de /admin/). */
require_once __DIR__ . '/_comun.php';
const USO_AB = ['push', 'mail', 'wa', 'meta', 'google', 'buscador', 'otro', 'app', 'directo'];
function uso_dia_n($t = null) { return intdiv(($t ?? time()) - 10800, 86400); }   // día en hora de Argentina (UTC-3, sin horario de verano)
function uso_clave_email($em) { return 'e' . substr(hash('sha256', strtolower(trim((string)$em))), 0, 16); }
function uso_txt($v, $n = 40) { return mb_substr(preg_replace('/[^\p{L}\p{N} ._\/|:+-]/u', '', (string)$v), 0, $n); }

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'uso.php') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(['ok' => false], 405);
    $e = entrada(); $k = (string)($e['k'] ?? '');
    if (!in_array($k, ['abrir', 'f'], true)) salir(['ok' => false], 400);
    $ab = in_array($e['ab'] ?? '', USO_AB, true) ? $e['ab'] : 'directo';
    $f = strtolower((string)($e['f'] ?? '')); if ($k === 'f' && !preg_match('/^[a-z0-9_]{2,24}$/', $f)) salir(['ok' => false], 400);
    $em = strtolower(trim((string)($e['em'] ?? ''))); $em = filter_var($em, FILTER_VALIDATE_EMAIL) ? $em : '';
    $id = (string)($e['id'] ?? ''); $id = preg_match('/^[a-z0-9]{8,24}$/', $id) ? $id : '';
    if (!$em && !$id) salir(['ok' => false], 400);
    $pa = strtolower((string)($e['pais'] ?? '')); if (!preg_match('/^[a-z]{2}$/', $pa)) $pa = 'br';
    $c = strtolower((string)($e['c'] ?? '')); if (!preg_match('/^[a-z]{2,30}$/', $c)) $c = '';
    $pr = !empty($e['pr']) ? 1 : 0;
    $o = null; if (is_array($e['o'] ?? null)) { $o = []; foreach (['src', 'camp', 'ad', 'pag'] as $x) { $v = uso_txt($e['o'][$x] ?? '', 60); if ($v !== '') $o[$x] = $v; } $o = $o ?: null; }
    $hoy = uso_dia_n(); $fecha = gmdate('Y-m-d', $hoy * 86400);
    $clave = $em ? uso_clave_email($em) : 'd' . $id; $dev = $id ? 'd' . $id : '';
    con_archivo('uso.json', function ($d) use ($e, $k, $ab, $f, $clave, $dev, $pa, $c, $pr, $o, $hoy, $fecha) {
        if (empty($d['inicio'])) $d['inicio'] = $hoy;
        $d['u'] = $d['u'] ?? [];
        $u = $d['u'][$clave] ?? ['p' => $hoy, 'd' => []];
        // el dispositivo creó la cuenta: su historia pasa a la cuenta
        if ($dev && $dev !== $clave && isset($d['u'][$dev])) {
            $x = $d['u'][$dev]; unset($d['u'][$dev]);
            if (end($x['d']) === $hoy) { $f0 = gmdate('Y-m-d', $hoy * 86400); $pa0 = $x['pa'] ?? 'br'; if (!empty($d['dia'][$f0]['dau'][$pa0]['a'])) { $d['dia'][$f0]['dau'][$pa0]['a']--; if (end($u['d']) !== $hoy) $d['dia'][$f0]['dau'][$pa0]['c'] = ($d['dia'][$f0]['dau'][$pa0]['c'] ?? 0) + 1; } }   // hoy pasa de 'sin cuenta' a 'con cuenta'
            $u['p'] = min($u['p'], (int)($x['p'] ?? $hoy));
            $u['d'] = array_values(array_unique(array_merge($u['d'], (array)($x['d'] ?? [])))); sort($u['d']);
            foreach ((array)($x['ab'] ?? []) as $a => $n) $u['ab'][$a] = ($u['ab'][$a] ?? 0) + (int)$n;
            foreach ((array)($x['f'] ?? []) as $fn => $v) { $y = $u['f'][$fn] ?? null; $u['f'][$fn] = $y ? [min($y[0], $v[0]), max($y[1], $v[1]), $y[2] + $v[2]] : $v; }
            if (empty($u['o']) && !empty($x['o'])) $u['o'] = $x['o'];
        }
        $nuevo_dia = end($u['d']) !== $hoy;
        if ($nuevo_dia) { $u['d'][] = $hoy; if (count($u['d']) > 120) $u['d'] = array_slice($u['d'], -120); }
        $u['pa'] = $pa; if ($c) $u['c'] = $c; $u['pr'] = $pr; if ($o && empty($u['o'])) $u['o'] = $o;
        $dd = &$d['dia'][$fecha];
        if ($nuevo_dia) { $t = $clave[0] === 'e' ? 'c' : 'a'; $dd['dau'][$pa][$t] = ($dd['dau'][$pa][$t] ?? 0) + 1; }
        if ($k === 'abrir') {
            $u['ab'][$ab] = ($u['ab'][$ab] ?? 0) + 1;
            $dd['ab'][$ab][$pa] = ($dd['ab'][$ab][$pa] ?? 0) + 1;
            $v = in_array($e['v'] ?? '', ['mini', 'clasica'], true) ? $e['v'] : null;   // 14/12: vista con la que abrió
            if ($v) $dd['v'][$v][$pa] = ($dd['v'][$v][$pa] ?? 0) + 1;
        } else {
            $y = $u['f'][$f] ?? null;
            if (!$y && count($u['f'] ?? []) >= 40) { unset($dd); $d['u'][$clave] = $u; return [$d, true]; }
            if (!$y || $y[1] !== $hoy) {
                $u['f'][$f] = $y ? [$y[0], $hoy, $y[2] + 1] : [$hoy, $hoy, 1];   // [primer día, último día, días usada]
                $dd['f'][$f][$pa] = ($dd['f'][$f][$pa] ?? 0) + 1;
            }
        }
        unset($dd);
        $d['u'][$clave] = $u;
        // una vez por día: se olvidan los dispositivos sin cuenta que no volvieron en 45 días y los días de más de 120
        if (($d['poda'] ?? 0) !== $hoy) {
            $d['poda'] = $hoy;
            foreach ($d['u'] as $kk => $x) if ($kk[0] === 'd' && (int)end($x['d']) < $hoy - 45) unset($d['u'][$kk]);
            ksort($d['dia']); if (count($d['dia']) > 120) $d['dia'] = array_slice($d['dia'], -120, null, true);
        }
        return [$d, true];
    });
    salir(['ok' => true]);
}
