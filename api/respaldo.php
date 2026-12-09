<?php
/* Aviso Sul — copia de seguridad diaria de los datos privados (cuentas, Premium, pagos, WhatsApp, ajustes).
   Arma un .zip con los .json/.txt de datos_privados en domains/avisosul.com/respaldos (fuera de public_html, no se ve desde la web)
   y guarda los últimos 14 días. Desde /admin/ se puede bajar la última copia para guardarla en otro lado.
   Uso: php api/respaldo.php          (agentes.sh: hace la copia solo si la última tiene más de 20 h)
        php api/respaldo.php forzar */
require_once __DIR__ . '/_comun.php';

const RS_DIAS = 14;
function rs_dir() { $d = dirname(dir_privado()) . '/respaldos'; if (getenv('AVISOSUL_RESPALDOS')) $d = getenv('AVISOSUL_RESPALDOS'); if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
function rs_lista() {
    $l = [];
    foreach (glob(rs_dir() . '/respaldo-*.zip') ?: [] as $f) $l[] = ['archivo' => basename($f), 't' => filemtime($f), 'bytes' => filesize($f)];
    usort($l, function ($a, $b) { return $b['t'] <=> $a['t']; });
    return $l;
}
/* Hace la copia. Devuelve [ok, mensaje]. */
function rs_hacer() {
    if (!class_exists('ZipArchive')) return [false, 'el servidor no tiene ZipArchive'];
    $src = dir_privado(); $dst = rs_dir() . '/respaldo-' . gmdate('Y-m-d-Hi') . '.zip'; $tmp = $dst . '.tmp';
    $z = new ZipArchive(); if ($z->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return [false, 'no se pudo crear el zip'];
    $n = 0;
    foreach (scandir($src) ?: [] as $f) {
        if (!preg_match('/\.(json|txt)$/', $f) || !is_file("$src/$f")) continue;
        $h = @fopen("$src/$f", 'r'); if (!$h) continue;
        flock($h, LOCK_SH); $txt = stream_get_contents($h); flock($h, LOCK_UN); fclose($h);   // lectura con bloqueo: no copia un archivo a medio escribir
        $z->addFromString($f, $txt); $n++;
    }
    if (!$z->close() || !$n) { @unlink($tmp); return [false, 'zip vacío o con error']; }
    rename($tmp, $dst); @chmod($dst, 0600);
    $l = rs_lista(); foreach (array_slice($l, RS_DIAS) as $x) @unlink(rs_dir() . '/' . $x['archivo']);
    return [true, "$n archivos, " . round(filesize($dst) / 1024) . ' KB'];
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $l = rs_lista();
    if (($argv[1] ?? '') !== 'forzar' && $l && $l[0]['t'] > time() - 20 * 3600) { echo "respaldo: al día (" . gmdate('d/m H:i', $l[0]['t']) . " UTC)\n"; exit(0); }
    [$ok, $m] = rs_hacer();
    echo 'respaldo: ' . ($ok ? 'hecho, ' : 'FALLÓ: ') . $m . "\n";
    exit($ok ? 0 : 1);
}
