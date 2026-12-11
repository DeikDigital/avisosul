<?php
/* Aviso Sul / Alerta Sur — oferta de Premium por WhatsApp al terminar un seguimiento (pedido de Deik, 11/12/2026).
   Cuando un seguimiento "Contame cada 20 min" termina porque la tormenta se alejó, wa_seguir.php llama a rmwa_ofrecer():
   un mensaje más, dentro de la ventana de 24 h que abrió la persona al tocar el botón (mensaje de servicio: no se cobra).
   Solo a números que tienen una cuenta que no es Premium y no se dio de baja de los mails; una vez cada 120 días por número.
   El link pasa por el contador de clics (campaña rm_wa_es / rm_wa_pt, se ve en /admin/remarketing/).
   ARRANCA APAGADO: se prende desde /admin/remarketing/ (datos_privados/remarketing_cfg.json, clave wa_activa).
   Web (POST, solo administradores): {token, acao:'estado'|'activar', activa}
   Registro: datos_privados/remarketing_wa.json {n:{hash del número: t}, enviados} (no guarda el número). */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/_admins.php';

const RMWA_ESPERA = 120 * 86400;   // una oferta por número por temporada

function rmwa_cfg() { $f = dir_privado() . '/remarketing_cfg.json'; return file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
function rmwa_activa() { return (rmwa_cfg()['wa_activa'] ?? false) === true; }
function rmwa_ult8($t) { return substr(preg_replace('/\D/', '', (string)$t), -8); }
/* Email de la cuenta que se anotó a WhatsApp con ese número (null si no hay). */
function rmwa_email_de($tel) {
    $u = rmwa_ult8($tel); if (strlen($u) < 8) return null;
    $ins = json_decode(@file_get_contents(dir_privado() . '/whatsapp_inscritos.json') ?: '{}', true) ?: [];
    foreach ($ins as $t => $x) if (rmwa_ult8($t) === $u && !empty($x['email'])) return strtolower((string)$x['email']);
    return null;
}
function rmwa_premium($em) {
    $p = json_decode(@file_get_contents(dir_privado() . '/premium.json') ?: '{}', true) ?: [];
    return isset($p[$em]) && (int)($p[$em]['hasta'] ?? 0) > time();
}
function rmwa_baja($em) { $b = json_decode(@file_get_contents(dir_privado() . '/bienvenida.json') ?: '{}', true) ?: []; return !empty($b['cuentas'][$em]['baja']); }
/* Link al Premium que pasa por el contador de clics de los mails (api/m.php). */
function rmwa_link($camp, $em) {
    $u = 'https://avisosul.com/app/?utm_source=whatsapp&utm_medium=wa&utm_campaign=' . $camp . '#premium';
    if (!function_exists('ms_cod')) return $u;
    $k = ms_cod($em); $b = rtrim(strtr(base64_encode($u), '+/', '-_'), '=');
    return "https://avisosul.com/api/m.php?c=$camp&k=$k&u=$b&s=" . ms_firma($camp, $k, $u);
}
function rmwa_texto($es, $lugar, $link) {
    if ($es) return "Si querés que los avisos te lleguen así para más lugares, con Alerta Sur Premium te llegan por WhatsApp para hasta 10: tu casa, la de tu familia, el campo o el trabajo.\n\nVer Premium: $link\n\nSi no te interesa, no hace falta que respondas.";
    return "Se quiser receber os avisos assim para mais lugares, com o Aviso Sul Premium eles chegam no WhatsApp para até 10: sua casa, a da sua família, o sítio ou o trabalho.\n\nVer o Premium: $link\n\nSe não tiver interesse, não precisa responder.";
}
/* La llama wa_seguir.php cuando la tormenta se alejó. Devuelve true si mandó la oferta. */
function rmwa_ofrecer($cfg, $tel, $lugar, $es) {
    if (!rmwa_activa() || !function_exists('ws_texto')) return false;
    $em = rmwa_email_de($tel); if ($em === null || rmwa_premium($em) || rmwa_baja($em)) return false;
    $h = hash('sha256', rmwa_ult8($tel));
    $ya = con_archivo('remarketing_wa.json', function ($d) use ($h) {
        if ((int)($d['n'][$h] ?? 0) > time() - RMWA_ESPERA) return [$d, true];
        $d['n'][$h] = time(); $d['enviados'] = (int)($d['enviados'] ?? 0) + 1; return [$d, false];
    });
    if ($ya) return false;
    $camp = $es ? 'rm_wa_es' : 'rm_wa_pt';
    [$cod] = ws_texto($cfg, $tel, rmwa_texto($es, $lugar, rmwa_link($camp, $em)));
    if ($cod >= 200 && $cod < 300 && function_exists('ms_enviado')) ms_enviado($camp);
    return true;
}

/* ---------- web (solo administradores) ---------- */
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(['ok' => false], 405);
    $e = entrada(); $h = hash('sha256', (string)($e['token'] ?? ''));
    $adm = con_archivo('cuentas.json', function ($d) use ($h) { foreach ($d as $em => $c) if (isset($c['ses'][$h])) return [$d, $em]; return [$d, null]; });
    if (!$adm || !in_array($adm, ADMINS, true)) salir(['ok' => false, 'error' => 'no_admin'], 403);
    if (($e['acao'] ?? '') === 'activar') {
        $c = rmwa_cfg(); $c['wa_activa'] = !empty($e['activa']);
        $f = dir_privado() . '/remarketing_cfg.json'; file_put_contents($f, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); @chmod($f, 0600);
    }
    $r = json_decode(@file_get_contents(dir_privado() . '/remarketing_wa.json') ?: '{}', true) ?: [];
    salir(['ok' => true, 'activa' => rmwa_activa(), 'enviados' => (int)($r['enviados'] ?? 0),
           'ejemplo_es' => rmwa_texto(true, '', '(link)'), 'ejemplo_pt' => rmwa_texto(false, '', '(link)')]);
}
