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
/* Lanza la tarea. Devuelve [ok, código]. */
function rd_disparar($tok) {
    [$c] = rd_pedir('POST', '/actions/workflows/' . RD_TAREA . '/dispatches', $tok, ['ref' => 'main']);
    $ok = $c === 204 || $c === 200;
    rd_guardar('rayos_disparo.json', ['t' => time(), 'ok' => $ok, 'codigo' => $c]);
    return [$ok, $c];
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $tok = (string)(rd_leer('github.json')['token'] ?? '');
    if ($tok === '') { echo "rayos: sin permiso de GitHub cargado en /admin/\n"; exit; }
    [$ok, $c] = rd_disparar($tok);
    echo 'rayos: tarea de GitHub ' . ($ok ? 'lanzada' : "NO lanzada (respuesta $c)") . "\n";
}
