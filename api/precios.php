<?php
/* Aviso Sul — precios vigentes para mostrar en la web y la app.  GET ?c=<ciudad>  (la ciudad decide la oferta relámpago) */
require __DIR__ . '/_comun.php';
require __DIR__ . '/_precios.php';
$of = (string)($_GET['of'] ?? '');
header($of ? 'Cache-Control: private, no-store' : 'Cache-Control: public, max-age=120');
$p = precios_para($_GET['c'] ?? '', $of);
foreach (PLANES_P as $k) unset($p['br'][$k]['link']);   // los enlaces de pago se piden aparte, con cuenta
if (!empty($p['relampago'])) {   // escasez real: hasta cuándo dura y a cuánto vuelve el precio
    $p['rel_hasta'] = relampago_hasta($_GET['c'] ?? '');
    $t = precios_para(''); foreach (['ar', 'br'] as $pa) foreach (PLANES_P as $k) $p['tras'][$pa][$k] = $t[$pa][$k]['fprecio'];
}
salir(['ok' => true] + $p);
