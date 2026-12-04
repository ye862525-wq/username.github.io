<?php
/**
 * Ventrix v7.3 — Buscador de productos para la Caja
 */
error_reporting(0); header("Content-Type:application/json;charset=utf-8");
include "conexion.php";
require_once __DIR__ . '/helpers.php';
if (!verificarAuth(false)) { http_response_code(401); exit; }
$q = trim($_GET["q"] ?? "");
if (empty($q)) { echo json_encode(["success"=>false,"productos"=>[]]); exit; }
try {
    $s = $conexion->prepare("SELECT * FROM productos WHERE tenant_id = :tenant AND (nombre LIKE :q OR codigo LIKE :q2 OR codigo_barras LIKE :q3) ORDER BY nombre LIMIT 20");
    $like = "%{$q}%";
    $s->execute([":tenant"=>tenantActual(), ":q"=>$like, ":q2"=>$like, ":q3"=>$like]);
    $productos = $s->fetchAll();
    echo json_encode(["success"=>true, "productos"=>$productos], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode(["success"=>false, "error"=>$e->getMessage()]);
}
