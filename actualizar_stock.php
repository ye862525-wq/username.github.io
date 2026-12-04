<?php
error_reporting(0); header("Content-Type:application/json;charset=utf-8");
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

if (!isset($_SESSION['uid'])) {
    echo json_encode(['success' => false, 'message' => 'Sesión expirada.']);
    exit;
}

validarCSRFRequerido();

$id = intval($_POST["id"] ?? 0);
$st = floatval($_POST["stock"] ?? 0);
try {
    if ($id <= 0) {
        throw new Exception('ID de producto inválido.');
    }
    if ($st < 0 || $st > 1000000000) {
        throw new Exception('Stock inválido.');
    }
    $conexion->prepare("UPDATE productos SET stock=:s WHERE id=:id")->execute([":s"=>$st, ":id"=>$id]);
    echo json_encode(["success"=>true]);
} catch (Exception $e) { echo json_encode(["success"=>false, "message" => $e->getMessage()]); }
