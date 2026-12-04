<?php
/**
 * Ventrix v8 — Exportar datos a CSV/Excel
 * Uso: exportar.php?t=ventas&desde=2026-01-01&hasta=2026-07-21
 */
session_start();
require_once __DIR__ . '/conexion.php';

$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
if (!$uid) {
    header('Location: index.php');
    exit;
}

function validarFechaExportacion(?string $valor, string $fallback): string {
    if (empty($valor)) {
        return $fallback;
    }

    $fecha = date('Y-m-d', strtotime((string) $valor));
    return ($fecha && $fecha !== '1970-01-01') ? $fecha : $fallback;
}

$tipo = $_GET['t'] ?? 'ventas';
$desde = validarFechaExportacion($_GET['desde'] ?? null, date('Y-m-01'));
$hasta = validarFechaExportacion($_GET['hasta'] ?? null, date('Y-m-d'));
$metodo = trim((string)($_GET['metodo'] ?? ''));

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="Ventrix_'.$tipo.'_'.$desde.'_'.$hasta.'.csv"');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');
if (!$out) {
    http_response_code(500);
    exit;
}

fwrite($out, "\xEF\xBB\xBF");

try {
    switch ($tipo) {
        case 'ventas':
            fputcsv($out, ['ID', 'Fecha', 'Cliente', 'Método', 'Total Bs', 'Tasa BCV', 'Anulada']);
            $sql = "SELECT id, created_at, cliente, metodo_pago, total_bs, tasa_bcv, anulada FROM ventas WHERE DATE(created_at) BETWEEN :desde AND :hasta";
            $params = [':desde' => $desde, ':hasta' => $hasta];
            if ($metodo !== '') {
                $sql .= " AND metodo_pago = :metodo";
                $params[':metodo'] = $metodo;
            }
            $sql .= " ORDER BY created_at DESC";

            $stmt = $conexion->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $r['created_at'],
                    $r['cliente'],
                    $r['metodo_pago'] ?? 'Efectivo',
                    number_format(floatval($r['total_bs'] ?? 0), 2, '.', ''),
                    number_format(floatval($r['tasa_bcv'] ?? 0), 3, '.', ''),
                    !empty($r['anulada']) ? 'Sí' : 'No',
                ]);
            }
            break;

        case 'productos':
            fputcsv($out, ['ID', 'Código', 'Nombre', 'Costo Bs', 'Precio Bs', 'Stock', 'Precio USD', 'Categoría']);
            $stmt = $conexion->query("SELECT p.*, c.nombre as cat FROM productos p LEFT JOIN categorias c ON p.categoria_id=c.id ORDER BY p.nombre");
            $rows = $stmt->fetchAll();
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $r['codigo'] ?? '',
                    html_entity_decode((string)($r['nombre'] ?? ''), ENT_QUOTES, 'UTF-8'),
                    number_format(floatval($r['costo_bs'] ?? 0), 2, '.', ''),
                    number_format(floatval($r['precio_bs'] ?? 0), 2, '.', ''),
                    $r['stock'] ?? 0,
                    number_format(floatval($r['precio_usd'] ?? 0), 2, '.', ''),
                    $r['cat'] ?? '',
                ]);
            }
            break;

        case 'clientes':
            fputcsv($out, ['ID', 'Cédula', 'Nombre', 'Teléfono', 'Dirección', 'Puntos']);
            $stmt = $conexion->query("SELECT * FROM clientes ORDER BY nombre");
            $rows = $stmt->fetchAll();
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $r['cedula'] ?? '',
                    html_entity_decode((string)($r['nombre'] ?? ''), ENT_QUOTES, 'UTF-8'),
                    $r['telefono'] ?? '',
                    $r['direccion'] ?? '',
                    $r['puntos'] ?? 0,
                ]);
            }
            break;

        case 'gastos':
            fputcsv($out, ['ID', 'Categoría', 'Descripción', 'Monto Bs', 'Proveedor', 'Fecha']);
            $stmt = $conexion->prepare("SELECT * FROM gastos WHERE DATE(fecha) BETWEEN :desde AND :hasta ORDER BY fecha DESC");
            $stmt->execute([':desde' => $desde, ':hasta' => $hasta]);
            $rows = $stmt->fetchAll();
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $r['categoria'] ?? '',
                    $r['descripcion'] ?? '',
                    number_format(floatval($r['monto_bs'] ?? 0), 2, '.', ''),
                    $r['proveedor'] ?? '',
                    $r['fecha'] ?? '',
                ]);
            }
            break;

        case 'deudas':
            fputcsv($out, ['ID', 'Cliente', 'Monto Original', 'Abonado', 'Saldo', 'Estado', 'Fecha']);
            $stmt = $conexion->query("SELECT * FROM creditos WHERE estado IN ('pendiente', 'parcial') ORDER BY created_at");
            $rows = $stmt->fetchAll();
            foreach ($rows as $r) {
                $saldo = floatval($r['monto_bs'] ?? 0) - floatval($r['abonado_bs'] ?? 0);
                fputcsv($out, [
                    $r['id'],
                    $r['cliente'] ?? '',
                    number_format(floatval($r['monto_bs'] ?? 0), 2, '.', ''),
                    number_format(floatval($r['abonado_bs'] ?? 0), 2, '.', ''),
                    number_format($saldo, 2, '.', ''),
                    $r['estado'] ?? '',
                    $r['created_at'] ?? '',
                ]);
            }
            break;

        default:
            fputcsv($out, ['Error: tipo no válido. Usa: ventas, productos, clientes, gastos, deudas']);
    }
} catch (Exception $e) {
    fputcsv($out, ['Error: ' . $e->getMessage()]);
}

fclose($out);
