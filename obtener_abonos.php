<?php
error_reporting(0); header("Content-Type:application/json;charset=utf-8");
include "conexion.php";
require_once __DIR__ . '/helpers.php';
if (!verificarAuth(false)) { http_response_code(401); exit; }
$id = intval($_GET["credito_id"] ?? 0);
$a = $conexion->prepare("SELECT * FROM abonos WHERE credito_id=:id ORDER BY created_at DESC");
$a->execute([":id"=>$id]);
echo json_encode(["success"=>true, "abonos"=>$a->fetchAll()]);
