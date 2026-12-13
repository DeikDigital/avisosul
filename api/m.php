<?php
/* Aviso Sul — contador de mails masivos (10/12/2026).
   GET ?o=<campaña>&k=<código>                 -> apertura: anota y devuelve un GIF transparente de 1x1.
   GET ?c=<campaña>&k=<código>&u=<url b64>&s=<firma> -> clic: anota y redirige a la url (solo avisosul.com / hailahead.com, firmada).
   El código es una firma del email (ms_cod), no el email. Registro: datos_privados/mail_stats.json. */
require __DIR__ . '/_comun.php';
$camp = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($_GET['o'] ?? $_GET['c'] ?? '')));
$k = strtolower((string)($_GET['k'] ?? ''));
$valido = $camp !== '' && strlen($camp) <= 40 && preg_match('/^[a-f0-9]{12}$/', $k);
function ms_anotar($camp, $tipo, $k) {
    con_archivo('mail_stats.json', function ($d) use ($camp, $tipo, $k) {
        $ahora = time();
        if (isset($d[$camp][$tipo][$k])) $d[$camp][$tipo][$k][1]++;
        else $d[$camp][$tipo][$k] = [$ahora, 1];
        return [$d, true];
    });
}
if (isset($_GET['o'])) {
    if ($valido) ms_anotar($camp, 'o', $k);
    header('Content-Type: image/gif');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}
$destino = 'https://avisosul.com/app/';
$b = (string)($_GET['u'] ?? '');
$u = base64_decode(strtr($b, '-_', '+/') . str_repeat('=', (4 - strlen($b) % 4) % 4), true);
if ($valido && is_string($u) && hash_equals(ms_firma($camp, $k, $u), (string)($_GET['s'] ?? ''))) {
    $p = parse_url($u);
    $host = strtolower($p['host'] ?? '');
    if (($p['scheme'] ?? '') === 'https' && in_array($host, ['avisosul.com', 'www.avisosul.com', 'hailahead.com', 'www.hailahead.com'], true)) {
        // marca la apertura desde el mail (api/uso.php la cuenta), antes del #
        $destino = preg_replace_callback('/^([^#]*)(#.*)?$/s', fn($m) => $m[1] . (strpos($m[1], '?') !== false ? '&' : '?') . 'ab=mail' . ($m[2] ?? ''), $u);
        ms_anotar($camp, 'c', $k);
    }
}
header('Cache-Control: no-store');
header('Location: ' . $destino, true, 302);
exit;
