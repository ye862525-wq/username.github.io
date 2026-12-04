<?php
/**
 * Ventrix v7.2 — Script de Migración
 * Agrega columnas: vender_gramos, margen_pct a la tabla productos
 * Ejecutar UNA SOLA VEZ desde el navegador
 */
require_once __DIR__ . '/conexion.php';
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Migración v7.2</title>
<style>body{font-family:system-ui,sans-serif;background:#0a0a14;color:#e0e0e0;display:flex;align-items:center;justify-content:center;min-height:100vh} .box{background:#16213e;border:1px solid #6db8de;border-radius:16px;padding:32px;max-width:600px;text-align:center} h2{color:#6db8de} .ok{color:#2ecc71} .err{color:#e74c3c} code{background:rgba(0,0,0,.3);padding:4px 8px;border-radius:4px;font-size:12px}</style></head><body><div class="box">
<h2>🔄 Migración Ventrix v7.2</h2>
<?php
$results = [];
try {
    $conexion->exec("ALTER TABLE productos ADD COLUMN vender_gramos TINYINT(1) DEFAULT 0 AFTER cant_mayor");
    $results[] = '<span class="ok">✅ Columna vender_gramos agregada</span>';
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'Duplicate') !== false) {
        $results[] = '<span class="ok">✅ vender_gramos ya existe</span>';
    } else {
        $results[] = '<span class="err">❌ vender_gramos: ' . htmlspecialchars($e->getMessage()) . '</span>';
    }
}
try {
    $conexion->exec("ALTER TABLE productos ADD COLUMN margen_pct DECIMAL(5,2) DEFAULT NULL AFTER vender_gramos");
    $results[] = '<span class="ok">✅ Columna margen_pct agregada</span>';
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'Duplicate') !== false) {
        $results[] = '<span class="ok">✅ margen_pct ya existe</span>';
    } else {
        $results[] = '<span class="err">❌ margen_pct: ' . htmlspecialchars($e->getMessage()) . '</span>';
    }
}
foreach ($results as $r) echo "<p>$r</p>";
?>
<p style="margin-top:20px;font-size:18px;font-weight:700;color:#2ecc71">🎉 ¡Migración completada!</p>
<p style="color:#888;font-size:12px">Ya puedes usar: venta por gramos ⚖️ y margen de ganancia % 📊</p>
<p><a href="index.php" style="color:#6db8de;font-weight:700;text-decoration:none;font-size:14px">→ Ir al Sistema</a></p>
</div></body></html>
