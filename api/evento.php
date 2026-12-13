<?php
/* Aviso Sul — embudo propio (sin cookies ni datos personales): cuenta por día y país cuántos dispositivos llegan a cada paso.
   POST {"e": visita|registro|premium_ver|pago_inicio|compra|push_ok, "pais": código de 2 letras (ar, br, py, uy, us…)}   (la app manda cada paso una vez por día por dispositivo)
   GET  ?conf=1  -> {"pixel": ID del Píxel de Meta o null}   (público) */
require __DIR__ . '/_comun.php';
const PASOS = ['visita', 'registro', 'premium_ver', 'pago_inicio', 'compra', 'push_ok', 'visita_a', 'visita_b', 'registro_a', 'registro_b', 'cta_no', 'pago_clic', 'pago_codigo', 'nfb_ver', 'nfb_ok', 'pago_volvio'];   // _a/_b: prueba A/B del registro (1/12/2026)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $f = dir_privado() . '/meta.json'; $m = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    header('Cache-Control: public, max-age=300');
    salir(['ok' => true, 'pixel' => $m['pixel'] ?? null]);
}
$e = entrada(); $ev = (string)($e['e'] ?? ''); $pa = strtolower((string)($e['pais'] ?? '')); if (!preg_match('/^[a-z]{2}$/', $pa)) $pa = 'br';   // ar, br, py, uy, us, au…
$VV = ['vv_abrir', 'vv_clasica', 'vv_pm_banner', 'vv_pm_gps', 'vv_pm_buscar', 'vv_pm_wa', 'vv_pm_wa_chat', 'vv_pm_nimbus', 'vv_modo_gps', 'vv_modo_buscar', 'vv_wa', 'vv_wa_agendar', 'vv_lugar', 'vv_pron', 'vv_solo', 'vv_comp', 'vv_comp_foto', 'vv_comp_video', 'vv_comp_ok', 'vv_wa_ok', 'vv_rep', 'vv_rep_granizo', 'vv_rep_chuva', 'vv_rep_alagamento', 'vv_auto', 'vv_dia', 'vv_muestra', 'vv_pm_muestra', 'vv_pm_ir', 'vv_pm_mapa', 'vv_intro', 'vv_intro_ok'];   // vista en vivo (13/12/2026)
if (!in_array($ev, PASOS, true) && !in_array($ev, $VV, true)) salir(['ok' => false], 400);
$dia = (new DateTime('now', new DateTimeZone('America/Argentina/Cordoba')))->format('Y-m-d');
con_archivo('embudo.json', function ($d) use ($dia, $ev, $pa) {
    $d[$dia][$ev][$pa] = ($d[$dia][$ev][$pa] ?? 0) + 1;
    if (count($d) > 120) { ksort($d); $d = array_slice($d, -120, null, true); }
    return [$d, true];
});
salir(['ok' => true]);
