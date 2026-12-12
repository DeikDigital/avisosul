<?php
/* Aviso Sul — reenvío de mails que Brevo rechazó (11/12/2026, pedido de Deik).
   Del 10 al 11/12 Brevo rechazó los mails de contato@avisosul.com porque el dominio no estaba autenticado, pero el servidor
   los anotó como enviados. Este archivo, solo para administradores, desmarca esos envíos para que cada campaña los vuelva a
   mandar sola, con sus propias reglas (bajas, Premium, cupo de 250 por día de Brevo):
     oferta  -> mail_oferta.json   (lo manda mail_premium.php, antes que nada)
     siete   -> mail_7dias.json    (mail_7dias.php)
     premium -> mail_premium.json  (mail_premium.php, cuando no queda oferta pendiente)
   POST {acao:'ver'|'desmarcar', token, campana, emails:[…]}. 'ver' solo cuenta; 'desmarcar' cambia ok a false y anota 'reenvio'.
   No manda ningún mail. */
require __DIR__ . '/_comun.php';
require_once __DIR__ . '/_admins.php';

function rv_admin($tok) {
    $h = hash('sha256', (string)$tok);
    $em = con_archivo('cuentas.json', function ($d) use ($h) { foreach ($d as $em => $c) if (isset($c['ses'][$h])) return [$d, $em]; return [$d, null]; });
    return $em && in_array($em, ADMINS, true) ? $em : null;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(['ok' => false, 'error' => 'metodo'], 405);
$e = entrada();
if (!rv_admin($e['token'] ?? '')) salir(['ok' => false, 'error' => 'admin'], 403);
$archivos = ['oferta' => 'mail_oferta.json', 'siete' => 'mail_7dias.json', 'premium' => 'mail_premium.json'];
$camp = (string)($e['campana'] ?? '');
if (!isset($archivos[$camp])) salir(['ok' => false, 'error' => 'campana'], 400);
$ems = array_values(array_unique(array_filter(array_map(fn($x) => strtolower(trim((string)$x)), (array)($e['emails'] ?? [])), fn($x) => filter_var($x, FILTER_VALIDATE_EMAIL))));
if (!$ems || count($ems) > 1000) salir(['ok' => false, 'error' => 'emails'], 400);
$aplicar = ($e['acao'] ?? '') === 'desmarcar';

$res = con_archivo($archivos[$camp], function ($d) use ($ems, $camp, $aplicar) {
    $n = ['pedidos' => count($ems), 'marcados_ok' => 0, 'ya_pendientes' => 0, 'no_estaban' => 0, 'cambiados' => 0];
    foreach ($ems as $em) {
        $x = $camp === 'premium' ? ($d['enviados'][$em] ?? null) : ($d[$em] ?? null);
        if (!is_array($x)) { $n['no_estaban']++; continue; }
        if (empty($x['ok'])) { $n['ya_pendientes']++; continue; }
        $n['marcados_ok']++;
        if (!$aplicar) continue;
        $x['ok'] = false; $x['reenvio'] = time();
        if ($camp === 'premium') $d['enviados'][$em] = $x; else $d[$em] = $x;
        $n['cambiados']++;
    }
    return [$d, $n];
});
salir(['ok' => true, 'campana' => $camp, 'aplicado' => $aplicar] + $res);
