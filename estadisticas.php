<?php
/**
 * Ventrix v7.2 — Estadísticas Rápidas
 * Monitoreo comparativo: Hoy vs Ayer vs Última Semana
 */
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/conexion.php';

// Verificación de autenticación
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
if (!$uid) {
    header('Location: index.php');
    exit;
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.0;
$hoy = date('Y-m-d');
$ayer = date('Y-m-d', strtotime('-1 day'));
$semana = date('Y-m-d', strtotime('-7 days'));
$mes = date('Y-m');

// Consultas de Ventas (Hoy, Ayer, Semana, Mes)
$vHoy = $conexion->query("SELECT COUNT(*) as cant, COALESCE(SUM(total_bs), 0) as total FROM ventas WHERE DATE(created_at) = '{$hoy}' AND anulada = 0")->fetch(PDO::FETCH_ASSOC);
$vAyer = $conexion->query("SELECT COUNT(*) as cant, COALESCE(SUM(total_bs), 0) as total FROM ventas WHERE DATE(created_at) = '{$ayer}' AND anulada = 0")->fetch(PDO::FETCH_ASSOC);
$vSemana = $conexion->query("SELECT COUNT(*) as cant, COALESCE(SUM(total_bs), 0) as total FROM ventas WHERE DATE(created_at) >= '{$semana}' AND anulada = 0")->fetch(PDO::FETCH_ASSOC);
$vMes = $conexion->query("SELECT COUNT(*) as cant, COALESCE(SUM(total_bs), 0) as total FROM ventas WHERE DATE_FORMAT(created_at, '%Y-%m') = '{$mes}' AND anulada = 0")->fetch(PDO::FETCH_ASSOC);

// Top productos vendidos hoy
$topHoy = $conexion->query("SELECT vi.producto_nombre, SUM(vi.cantidad) as cant, SUM(vi.total_bs) as total FROM ventas_items vi JOIN ventas v ON vi.venta_id = v.id WHERE DATE(v.created_at) = '{$hoy}' AND v.anulada = 0 GROUP BY vi.producto_nombre ORDER BY total DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

// Datos para gráfico de barras de los últimos 7 días
$diasVentas = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $r = $conexion->query("SELECT COALESCE(SUM(total_bs), 0) as t FROM ventas WHERE DATE(created_at) = '{$d}' AND anulada = 0")->fetch(PDO::FETCH_ASSOC);
    $diasVentas[] = [
        'dia' => date('d/m', strtotime($d)),
        'total' => floatval($r['t'])
    ];
}

// Métodos de pago registrados hoy
$metodos = $conexion->query("SELECT metodo, COUNT(*) as cant, SUM(monto_bs) as total FROM ventas_pagos vp JOIN ventas v ON vp.venta_id = v.id WHERE DATE(v.created_at) = '{$hoy}' AND v.anulada = 0 GROUP BY metodo ORDER BY total DESC")->fetchAll(PDO::FETCH_ASSOC);

// Alertas de inventario y créditos
$sinStock = $conexion->query("SELECT COUNT(*) as c FROM productos WHERE stock <= 0")->fetch(PDO::FETCH_ASSOC);
$stockMinVal = function_exists('obtenerStockCritico') ? obtenerStockCritico() : 5;
$stockBajo = $conexion->query("SELECT COUNT(*) as c FROM productos WHERE stock > 0 AND stock <= {$stockMinVal}")->fetch(PDO::FETCH_ASSOC);
$deudores = $conexion->query("SELECT COUNT(*) as c, COALESCE(SUM(monto_bs - abonado_bs), 0) as t FROM creditos WHERE estado IN('pendiente','parcial')")->fetch(PDO::FETCH_ASSOC);

$page_title = '📊 Estadísticas · Ventrix';
include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📊 Estadísticas Rápidas del Negocio</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- TARJETAS DE RENDIMIENTO DE VENTAS -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:18px; border-left:4px solid #16a34a;">
            <div style="font-size:12px; color:#64748b;">🛒 Ventas Hoy</div>
            <div style="font-size:24px; font-weight:bold; color:#1e293b; margin:4px 0;"><?= intval($vHoy['cant']) ?> <span style="font-size:13px; font-weight:normal; color:#64748b;">transacciones</span></div>
            <div style="font-size:14px; font-weight:bold; color:#16a34a;">Bs. <?= number_format(floatval($vHoy['total']), 2) ?></div>
            <div style="font-size:11px; color:#94a3b8; margin-top:2px;">$<?= number_format($tasa > 0 ? floatval($vHoy['total']) / $tasa : 0, 2) ?></div>
        </div>

        <?php 
            $diffAyer = floatval($vHoy['total']) - floatval($vAyer['total']);
            $ayerCls = $diffAyer >= 0 ? 'border-left:4px solid #16a34a;' : 'border-left:4px solid #dc2626;';
        ?>
        <div class="stat-card" style="padding:18px; <?= $ayerCls ?>">
            <div style="font-size:12px; color:#64748b;">📅 Ayer</div>
            <div style="font-size:20px; font-weight:bold; color:#1e293b; margin:4px 0;">Bs. <?= number_format(floatval($vAyer['total']), 2) ?></div>
            <div style="font-size:11px; color:#64748b;"><?= intval($vAyer['cant']) ?> ventas registradas</div>
            <div style="font-size:11px; font-weight:bold; margin-top:4px; color:<?= $diffAyer >= 0 ? '#16a34a' : '#dc2626' ?>;">
                <?= $diffAyer >= 0 ? '+' : '' ?>Bs. <?= number_format($diffAyer, 2) ?> vs hoy
            </div>
        </div>

        <div class="stat-card" style="padding:18px; border-left:4px solid #0284c7;">
            <div style="font-size:12px; color:#64748b;">📆 Últimos 7 Días</div>
            <div style="font-size:20px; font-weight:bold; color:#1e293b; margin:4px 0;">Bs. <?= number_format(floatval($vSemana['total']), 2) ?></div>
            <div style="font-size:11px; color:#64748b;"><?= intval($vSemana['cant']) ?> ventas en total</div>
            <div style="font-size:11px; color:#94a3b8; margin-top:2px;">$<?= number_format($tasa > 0 ? floatval($vSemana['total']) / $tasa : 0, 2) ?></div>
        </div>

        <div class="stat-card" style="padding:18px; border-left:4px solid #8b5cf6;">
            <div style="font-size:12px; color:#64748b;">📅 Este Mes</div>
            <div style="font-size:20px; font-weight:bold; color:#1e293b; margin:4px 0;">Bs. <?= number_format(floatval($vMes['total']), 2) ?></div>
            <div style="font-size:11px; color:#64748b;"><?= intval($vMes['cant']) ?> ventas totales</div>
            <div style="font-size:11px; color:#94a3b8; margin-top:2px;">$<?= number_format($tasa > 0 ? floatval($vMes['total']) / $tasa : 0, 2) ?></div>
        </div>
    </div>

    <!-- GRÁFICO DE BARRAS DE VENTAS (ÚLTIMOS 7 DÍAS) -->
    <div class="stat-card" style="padding:20px; margin-bottom:20px;">
        <h3 style="margin-top:0; color:#1e293b; font-size:15px; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📈 Comportamiento de Ventas (Últimos 7 Días)</h3>
        
        <div style="display:flex; align-items:flex-end; gap:8px; height:180px; padding:20px 10px 10px 10px; background:#fafafa; border-radius:6px; margin-top:12px;">
            <?php 
                $maxVal = max(array_column($diasVentas, 'total'));
                $maxVal = $maxVal > 0 ? $maxVal : 1;
                foreach($diasVentas as $d): 
                    $alturaPct = round(($d['total'] / $maxVal) * 100);
            ?>
            <div style="flex:1; display:flex; flex-direction:column; align-items:center; justify-content:flex-end; height:100%;">
                <div style="font-size:10px; color:#0284c7; font-weight:bold; margin-bottom:4px;"><?= $d['total'] > 0 ? 'Bs.' . number_format($d['total'], 0) : '' ?></div>
                <div style="width:100%; max-width:45px; background:linear-gradient(to top, #0284c7, #16a34a); border-radius:4px 4px 0 0; height:<?= max($alturaPct, 4) ?>%; transition:0.3s;" title="Bs. <?= number_format($d['total'], 2) ?>"></div>
                <div style="font-size:11px; color:#64748b; margin-top:6px; font-weight:bold;"><?= $d['dia'] ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- TABLAS DETALLADAS DE HOY -->
    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom:20px;">
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b; font-size:15px; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">🏆 Top Productos Más Vendidos Hoy</h3>
            <div class="table-wrap" style="overflow-x:auto; margin-top:10px;">
                <?php if (empty($topHoy)): ?>
                    <p style="color:#94a3b8; text-align:center; padding:30px; font-size:13px;">Sin registros de ventas para el día de hoy</p>
                <?php else: ?>
                    <table style="width:100%; border-collapse:collapse; font-size:13px;">
                        <thead>
                            <tr style="background:#f1f5f9; text-align:left;">
                                <th style="padding:8px;">Producto</th>
                                <th style="padding:8px; text-align:center;">Cant.</th>
                                <th style="padding:8px; text-align:right;">Total Bs.</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach($topHoy as $t): ?>
                            <tr style="border-bottom:1px solid #f1f5f9;">
                                <td style="padding:8px;"><b><?= htmlspecialchars($t['producto_nombre']) ?></b></td>
                                <td style="padding:8px; text-align:center;"><?= intval($t['cant']) ?></td>
                                <td style="padding:8px; text-align:right; font-weight:bold; color:#16a34a;">Bs. <?= number_format(floatval($t['total']), 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b; font-size:15px; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">💳 Pagos Recibidos Hoy por Método</h3>
            <div class="table-wrap" style="overflow-x:auto; margin-top:10px;">
                <?php if (empty($metodos)): ?>
                    <p style="color:#94a3b8; text-align:center; padding:30px; font-size:13px;">Sin pagos registrados para el día de hoy</p>
                <?php else: ?>
                    <table style="width:100%; border-collapse:collapse; font-size:13px;">
                        <thead>
                            <tr style="background:#f1f5f9; text-align:left;">
                                <th style="padding:8px;">Método de Pago</th>
                                <th style="padding:8px; text-align:center;">Trans.</th>
                                <th style="padding:8px; text-align:right;">Total Bs.</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach($metodos as $m): ?>
                            <tr style="border-bottom:1px solid #f1f5f9;">
                                <td style="padding:8px; text-transform:capitalize;"><b><?= htmlspecialchars($m['metodo']) ?></b></td>
                                <td style="padding:8px; text-align:center;"><?= intval($m['cant']) ?></td>
                                <td style="padding:8px; text-align:right; font-weight:bold; color:#0284c7;">Bs. <?= number_format(floatval($m['total']), 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- RESUMEN GENERAL DE ALERTAS E INDICADORES -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px;">
        <div class="stat-card" style="padding:18px; text-align:center;">
            <div style="font-size:12px; color:#64748b;">📦 Productos Sin Stock</div>
            <div style="font-size:26px; font-weight:bold; color:#dc2626; margin:6px 0;"><?= intval($sinStock['c']) ?></div>
            <div style="font-size:11px; color:#94a3b8;">Requieren reabastecimiento</div>
        </div>

        <div class="stat-card" style="padding:18px; text-align:center;">
            <div style="font-size:12px; color:#64748b;">⚠️ Productos con Stock Bajo</div>
            <div style="font-size:26px; font-weight:bold; color:#d97706; margin:6px 0;"><?= intval($stockBajo['c']) ?></div>
            <div style="font-size:11px; color:#94a3b8;">Por debajo del mínimo crítico</div>
        </div>

        <div class="stat-card" style="padding:18px; text-align:center;">
            <div style="font-size:12px; color:#64748b;">💳 Créditos / Deudores Pendientes</div>
            <div style="font-size:22px; font-weight:bold; color:#dc2626; margin:4px 0;"><?= intval($deudores['c']) ?> clientes</div>
            <div style="font-size:13px; font-weight:bold; color:#dc2626;">Bs. <?= number_format(floatval($deudores['t']), 2) ?></div>
        </div>

        <div class="stat-card" style="padding:18px; text-align:center;">
            <div style="font-size:12px; color:#64748b;">💵 Tasa BCV Actual</div>
            <div style="font-size:26px; font-weight:bold; color:#16a34a; margin:6px 0;">Bs. <?= number_format($tasa, 2) ?></div>
            <div style="font-size:11px; color:#94a3b8;">Referencia oficial activa</div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>