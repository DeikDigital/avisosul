<?php
/* Aviso Sul — dispara la tarea de GitHub que calcula los rayos del satélite (rayos.yml).
   La tarea programada de GitHub no arranca sola de forma confiable, así que la lanza el servidor cada 10 minutos (agentes.sh).
   Necesita un permiso de GitHub que Deik carga en /admin/ (queda en datos_privados/github.json, fuera del repositorio).
   Uso desde la tarea del servidor: php api/rayos_disparo.php */
require_once __DIR__ . '/_comun.php';
const RD_REPO = 'DeikDigital/avisosul';
const RD_TAREA = 'rayos.yml';

function rd_archivo($n) { return dir_privado() . '/' . $n; }
function rd_leer($n) { $f = rd_archivo($n); return file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : []; }
function rd_guardar($n, $d) { $f = rd_archivo($n); file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); @chmod($f, 0600); }
function rd_pedir($metodo, $ruta, $tok, $cuerpo = null) {
    $ch = curl_init('https://api.github.com/repos/' . RD_REPO . $ruta);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28', 'User-Agent: avisosul-servidor', 'Content-Type: application/json']]);
    if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo));
    $r = curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$c, json_decode((string)$r, true)];
}
/* ¿El permiso sirve? Devuelve [ok, mensaje]. */
function rd_probar($tok) {
    [$c, $j] = rd_pedir('GET', '/actions/workflows/' . RD_TAREA, $tok);
    if ($c === 200) return [true, 'Permiso válido: la tarea "' . ($j['name'] ?? RD_TAREA) . '" está ' . (($j['state'] ?? '') === 'active' ? 'activa' : 'en estado ' . ($j['state'] ?? '?')) . '.'];
    if ($c === 401) return [false, 'GitHub no reconoce el permiso (vencido o mal copiado).'];
    if ($c === 403 || $c === 404) return [false, 'El permiso no tiene acceso a este repositorio o le falta "Actions: lectura y escritura".'];
    return [false, 'GitHub respondió ' . $c . '.'];
}
/* Lanza la tarea de rayos con 2 pasadas (una ahora y otra a los 5 min): con la tarea del servidor cada 10 min quedan rayos cada 5.
   Devuelve [ok, código]. */
function rd_disparar($tok) {
    [$c] = rd_pedir('POST', '/actions/workflows/' . RD_TAREA . '/dispatches', $tok, ['ref' => 'main', 'inputs' => ['pasadas' => '2']]);
    $ok = $c === 204 || $c === 200;
    $prev = rd_leer('rayos_disparo.json');
    rd_guardar('rayos_disparo.json', ['t' => time(), 'ok' => $ok, 'codigo' => $c, 'otras' => $prev['otras'] ?? []]);
    return [$ok, $c];
}
/* Las tareas programadas de GitHub casi nunca arrancan a horario (el pronóstico "cada hora" corría 2 veces por día):
   el servidor también lanza el pronóstico cada hora, la agenda cada 12 h y los avisos del SAWS cada 10 min. Devuelve texto para el registro. */
const RD_OTRAS = ['pronostico.yml' => 3300, 'agenda.yml' => 41400, 'saws.yml' => 540];   // segundos mínimos entre lanzamientos (55 min, 11,5 h y 9 min: avisos SAWS de Sudáfrica)
function rd_otras($tok) {
    $est = rd_leer('rayos_disparo.json'); $o = $est['otras'] ?? []; $txt = [];
    foreach (RD_OTRAS as $wf => $cada) {
        if (time() - (int)($o[$wf]['t'] ?? 0) < $cada) continue;
        [$c] = rd_pedir('POST', '/actions/workflows/' . $wf . '/dispatches', $tok, ['ref' => 'main']);
        $o[$wf] = ['t' => time(), 'ok' => $c === 204 || $c === 200, 'codigo' => $c];
        $txt[] = $wf . ' ' . ($o[$wf]['ok'] ? 'lanzada' : "NO lanzada ($c)");
    }
    $est = rd_leer('rayos_disparo.json'); $est['otras'] = $o; rd_guardar('rayos_disparo.json', $est);
    return implode(', ', $txt);
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $tok = (string)(rd_leer('github.json')['token'] ?? '');
    if ($tok === '') { echo "rayos: sin permiso de GitHub cargado en /admin/\n"; exit; }
    [$ok, $c] = rd_disparar($tok);
    $otras = rd_otras($tok);
    echo 'rayos: tarea de GitHub ' . ($ok ? 'lanzada' : "NO lanzada (respuesta $c)") . ($otras ? "; $otras" : '') . "\n";
    if (!$ok) exit(1);
}
