<?php
error_reporting(0);
ini_set('display_errors', 0);
header("Content-Type: application/json; charset=utf-8");

include "conexion.php";
require_once __DIR__ . '/helpers.php';
if (!verificarAuth(false)) { http_response_code(401); exit; }

try {
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = isset($_GET['limit']) ? max(1, intval($_GET['limit'])) : 50;
    $offset = ($page - 1) * $limit;

    $filtro = isset($_GET['filtro']) ? trim($_GET['filtro']) : '';
    $filtroStock = isset($_GET['filtroStock']) ? trim($_GET['filtroStock']) : 'todos';

    $where = [];
    $params = [':tenant' => tenantActual()];
    $where[] = 'tenant_id = :tenant';

    // Buscador por Nombre, Código o ID
    if ($filtro !== '') {
        $where[] = "(nombre LIKE :f1 OR codigo LIKE :f2 OR CAST(id AS CHAR) LIKE :f3)";
        $params[':f1'] = "%{$filtro}%";
        $params[':f2'] = "%{$filtro}%";
        $params[':f3'] = "%{$filtro}%";
    }

    // Filtros de stock
    if ($filtroStock === 'bajo') {
        $where[] = "(stock > 0 AND stock <= 5)";
    } elseif ($filtroStock === 'agotado') {
        $where[] = "(stock <= 0)";
    } elseif ($filtroStock === 'ok') {
        $where[] = "(stock > 0)";
    }

    $whereClause = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

    // 1. Consulta Principal
    $sql = "SELECT *, 0 as venta_diaria FROM productos {$whereClause} ORDER BY nombre ASC LIMIT :limit OFFSET :offset";
    $stmt = $conexion->prepare($sql);

    // Asignar parámetros del buscador
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, PDO::PARAM_STR);
    }
    
    // Asignar parámetros de paginación
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    
    $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Consulta de Conteo Total (Aislada)
    $sqlCount = "SELECT COUNT(*) FROM productos {$whereClause}";
    $stmtCount = $conexion->prepare($sqlCount);
    
    // Asignar únicamente los parámetros del WHERE
    foreach ($params as $key => $val) {
        $stmtCount->bindValue($key, $val, PDO::PARAM_STR);
    }
    $stmtCount->execute();
    $totalReg = (int)$stmtCount->fetchColumn();

    $hasMore = ($offset + count($productos)) < $totalReg;

    echo json_encode([
        "success" => true,
        "productos" => $productos,
        "has_more" => $hasMore,
        "total" => $totalReg
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error SQL: " . $e->getMessage(),
        "productos" => [],
        "has_more" => false
    ]);
}