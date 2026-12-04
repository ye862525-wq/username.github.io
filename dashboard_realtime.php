<?php
/**
 * Ventrix v7.2 — Dashboard en Tiempo Real (API Endpoint / Polling)
 * Endpoint JSON para actualización automática asíncrona.
 */
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');

require_once __DIR__ . '/conexion.php';

// Verificación de autenticación de usuario
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;

if (!$uid) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Sesión no autorizada o expirada.'
    ]);
    exit;
}

try {
    $hoy = date('Y-m-d');
    $tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.0;
    $stockCritico = function_exists('obtenerStockCritico') ? obtenerStockCritico() : 5;
    $cajaEstado = function_exists('cierreActivo') ? boolval(cierreActivo()) : false;

    // Métricas del día
    $ventasHoy = floatval($conexion->query("SELECT COALESCE(SUM(total_bs), 0) FROM ventas WHERE DATE(created_at) = '{$hoy}' AND anulada = 0")->fetchColumn());
    $transaccionesHoy = intval($conexion->query("SELECT COUNT(*) FROM ventas WHERE DATE(created_at) = '{$hoy}' AND anulada = 0")->fetchColumn());
    
    // Métricas de inventario
    $productosAgotados = intval($conexion->query("SELECT COUNT(*) FROM productos WHERE stock <= 0")->fetchColumn());
    $stockBajo = intval($conexion->query("SELECT COUNT(*) FROM productos WHERE stock > 0 AND stock <= {$stockCritico}")->fetchColumn());
    
    // Cuentas por cobrar
    $creditosPendientes = floatval($conexion->query("SELECT COALESCE(SUM(monto_bs - abonado_bs), 0) FROM creditos WHERE estado IN('pendiente','parcial')")->fetchColumn());

    echo json_encode([
        'success' => true,
        'timestamp' => date('H:i:s'),
        'data' => [
            'ventas_hoy_bs'       => $ventasHoy,
            'ventas_hoy_usd'      => $tasa > 0 ? round($ventasHoy / $tasa, 2) : 0,
            'transacciones_hoy'   => $transaccionesHoy,
            'productos_agotados'  => $productosAgotados,
            'stock_bajo'          => $stockBajo,
            'creditos_pendientes' => $creditosPendientes,
            'tasa_bcv'            => $tasa,
            'caja_abierta'        => $cajaEstado,
        ]
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error al consultar métricas del sistema: ' . $e->getMessage()
    ]);
}