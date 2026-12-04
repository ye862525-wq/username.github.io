<?php
error_reporting(0); header("Content-Type:application/json;charset=utf-8");
include "conexion.php";
require_once __DIR__ . '/helpers.php';
if (!verificarAuth(false)) { http_response_code(401); exit; }
$id = intval($_GET["id"] ?? 0);
$d = $conexion->prepare("SELECT * FROM compras_items WHERE compra_id=:id");
$d->execute([":id"=>$id]);
echo json_encode(["success"=>true, "detalle"=>$d->fetchAll()]);
