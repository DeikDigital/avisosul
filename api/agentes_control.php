<?php
/* Aviso Sul — control de la tarea del servidor (agentes.sh, cada 10 min).
   agentes.sh anota cada paso en datos_privados/agentes.log (hora, paso, código de salida, segundos).
   Este script (al final de cada vuelta) arma el resumen en agentes_estado.json y, si un paso lleva demasiado
   sin terminar bien, manda un mail a los administradores (como mucho uno cada 3 h; otro cuando se arregla).
   Uso: php api/agentes_control.php        (desde agentes.sh)
   Desde admin.php: ag_resumen() para mostrar el estado. */
require_once __DIR__ . '/_comun.php';
require_once __DIR__ . '/_admins.php';

/* Minutos sin una vuelta buena para avisar, por paso. Lo que no está acá usa 40. */
const AG_LIMITE = ['estaciones' => 90, 'respaldo' => 1600, 'inumet' => 360, 'dmh' => 360, 'saws' => 360, 'nws' => 360, 'eccc' => 360, 'meteoalarm' => 360];   // sitios de otros países: se caen seguido, avisa a las 6 h
const AG_NOMBRE = ['inmet' => 'Avisos INMET (Brasil)', 'smn' => 'Alertas SMN (Argentina)', 'nws' => 'NWS (EE.UU.)', 'eccc' => 'ECCC (Canadá)',
    'inumet' => 'INUMET (Uruguay)', 'dmh' => 'DMH (Paraguay)', 'saws' => 'SAWS (Sudáfrica)', 'meteoalarm' => 'MeteoAlarm (Reino Unido e Irlanda)', 'tiempo' => 'Tiempo por ciudad', 'whatsapp' => 'WhatsApp a Premium', 'push' => 'Notificaciones push',
    'anuncios' => 'Campañas de Meta automáticas', 'historial' => 'Historial', 'bienvenida' => 'Mails de bienvenida', 'disparo' => 'Lanzar rayos y pronóstico (GitHub)',
    'estaciones' => 'Estaciones', 'respaldo' => 'Copia de seguridad',
    'mail7dias' => 'Mails de prueba 7 días (correo trabado si falla)', 'mailprem' => 'Mails de Premium y ofertas (correo trabado si falla)', 'abandono' => 'Mail a pagos sin terminar (tormenta próxima)'];

function ag_leer_log() {
    $f = dir_privado() . '/agentes.log'; if (!file_exists($f)) return [];
    $l = [];
    foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $r) {
        $p = explode("\t", $r); if (count($p) < 4) continue;
        $l[] = ['t' => (int)$p[0], 'n' => $p[1], 'c' => (int)$p[2], 's' => (int)$p[3]];
    }
    return $l;
}
/* Recorta el registro a los últimos 3 días para que no crezca sin fin. */
function ag_recortar($l) {
    $f = dir_privado() . '/agentes.log'; $lim = time() - 3 * 86400;
    $k = array_values(array_filter($l, function ($x) use ($lim) { return $x['t'] >= $lim; }));
    if (count($k) === count($l)) return;
    $h = fopen($f, 'c+'); if (!$h) return; flock($h, LOCK_EX);
    $txt = ''; foreach ($k as $x) $txt .= "{$x['t']}\t{$x['n']}\t{$x['c']}\t{$x['s']}\n";
    ftruncate($h, 0); rewind($h); fwrite($h, $txt); fflush($h); flock($h, LOCK_UN); fclose($h);
}
/* Por paso: última corrida, último éxito, código, duración, y si está en falla. */
function ag_resumen($l = null) {
    $l = $l ?? ag_leer_log(); $p = [];
    foreach ($l as $x) {
        if ($x['n'] === '_solapada') continue;
        $q = $p[$x['n']] ?? ['n' => $x['n'], 'ultimo' => 0, 'ok' => 0, 'cod' => null, 'seg' => 0, 'vueltas' => 0, 'fallas' => 0];
        $q['ultimo'] = $x['t']; $q['cod'] = $x['c']; $q['seg'] = $x['s']; $q['vueltas']++;
        if ($x['c'] === 0) $q['ok'] = $x['t']; else $q['fallas']++;
        $p[$x['n']] = $q;
    }
    $ahora = time(); $vuelta = $l ? max(array_column($l, 't')) : 0;
    foreach ($p as $n => $q) {
        $lim = (AG_LIMITE[$n] ?? 40) * 60;
        $p[$n]['nombre'] = AG_NOMBRE[$n] ?? $n;
        $p[$n]['mal'] = $q['ok'] ? $ahora - $q['ok'] > $lim : $q['vueltas'] >= 3;   // sin ningún éxito en el registro: avisa recién a la 3.ª vuelta mala
    }
    $sol = count(array_filter($l, function ($x) use ($ahora) { return $x['n'] === '_solapada' && $x['t'] > $ahora - 86400; }));
    return ['ultima_vuelta' => $vuelta, 'parada' => $vuelta && $ahora - $vuelta > 30 * 60, 'pasos' => array_values($p), 'solapadas_24h' => $sol];
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $l = ag_leer_log(); ag_recortar($l);
    $r = ag_resumen($l);
    $mal = array_values(array_filter($r['pasos'], function ($q) { return $q['mal']; }));
    wa_revisar_meta(); $wc = wa_caido();   // Meta acepta el envío y después no lo entrega: el paso "whatsapp" termina bien igual
    $est = con_archivo('agentes_estado.json', function ($d) use ($r, $mal, $wc) {
        $antes = $d['aviso'] ?? ['t' => 0, 'mal' => []];
        $nombres = array_map(function ($q) { return $q['n']; }, $mal); if ($wc) $nombres[] = 'whatsapp_meta'; sort($nombres);
        $mandar = null;
        if ($nombres && ($nombres !== ($antes['mal'] ?? []) || time() - (int)$antes['t'] > ($mal ? 3 : 24) * 3600)) $mandar = 'falla';
        elseif (!$nombres && !empty($antes['mal'])) $mandar = 'arreglado';
        $d = ['t' => time(), 'resumen' => $r, 'aviso' => $mandar ? ['t' => time(), 'mal' => $nombres, 'tipo' => $mandar] : $antes];
        return [$d, $mandar];
    });
    if ($est) {
        if ($est === 'falla') {
            $wt = $wc ? "WhatsApp a Premium: Meta no está entregando los mensajes desde el " . gmdate('d/m H:i', $wc['desde'] - 3 * 3600) . " (hora AR). Error {$wc['codigo']}: {$wc['msg']}\n"
                . ($wc['codigo'] === 131042 ? "Hay un pago pendiente en la cuenta de WhatsApp Business. Se paga en https://business.facebook.com/billing_hub/accounts → Aviso Sul → Pagar ahora.\n" : '')
                . "Mientras tanto, esas personas reciben las alertas de granizo por mail. Se vuelve a probar solo.\n\n" : '';
            $txt = !$mal ? "Hola, Deik:\n\n" . $wt : "Hola, Deik:\n\n" . $wt . "En la tarea del servidor de Aviso Sul (cada 10 minutos) hay pasos que no terminan bien hace rato:\n\n";
            foreach ($mal as $q) $txt .= '- ' . $q['nombre'] . ': última vez bien ' . ($q['ok'] ? gmdate('d/m H:i', $q['ok'] - 3 * 3600) . ' (hora AR)' : 'nunca') . ', último código ' . $q['cod'] . "\n";
            if ($mal) $txt .= "\nEl detalle está en avisosul.com/admin/ → Tareas del servidor. Te aviso de nuevo en 3 horas si sigue igual, y cuando se arregle.\n";
            $as = $wc ? 'Aviso Sul: los WhatsApp a Premium no están llegando' : 'Aviso Sul: ' . count($mal) . ' tarea' . (count($mal) > 1 ? 's' : '') . ' del servidor con problemas';
        } else { $txt = "Hola, Deik:\n\nLas tareas del servidor de Aviso Sul volvieron a funcionar bien.\n"; $as = 'Aviso Sul: tareas del servidor funcionando de nuevo'; }
        foreach (ADMINS as $a) enviar_mail($a, $as, $txt);
        echo "control: mail '$est' enviado\n";
    }
    if ($wc) echo "control: WHATSAPP NO ENTREGA (Meta {$wc['codigo']}: {$wc['msg']})\n";
    echo 'control: ' . count($r['pasos']) . ' pasos, ' . count($mal) . " con problemas\n";
}
