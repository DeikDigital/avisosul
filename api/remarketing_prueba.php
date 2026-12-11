<?php
/* Prueba única (11/12/2026, pedido de Deik): manda los mails de muestra del remarketing SOLO a los administradores
   (ADMINS), en español (Rosario) y portugués (Porto Alegre). Corre una sola vez: deja datos_privados/remarketing_prueba.json. */
require_once __DIR__ . '/remarketing.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$f = dir_privado() . '/remarketing_prueba.json';
if (file_exists($f)) { echo "remarketing_prueba: ya hecha\n"; exit; }
$porciu = []; foreach (rm_cuentas() as $x) { $s = bv_valor($x['aj']['c'] ?? ''); if ($s !== '') $porciu[$s] = ($porciu[$s] ?? 0) + 1; }
$log = [];
foreach ([['ar', 'rosario'], ['br', 'portoalegre']] as [$pais, $slug]) {
    $nom = rm_ciudades()[$slug]['nombre'] ?? $slug;
    foreach (['n0', 'n1', 'n2', 'n3', 'r_pago', 'r_tormenta', 'r_vuelve'] as $p) foreach (ADMINS as $a) {
        $m = rm_mail($p, ['pais' => $pais, 'slug' => $slug, 'ciudad' => $nom, 'em' => $a, 'tormenta' => $p === 'r_tormenta' ? ['tipo' => 'manana'] : null, 'v' => 'a', 'vecinos' => $porciu[$slug] ?? 0]);
        if (!$m) continue;
        $html = rm_con_preencabezado('<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1b2430">' . nl2br(htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8')) . '</body></html>', rm_preencabezado($m[1]));
        $ok = (bool)enviar_mail($a, '[prueba] ' . $m[0], $m[1], rm_marca($pais), $html);
        $log[] = ['paso' => $p, 'pais' => $pais, 'ok' => $ok, 't' => time()];
    }
}
file_put_contents($f, json_encode($log, JSON_PRETTY_PRINT));
$pub = dirname(__DIR__) . '/admin/remarketing'; if (is_dir($pub)) @file_put_contents("$pub/prueba.json", json_encode(['enviados' => count(array_filter($log, fn($x) => $x['ok'])), 'total' => count($log), 't' => time()]));
echo 'remarketing_prueba: ' . count(array_filter($log, fn($x) => $x['ok'])) . ' de ' . count($log) . " enviados\n";
