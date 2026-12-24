<?php
/* Aviso Sul — embudo propio (sin cookies ni datos personales): cuenta por día y país cuántos dispositivos llegan a cada paso.
   POST {"e": visita|registro|premium_ver|pago_inicio|compra|push_ok, "pais": código de 2 letras (ar, br, py, uy, us…)}   (la app manda cada paso una vez por día por dispositivo)
   GET  ?conf=1  -> {"pixel": ID del Píxel de Meta o null}   (público) */
require __DIR__ . '/_comun.php';
const PASOS = ['visita', 'registro', 'premium_ver', 'pago_inicio', 'compra', 'push_ok', 'visita_a', 'visita_b', 'registro_a', 'registro_b', 'cta_no', 'pago_clic', 'pago_codigo', 'nfb_ver', 'nfb_ok', 'pago_volvio', 'vv_visita_comp', 'vv_cayo_si', 'vv_cayo_no', 'vv_reg_ver', 'vv_registro', 'vv_registro_comp', 'vv_instalar', 'vv_techo_marca', 'vv_buscar_mundo', 'vv_luna_on', 'vv_capas', 'vv_abrir', 'vv_clasica', 'vv_tuto', 'vv_tuto_ok', 'vv_auto', 'vv_menu', 'vv_menu_back', 'vv_menu_rec', 'vv_menu_nav', 'vv_menu_link', 'vv_menu_clas', 'vv_menu_ini', 'vv_ia', 'vv_ia_preg', 'vv_pm_ver_a', 'vv_pm_ver_b', 'vv_pm_ir_a', 'vv_pm_ir_b', 'vv_familia', 'vv_familia_env'];   // vv_*: circuito de entrada de la vista en vivo (13/12/2026); _a/_b: prueba A/B del registro (1/12/2026)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $f = dir_privado() . '/meta.json'; $m = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
    header('Cache-Control: public, max-age=300');
    salir(['ok' => true, 'pixel' => $m['pixel'] ?? null]);
}
$e = entrada(); $ev = (string)($e['e'] ?? ''); $pa = strtolower((string)($e['pais'] ?? '')); if (!preg_match('/^[a-z]{2}$/', $pa)) $pa = 'br';   // ar, br, py, uy, us, au…
if (!in_array($ev, PASOS, true)) salir(['ok' => false], 400);
$dia = (new DateTime('now', new DateTimeZone('America/Argentina/Cordoba')))->format('Y-m-d');
con_archivo('embudo.json', function ($d) use ($dia, $ev, $pa) {
    $d[$dia][$ev][$pa] = ($d[$dia][$ev][$pa] ?? 0) + 1;
    if (count($d) > 120) { ksort($d); $d = array_slice($d, -120, null, true); }
    return [$d, true];
});
salir(['ok' => true]);
