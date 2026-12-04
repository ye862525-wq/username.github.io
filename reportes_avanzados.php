<?php
/**
 * Ventrix v7.2 — Reportes Avanzados (Utilidad, Rotación, Tendencias, Flujo de Caja)
 */
$page_title = '📊 Reportes Avanzados · Ventrix';
session_start(); 
require_once __DIR__ . '/conexion.php';

// Verificación estricta de rol de administrador
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
$rol = $_SESSION['urol'] ?? $_SESSION['rol'] ?? '';

if (!$uid || $rol !== 'admin') { 
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 0;
$mes = $_GET['mes'] ?? date('Y-m');
$desde = $mes . '-01'; 
$hasta = date('Y-m-t', strtotime($desde));
$mesAnt = date('Y-m', strtotime($mes . ' -1 month'));
$desdeAnt = $mesAnt . '-01'; 
$hastaAnt = date('Y-m-t', strtotime($desdeAnt));

// Utilidad por producto
$utilidad = [];
try {
    $stmtUtil = $conexion->prepare("SELECT vi.producto_nombre, SUM(vi.cantidad) as unidades, SUM(vi.total_bs) as ingresos,
        COALESCE(SUM(vi.cantidad * p.costo_bs), 0) as costos, COALESCE(SUM(vi.total_bs) - SUM(vi.cantidad * p.costo_bs), 0) as utilidad
        FROM ventas_items vi 
        JOIN ventas v ON vi.venta_id = v.id 
        LEFT JOIN productos p ON vi.producto_id = p.id
        WHERE DATE(v.created_at) BETWEEN :d AND :h AND v.anulada = 0 
        GROUP BY vi.producto_id, vi.producto_nombre 
        ORDER BY utilidad DESC");
    $stmtUtil->execute([':d' => $desde, ':h' => $hasta]); 
    $utilidad = $stmtUtil->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $utilidad = [];
}

// Rotación de inventario
$rotacion = [];
try {
    $rotacion = $conexion->query("SELECT p.nombre, p.stock, COALESCE(SUM(vi.cantidad), 0) as vendido,
        CASE WHEN COALESCE(SUM(vi.cantidad), 0) > 0 THEN ROUND(p.stock / (COALESCE(SUM(vi.cantidad), 0) / 30), 1) ELSE 999 END as dias_inv
        FROM productos p 
        LEFT JOIN ventas_items vi ON vi.producto_id = p.id
        LEFT JOIN ventas v ON vi.venta_id = v.id AND DATE(v.created_at) BETWEEN CURDATE() - INTERVAL 30 DAY AND CURDATE()
        GROUP BY p.id ORDER BY dias_inv ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $rotacion = [];
}

// Tendencias (ventas por día)
$tendencia = []; 
for ($i = 29; $i >= 0; $i--) { 
    $dia = date('Y-m-d', strtotime("-{$i} days"));
    try {
        $stmtVentasDia = $conexion->prepare("SELECT COALESCE(SUM(total_bs), 0) FROM ventas WHERE DATE(created_at) = :dia AND anulada = 0");
        $stmtVentasDia->execute([':dia' => $dia]);
        $totalDia = floatval($stmtVentasDia->fetchColumn());
    } catch (PDOException $e) {
        $totalDia = 0.0;
    }
    $tendencia[] = ['fecha' => date('d/m', strtotime($dia)), 'total' => $totalDia];
}

// Comparativa mes actual vs anterior
try {
    $stmtMes = $conexion->prepare("SELECT COALESCE(SUM(total_bs), 0) FROM ventas WHERE DATE(created_at) BETWEEN :d AND :h AND anulada = 0");
    $stmtMes->execute([':d' => $desde, ':h' => $hasta]);
    $vMes = floatval($stmtMes->fetchColumn());

    $stmtMesAnt = $conexion->prepare("SELECT COALESCE(SUM(total_bs), 0) FROM ventas WHERE DATE(created_at) BETWEEN :da AND :ha AND anulada = 0");
    $stmtMesAnt->execute([':da' => $desdeAnt, ':ha' => $hastaAnt]);
    $vMesAnt = floatval($stmtMesAnt->fetchColumn());
} catch (PDOException $e) {
    $vMes = 0.0;
    $vMesAnt = 0.0;
}
$varPct = $vMesAnt > 0 ? round(($vMes - $vMesAnt) / $vMesAnt * 100, 1) : 0;

// Flujo de caja
$flujo = []; 
for ($i = 29; $i >= 0; $i--) { 
    $dia = date('Y-m-d', strtotime("-{$i} days"));
    try {
        $stmtIng = $conexion->prepare("SELECT COALESCE(SUM(total_bs), 0) FROM ventas WHERE DATE(created_at) = :dia AND anulada = 0");
        $stmtIng->execute([':dia' => $dia]);
        $ing = floatval($stmtIng->fetchColumn());

        $stmtGas = $conexion->prepare("SELECT COALESCE(SUM(monto_bs), 0) FROM gastos WHERE fecha = :dia");
        $stmtGas->execute([':dia' => $dia]);
        $gas = floatval($stmtGas->fetchColumn());
    } catch (PDOException $e) {
        $ing = 0.0;
        $gas = 0.0;
    }
    $flujo[] = ['fecha' => date('d/m', strtotime($dia)), 'ingresos' => $ing, 'gastos' => $gas, 'neto' => $ing - $gas];
}

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📊 Reportes Avanzados y Rentabilidad</h2>
        <div style="display:flex; gap:8px; align-items:center;">
            <a href="index.php" class="btn">← Volver al Inicio</a>
            <form style="display:flex; gap:8px; margin:0;">
                <input type="month" name="mes" value="<?=$mes?>" class="form-control" style="width:180px;" onchange="this.form.submit()">
            </form>
        </div>
    </div>

    <!-- Tarjetas de Resumen Ejecutivo -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; color:#64748b; font-weight:bold; text-transform:uppercase;">💰 Ventas del Mes</div>
            <div style="font-size:22px; font-weight:bold; color:#16a34a; margin:4px 0;">Bs. <?=number_format($vMes, 2)?></div>
            <div style="font-size:11px; color:#94a3b8;">Período actual</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; color:#64748b; font-weight:bold; text-transform:uppercase;">📊 Mes Anterior</div>
            <div style="color:white;font-size:22px; font-weight:bold; margin:4px 0;">Bs. <?=number_format($vMesAnt, 2)?></div>
            <div style="font-size:11px; color:#94a3b8;">Período pasado</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; color:#64748b; font-weight:bold; text-transform:uppercase;">📈 Variación Mensual</div>
            <div style="font-size:22px; font-weight:bold; color:<?=$varPct >= 0 ? '#16a34a' : '#dc2626'?>; margin:4px 0;">
                <?=$varPct >= 0 ? '+' : ''?><?=$varPct?>%
            </div>
            <div style="font-size:11px; color:#94a3b8;">Respecto al mes previo</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; color:#64748b; font-weight:bold; text-transform:uppercase;">💎 Utilidad Bruta</div>
            <div style="font-size:22px; font-weight:bold; color:#9333ea; margin:4px 0;">
                Bs. <?=number_format(array_sum(array_column($utilidad, 'utilidad')), 2)?>
            </div>
            <div style="font-size:11px; color:#94a3b8;">Margen global estimado</div>
        </div>
    </div>

    <!-- Gráficos Principales -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(480px, 1fr)); gap:20px; margin-bottom:20px;">
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📈 Tendencia de Ventas (Últimos 30 Días)</h3>
            <div style="height:280px; margin-top:14px;"><canvas id="chartTendencia"></canvas></div>
        </div>
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">💵 Flujo de Caja (Ingresos vs Gastos)</h3>
            <div style="height:280px; margin-top:14px;"><canvas id="chartFlujo"></canvas></div>
        </div>
    </div>

    <!-- Sección Secundaria: Utilidad y Rotación -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(480px, 1fr)); gap:20px; margin-bottom:20px;">
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📦 Utilidad por Producto (Top 10)</h3>
            <div style="height:280px; margin-top:14px;"><canvas id="chartUtilidad"></canvas></div>
        </div>
        
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">🔄 Rotación de Inventario (Días de Stock)</h3>
            <div class="table-wrap" style="max-height:280px; overflow-y:auto; margin-top:14px;">
                <table style="width:100%; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="background:#f1f5f9; text-align:left;">
                            <th style="padding:10px;">Producto</th>
                            <th style="padding:10px; text-align:center;">Stock</th>
                            <th style="padding:10px; text-align:center;">Vendido (30d)</th>
                            <th style="padding:10px; text-align:right;">Días Inv.</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($rotacion)): ?>
                            <?php foreach (array_slice($rotacion, 0, 15) as $r): 
                                $diasInv = floatval($r['dias_inv']);
                                $colorCls = $diasInv > 60 ? 'color:#dc2626; font-weight:bold;' : ($diasInv > 30 ? 'color:#d97706; font-weight:bold;' : 'color:#16a34a; font-weight:bold;'); 
                            ?>
                            <tr style="border-bottom:1px solid #f1f5f9;">
                                <td style="padding:10px; font-weight:bold;"><?=htmlspecialchars($r['nombre'])?></td>
                                <td style="padding:10px; text-align:center;"><?=$r['stock']?></td>
                                <td style="padding:10px; text-align:center;"><?=$r['vendido']?></td>
                                <td style="padding:10px; text-align:right; <?=$colorCls?>">
                                    <?=$diasInv >= 999 ? 'Sin movimiento' : $diasInv . ' días'?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" style="text-align:center; color:#94a3b8; padding:20px;">Sin datos de rotación disponibles</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Gráfico de Tendencias
new Chart(document.getElementById('chartTendencia'), {
    type: 'line', 
    data: {
        labels: <?=json_encode(array_column($tendencia, 'fecha'))?>,
        datasets: [{
            label: 'Ventas Bs.',
            data: <?=json_encode(array_column($tendencia, 'total'))?>,
            borderColor: '#16a34a',
            backgroundColor: 'rgba(22, 163, 74, 0.1)',
            borderWidth: 2,
            fill: true,
            tension: 0.3
        }]
    }, 
    options: { responsive: true, maintainAspectRatio: false }
});

// Gráfico de Flujo de Caja
new Chart(document.getElementById('chartFlujo'), {
    type: 'bar', 
    data: {
        labels: <?=json_encode(array_column($flujo, 'fecha'))?>,
        datasets: [
            { label: 'Ingresos', data: <?=json_encode(array_column($flujo, 'ingresos'))?>, backgroundColor: '#16a34a' },
            { label: 'Gastos', data: <?=json_encode(array_column($flujo, 'gastos'))?>, backgroundColor: '#dc2626' }
        ]
    }, 
    options: { responsive: true, maintainAspectRatio: false }
});

// Gráfico de Utilidad por Producto
new Chart(document.getElementById('chartUtilidad'), {
    type: 'bar', 
    data: {
        labels: <?=json_encode(array_map(function($u){ return mb_strimwidth($u['producto_nombre'], 0, 18, '...'); }, array_slice($utilidad, 0, 10)))?>,
        datasets: [{
            label: 'Utilidad Bs.',
            data: <?=json_encode(array_map(function($u){ return round($u['utilidad'], 2); }, array_slice($utilidad, 0, 10)))?>,
            backgroundColor: '#9333ea'
        }]
    }, 
    options: { responsive: true, maintainAspectRatio: false, indexAxis: 'y' }
});
</script>

<?php include __DIR__ . '/footer.php'; ?>