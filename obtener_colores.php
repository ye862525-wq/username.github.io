<?php
/** Ventrix v8 — Obtener colores desde BD */
error_reporting(E_ALL); ini_set('display_errors', 0);
header("Content-Type:application/json;charset=utf-8");
include "conexion.php";
try {
    $r = $conexion->query("SELECT color_fondo, color_texto, imagen_fondo, tema_acento FROM config LIMIT 1")->fetch();
    echo json_encode([
        "success" => true,
        "colores" => [
            "color_fondo"  => $r['color_fondo'] ?? '#1a1a2e',
            "color_texto"  => $r['color_texto'] ?? '#e0e0e0',
            "imagen_fondo" => $r['imagen_fondo'] ?? '',
            "tema_acento"  => $r['tema_acento'] ?? 'purple'
        ]
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode(["success" => false, "error" => $e->getMessage()]);
}
