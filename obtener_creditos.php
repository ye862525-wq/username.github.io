<?php
error_reporting(0); header("Content-Type:application/json;charset=utf-8");
include "conexion.php";
$c = $conexion->query("SELECT * FROM creditos ORDER BY FIELD(estado,'pendiente','parcial','pagado'), created_at DESC")->fetchAll();
echo json_encode(["success"=>true, "creditos"=>$c]);
