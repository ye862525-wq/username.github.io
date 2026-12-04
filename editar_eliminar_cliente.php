<?php
error_reporting(0); header("Content-Type:application/json;charset=utf-8");
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

validarCSRFRequerido();

$a = $_POST["accion"] ?? "";
$id = intval($_POST["id"] ?? 0);
if ($id <= 0) { echo json_encode(["success"=>false]); exit; }
try {
    if ($a === "eliminar") {
        $conexion->prepare("DELETE FROM clientes WHERE id=:id")->execute([":id"=>$id]);
        registrarBitacora('Eliminar Cliente', 'clientes', "Cliente #{$id}");
        echo json_encode(["success"=>true]); exit;
    }
    echo json_encode(["success"=>false]);
} catch (Exception $e) { echo json_encode(["success"=>false]); }
