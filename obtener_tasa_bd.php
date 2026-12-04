<?php
error_reporting(0); header("Content-Type:application/json;charset=utf-8");
include "conexion.php";
$r = $conexion->query("SELECT tasa_bcv FROM config LIMIT 1")->fetch();
echo json_encode(["tasa"=>$r ? floatval($r["tasa_bcv"]) : 45.00]);
