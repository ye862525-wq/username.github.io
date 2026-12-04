<?php
/**
 * Ventrix v7.4 — Migración: Agregar columnas de IVA a la tabla ventas
 * Ejecutar una sola vez desde el navegador o CLI
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
include __DIR__ . '/conexion.php';

echo "<h2>Migración IVA - Ventrix v7.4</h2>";
echo "<pre>";

try {
    // Verificar si ya existen las columnas
    $cols = $conexion->query("SHOW COLUMNS FROM ventas")->fetchAll(PDO::FETCH_COLUMN);
    
    $migraciones = [
        'subtotal_sin_iva' => "ALTER TABLE ventas ADD COLUMN subtotal_sin_iva DECIMAL(12,2) DEFAULT 0 AFTER subtotal_sin_recargo_bs",
        'iva_pct' => "ALTER TABLE ventas ADD COLUMN iva_pct DECIMAL(5,2) DEFAULT 0 AFTER subtotal_sin_iva",
        'iva_monto' => "ALTER TABLE ventas ADD COLUMN iva_monto DECIMAL(12,2) DEFAULT 0 AFTER iva_pct",
    ];
    
    foreach ($migraciones as $col => $sql) {
        if (in_array($col, $cols)) {
            echo "✓ Columna '$col' ya existe. OK.\n";
        } else {
            $conexion->exec($sql);
            echo "✓ Columna '$col' creada exitosamente.\n";
        }
    }
    
    // Actualizar registros existentes con IVA 16%
    $actualizados = $conexion->exec(
        "UPDATE ventas SET subtotal_sin_iva = ROUND(total_bs / 1.16, 2), iva_pct = 16, iva_monto = ROUND(total_bs - (total_bs / 1.16), 2) WHERE subtotal_sin_iva = 0 AND iva_pct = 0 AND total_bs > 0"
    );
    echo "\n✓ {$actualizados} ventas actualizadas con IVA 16%.\n";
    
    echo "\n✅ Migración completada exitosamente.\n";
    
} catch (Exception $e) {
    echo "\n❌ Error: " . $e->getMessage() . "\n";
}

echo "</pre>";
echo "<p><a href='index.php'>← Volver al sistema</a></p>";
