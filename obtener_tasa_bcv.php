<?php
/**
 * Ventrix v8.0 — Obtener tasa BCV (con fetch real + fallback a BD)
 */
header("Content-Type: application/json; charset=utf-8");
include "conexion.php";

$tasa = 0;

// 1. Intentar fetch real del BCV
try {
    $ctx = stream_context_create(['http' => [
        'timeout' => 8,
        'header' => "User-Agent: Ventrix/8.0
Accept: application/json
"
    ]]);
    $json = @file_get_contents('https://ve.dolarapi.com/v1/dolares/oficial', false, $ctx);
    if ($json) {
        $data = json_decode($json, true);
        if ($data && isset($data['promedio']) && floatval($data['promedio']) > 0) {
            $tasa = floatval($data['promedio']);
        }
    }
} catch (Exception $e) {}

// 2. Fallback: leer de BD
if ($tasa <= 0) {
    try {
        $r = $conexion->query("SELECT tasa_bcv FROM config LIMIT 1")->fetch();
        $tasa = $r ? floatval($r['tasa_bcv']) : 45.00;
    } catch (Exception $e) {
        $tasa = 45.00;
    }
}

// 3. Guardar en BD para cache
if ($tasa > 0) {
    try {
        $conexion->prepare("UPDATE config SET tasa_bcv=? WHERE id=1")->execute([$tasa]);
    } catch (Exception $e) {}
}

// 4. Guardar en archivo cache
file_put_contents(__DIR__ . '/.cache_tasa_bcv', json_encode(['tasa'=>$tasa,'ts'=>time()]), LOCK_EX);

// 5. Recalcular precios automáticamente
require_once __DIR__ . '/recalcular_precios_usd.php';
$recalculado = recalcularPreciosPorTasa();

echo json_encode(["success" => true, "tasa" => $tasa, "recalculado" => $recalculado]);
