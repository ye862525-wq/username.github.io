<?php
error_reporting(0);
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';
if (!verificarAdmin(false)) {
    http_response_code(401);
    exit('Sesión no autorizada.');
}
header("Content-Type:application/sql;charset=utf-8");
header("Content-Disposition:attachment;filename=respaldo_".date("Y-m-d_His").".sql");
echo "-- Respaldo Ventas Pro v5\n-- ".date("Y-m-d H:i:s")."\n\nSET FOREIGN_KEY_CHECKS=0;\n\n";
$t = $conexion->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
foreach ($t as $tb) {
    $c = $conexion->query("SHOW CREATE TABLE `$tb`")->fetch();
    echo $c["Create Table"].";\n\n";
    $r = $conexion->query("SELECT * FROM `$tb`")->fetchAll();
    if (count($r) > 0) {
        $cols = "`".implode("`,`", array_keys($r[0]))."`";
        foreach ($r as $row) {
            $v = []; foreach ($row as $val) $v[] = $val === null ? "NULL" : $conexion->quote($val);
            echo "INSERT INTO `$tb` ($cols) VALUES (".implode(",", $v).");\n";
        }
        echo "\n";
    }
}
echo "SET FOREIGN_KEY_CHECKS=1;\n";
