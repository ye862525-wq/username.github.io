<?php
$page_title = '🔔 Alertas Inteligentes · Ventrix';
session_start(); 
require_once 'conexion.php';

if (!isset($_SESSION['uid']) || ($_SESSION['urol'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}

// Calcular velocidad de venta por producto (últimos 30 días)
$alertas = $conexion->query("SELECT p.id, p.nombre, p.stock, p.costo_bs,
    COALESCE(SUM(vi.cantidad), 0) as vendido_30d,
    COALESCE(SUM(vi.cantidad)/30, 0) as venta_diaria
    FROM productos p 
    LEFT JOIN ventas_items vi ON vi.producto_id = p.id
    LEFT JOIN ventas v ON vi.venta_id = v.id AND v.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY p.id 
    HAVING stock > 0 
    ORDER BY (stock / GREATEST(COALESCE(SUM(vi.cantidad), 0)/30, 0.001)) ASC 
    LIMIT 30")->fetchAll();

$stockMin = function_exists('obtenerStockCritico') ? obtenerStockCritico() : 5;
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
/* Estilos para las tarjetas de alertas de reorden */
.alerta-item {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px 20px;
    margin-bottom: 10px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    transition: all 0.2s ease;
}

.alerta-item:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
}

.alerta-critica {
    border-left: 5px solid #ef4444;
    background: #fef2f2;
}

.alerta-advertencia {
    border-left: 5px solid #f59e0b;
    background: #fffbeb;
}

.alerta-ok {
    border-left: 5px solid #10b981;
    background: #f0fdf4;
}

.dias-badge {
    font-size: 18px;
    font-weight: 800;
}

.badge-tag {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: bold;
    text-transform: uppercase;
}
.tag-critica { background: #fee2e2; color: #991b1b; }
.tag-advertencia { background: #fef3c7; color: #92400e; }
.tag-ok { background: #d1fae5; color: #065f46; }
</style>

<div class="contenedor" style="max-width:100%">
    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🔔 Alertas Inteligentes de Reorden</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Indicadores Principales -->
    <div class="stats-row mb-20" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px;">
        <div class="stat-card" style="padding:15px 20px;">
            <div class="stat-label" style="color:#64748b; font-size:13px;">🚨 Productos Críticos (&lt; 3 días)</div>
            <div class="stat-value" style="color:#ef4444; font-size:24px; font-weight:bold; margin-top:5px;">
                <?= count(array_filter($alertas, fn($a) => $a['venta_diaria'] > 0 && ($a['stock'] / $a['venta_diaria']) < 3)) ?>
            </div>
        </div>

        <div class="stat-card" style="padding:15px 20px;">
            <div class="stat-label" style="color:#64748b; font-size:13px;">⚠️ Próximos a Reorden (&lt; 7 días)</div>
            <div class="stat-value" style="color:#f59e0b; font-size:24px; font-weight:bold; margin-top:5px;">
                <?= count(array_filter($alertas, fn($a) => $a['venta_diaria'] > 0 && ($a['stock'] / $a['venta_diaria']) < 7)) ?>
            </div>
        </div>

        <div class="stat-card" style="padding:15px 20px;">
            <div class="stat-label" style="color:#64748b; font-size:13px;">📦 Umbral Crítico Configurado</div>
            <div class="stat-value" style="color:#2563eb; font-size:24px; font-weight:bold; margin-top:5px;">
                <?= $stockMin ?> und
            </div>
        </div>
    </div>

    <!-- Lista de Predicción de Reorden -->
    <div class="stat-card" style="padding:25px;">
        <h3 style="margin-top:0; margin-bottom:5px; color:#1e293b;">📊 Predicción Automática de Abastecimiento</h3>
        <p style="font-size:13px; color:#64748b; margin-bottom:20px;">
            Cálculo estimado basado en el consumo promedio de los últimos 30 días. 
            <i>(Días restantes = Stock actual / Venta diaria promedio)</i>
        </p>

        <?php if (count($alertas) > 0): ?>
            <?php foreach ($alertas as $a): 
                $dias = $a['venta_diaria'] > 0 ? $a['stock'] / $a['venta_diaria'] : 999;
                
                if ($dias < 3) {
                    $cls = 'alerta-critica';
                    $color = '#ef4444';
                    $tagCls = 'tag-critica';
                    $statusTxt = 'Urgente';
                } elseif ($dias < 7) {
                    $cls = 'alerta-advertencia';
                    $color = '#f59e0b';
                    $tagCls = 'tag-advertencia';
                    $statusTxt = 'Atención';
                } else {
                    $cls = 'alerta-ok';
                    $color = '#10b981';
                    $tagCls = 'tag-ok';
                    $statusTxt = 'Estable';
                }

                $recomendado = max(1, ceil($a['venta_diaria'] * 15));
            ?>
            <div class="alerta-item <?= $cls ?>">
                <!-- Nombre y Stock -->
                <div style="flex: 2; min-width:220px;">
                    <div style="display:flex; align-items:center; gap:8px; margin-bottom:4px;">
                        <span class="badge-tag <?= $tagCls ?>"><?= $statusTxt ?></span>
                        <strong style="font-size:16px; color:#1e293b;"><?= htmlspecialchars($a['nombre']) ?></strong>
                    </div>
                    <small style="color:#64748b; font-size:13px;">
                        Stock actual: <b><?= $a['stock'] ?> und</b> | Vendido (30d): <?= $a['vendido_30d'] ?> und | Promedio/día: <?= number_format($a['venta_diaria'], 1) ?>
                    </small>
                </div>

                <!-- Estimación de Días -->
                <div style="text-align:center; min-width:110px;">
                    <div class="dias-badge" style="color:<?= $color ?>;">
                        <?= $dias < 1 ? '⚠️ HOY' : round($dias) . ' días' ?>
                    </div>
                    <small style="color:#64748b; font-size:12px;">cobertura estimada</small>
                </div>

                <!-- Cantidad Sugerida -->
                <div style="text-align:center; min-width:130px;">
                    <div style="font-size:16px; font-weight:bold; color:#1e293b;">+<?= $recomendado ?> und</div>
                    <small style="color:#64748b; font-size:12px;">sugerido (15 días)</small>
                </div>

                <!-- Acción Directa -->
                <div style="text-align:right;">
                    <a href="ordenes_compra.php?prod_id=<?= $a['id'] ?>&cant=<?= $recomendado ?>" class="btn btn-sm btn-blue">
                        📦 Crear OC
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="color:#64748b; text-align:center; padding:20px 0;">No existen alertas de stock crítico registradas actualmente.</p>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>