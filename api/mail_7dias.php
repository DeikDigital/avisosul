<?php
/* Aviso Sul — mail único "7 dias de Premium grátis" a las cuentas de Brasil (aprobado por Deik el 9/12/2026).
   Se usa desde admin.php (acao 'mail_7dias'): {enviar:false} cuenta y muestra el texto; {enviar:true,max:N} manda una tanda.
   Solo cuentas de Brasil que no son Premium y no se dieron de baja de los mails. Cada email recibe uno solo
   (registro en datos_privados/mail_7dias.json). Lleva el mismo link de baja que la bienvenida. */
defined('BV_LIB') || define('BV_LIB', 1);
require_once __DIR__ . '/bienvenida.php';

function m7_texto($em) {
    $p = precios_para('');
    $men = $p['br']['mensal']['fprecio'] ?? 'R$ 14,90'; $anu = $p['br']['anual']['fprecio'] ?? 'R$ 89,90'; $mes = $p['br']['anual']['fmes'] ?? '';
    $c = bv_campana('br'); $of = $c ? " ({$c['nombre']}, {$c['desc']}% off até " . bv_fecha($c['hasta']) . ')' : '';
    return ['7 dias de Premium grátis no Aviso Sul',
"Olá,
Você criou sua conta no Aviso Sul. Com o Premium, o aviso de temporal chega no seu WhatsApp, mesmo com o app fechado. Assim você e a sua família ficam tranquilos.
Agora dá para testar o Premium por 7 dias sem pagar nada:
• O aviso de temporal, granizo e vento forte chega no seu WhatsApp, mesmo com o app fechado.
• Avisos de outros lugares: a casa dos seus pais, onde seus filhos estudam, uma viagem.
• Compartilhe o alerta com a família no WhatsApp em 1 toque.
É com cartão de crédito: se não gostar, cancele antes do 8º dia e não paga nada. Depois fica $men por mês ou $anu por ano" . ($mes ? " ($mes por mês)" : '') . "$of.
Testar agora: https://avisosul.com/app/#premium
Prefere pagar já, sem teste? Na mesma tela dá para pagar com Pix.
Equipe Aviso Sul

—
Aviso Sul · avisosul.com
Você recebe este e-mail porque criou uma conta. Para não receber mais: " . bv_link_baja($em)];
}

/* Emails de Brasil que todavía pueden recibirlo. */
function m7_destinos() {
    $dir = dir_privado();
    $cu = json_decode(@file_get_contents("$dir/cuentas.json") ?: '{}', true) ?: [];
    $todas = [];
    foreach ($cu as $em => $c) $todas[strtolower($em)] = (array)($c['ajustes'] ?? []);
    foreach ((json_decode(@file_get_contents("$dir/cuentas_nv.json") ?: '{}', true) ?: []) as $x) {
        $em = strtolower((string)($x['email'] ?? '')); if ($em === '') continue;
        $aj = (array)($x['ajustes'] ?? []);
        if (!isset($todas[$em]) || (empty($todas[$em]['c']) && !empty($aj['c']))) $todas[$em] = $aj;
    }
    $bv = json_decode(@file_get_contents("$dir/bienvenida.json") ?: '{}', true) ?: [];
    $ya = json_decode(@file_get_contents("$dir/mail_7dias.json") ?: '{}', true) ?: [];
    $out = [];
    foreach ($todas as $em => $aj) {
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || preg_match('/@(exemplo|example)\.|@avisosul\.com$/', $em)) continue;
        if (bv_pais($aj) !== 'br' || bv_premium($em) || !empty($bv['cuentas'][$em]['baja']) || !empty($ya[$em]['ok'])) continue;   // los fallidos se reintentan
        $out[] = $em;
    }
    sort($out);
    return [$out, count(array_filter($ya, function ($x) { return !empty($x['ok']); }))];
}

function m7_correr($enviar, $max) {
    [$dest, $ya] = m7_destinos();
    if (!$enviar) { [$as, $tx] = m7_texto('ejemplo@correo.com'); return ['ok' => true, 'pendientes' => count($dest), 'enviados_antes' => $ya, 'asunto' => $as, 'texto' => $tx]; }
    $max = max(1, min(40, (int)$max)); $ok = 0; $fallo = 0;
    foreach (array_slice($dest, 0, $max) as $em) {
        if (!mail_masivo_ok()) break;   // sin cupo del buzón: sigue en la próxima vuelta
        $ya2 = json_decode(@file_get_contents(dir_privado() . '/mail_7dias.json') ?: '{}', true) ?: []; if (!empty($ya2[$em]['ok'])) continue;   // otra tanda ya lo mandó
        [$as, $tx] = m7_texto($em);
        $r = (bool)enviar_mail($em, $as, $tx, 'Aviso Sul');
        con_archivo('mail_7dias.json', function ($d) use ($em, $r) { $d[$em] = ['t' => time(), 'ok' => $r]; return [$d, true]; });
        $r ? $ok++ : $fallo++;
        if ($fallo >= 3 && !$ok) break;   // el servidor de correo corta por límite: parar y reintentar más tarde
    }
    return ['ok' => true, 'enviados' => $ok, 'fallidos' => $fallo, 'pendientes' => count($dest) - $ok, 'enviados_antes' => $ya + $ok];
}

/* CLI (agentes.sh, cada 10 min): manda de a 4 para no pasar el límite por hora del correo; cuando no quedan, no hace nada. */
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    [$dest] = m7_destinos(); if (!$dest) { echo "mail_7dias: terminado\n"; exit; }
    if (!mail_masivo_ok()) { $q = mail_cupo(); echo "mail_7dias: esperando cupo del buzón ({$q['usados']} de {$q['limite']} en 24 h; reserva {$q['reserva']} para códigos y bienvenida)\n"; exit; }
    $r = m7_correr(true, 4); echo "mail_7dias: {$r['enviados']} ok, {$r['fallidos']} fallo, {$r['pendientes']} pendientes\n";
    if (!$r['enviados'] && $r['fallidos'] && $r['pendientes'] > 0) exit(3);   // correo trabado: el control de la tarea lo marca en rojo
}
