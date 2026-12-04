<?php
/**
 * obtener_detalle_venta.php v5.1
 * Retorna los ítems de una venta calculando las devoluciones previas
 */
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');
include 'conexion.php';
require_once __DIR__ . '/helpers.php';
if (!verificarAuth(false)) { http_response_code(401); exit; }

$id = intval($_GET['id'] ?? 0);

if ($id <= 0) {
    echo json_encode(['success' => false, 'detalle' => []]);
    exit;
}

try {
    // Obtener los ítems de la venta calculando cuánto se ha devuelto previamente de cada uno
    $sql = "
        SELECT 
            vi.producto_id, 
            vi.producto_nombre, 
            vi.cantidad AS cantidad_original,
            COALESCE(SUM(di.cantidad), 0) AS cantidad_devuelta,
            (vi.cantidad - COALESCE(SUM(di.cantidad), 0)) AS cantidad_disponible,
            vi.precio_unitario_bs, 
            vi.total_bs
        FROM ventas_items vi
        LEFT JOIN devoluciones d ON d.venta_id = vi.venta_id
        LEFT JOIN devoluciones_items di ON di.devolucion_id = d.id AND di.producto_id = vi.producto_id
        WHERE vi.venta_id = :id
        GROUP BY vi.producto_id, vi.producto_nombre, vi.cantidad, vi.precio_unitario_bs, vi.total_bs
    ";

    $stmt = $conexion->prepare($sql);
    $stmt->execute([':id' => $id]);
    $items = $stmt->fetchAll();

    echo json_encode(['success' => true, 'detalle' => $items], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}