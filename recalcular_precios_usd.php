<?php
/**
 * recalcular_precios_usd.php
 * Recalcula los precios en Bs de todos los productos anclados al USD
 * usando la tasa BCV actual.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

if (!function_exists('recalcularPreciosPorTasa')) {
    function recalcularPreciosPorTasa(): array {
        global $conexion;

        $tasa = obtenerTasa();
        if ($tasa <= 0) {
            throw new Exception('Tasa BCV inválida');
        }

        $actualizados = 0;
        $prods = $conexion->query("SELECT id, costo_bs, precio_bs, precio_mayor_bs, costo_usd, precio_usd, precio_mayor_usd, margen_pct FROM productos WHERE costo_usd > 0 OR precio_usd > 0 OR precio_mayor_usd > 0")->fetchAll();
        $stmt = $conexion->prepare("UPDATE productos SET costo_bs=:ct, precio_bs=:pv, precio_mayor_bs=:pm WHERE id=:id");

        foreach ($prods as $p) {
            $ct = floatval($p['costo_usd']) > 0 ? round(floatval($p['costo_usd']) * $tasa, 2) : floatval($p['costo_bs'] ?? 0);
            $pv = floatval($p['precio_usd']) > 0 ? round(floatval($p['precio_usd']) * $tasa, 2) : floatval($p['precio_bs'] ?? 0);
            $pm = floatval($p['precio_mayor_usd']) > 0 ? round(floatval($p['precio_mayor_usd']) * $tasa, 2) : floatval($p['precio_mayor_bs'] ?? 0);

            $stmt->execute([':ct' => $ct, ':pv' => $pv, ':pm' => $pm, ':id' => $p['id']]);

            $mp2 = floatval($p['margen_pct'] ?? 0);
            if ($mp2 > 0 && $ct > 0) {
                $pv2 = round($ct * (1 + $mp2 / 100), 2);
                $conexion->prepare("UPDATE productos SET precio_bs=:pv2 WHERE id=:id2")->execute([':pv2' => $pv2, ':id2' => $p['id']]);
            }
            $actualizados++;
        }

        if (function_exists('registrarBitacora')) {
            registrarBitacora('Recalcular USD', 'productos', "{$actualizados} productos actualizados a tasa Bs.{$tasa}");
        }

        return ['actualizados' => $actualizados, 'tasa' => $tasa];
    }
}

// Si el archivo es llamado directamente (ej. por el antiguo botón), se mantiene la funcionalidad.
if (basename(__FILE__) === basename($_SERVER["SCRIPT_FILENAME"])) {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, null, 'Método no permitido.', 405);
    }
    verificarAuth();
    validarCSRFRequerido();
    try {
        $resultado = recalcularPreciosPorTasa();
        jsonResponse(true, $resultado, 'Precios recalculados correctamente.');
    } catch (Exception $e) {
        jsonResponse(false, ['message' => $e->getMessage()], 'Error al recalcular precios.', 500);
    }
}
