<?php
error_reporting(0); header("Content-Type:application/json;charset=utf-8");
include "conexion.php";
require_once __DIR__ . '/helpers.php';
if (!verificarAuth(false)) { http_response_code(401); exit; }
$t = trim($_GET["q"] ?? "");
if (empty($t)) { echo json_encode(["success"=>false,"clientes"=>[]]); exit; }
$s = $conexion->prepare("SELECT id, cedula, nombre FROM clientes WHERE tenant_id = :tenant AND nombre LIKE :t ORDER BY nombre LIMIT 10");
$s->execute([":tenant"=>tenantActual(), ":t"=>"%{$t}%"]);
echo json_encode(["success"=>true, "clientes"=>$s->fetchAll()], JSON_UNESCAPED_UNICODE);
