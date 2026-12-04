<?php
/**
 * Ventrix v7.3 — Dashboard Avanzado
 */

$page_title = '📈 Panel de Control · Ventrix';
$periodo = $_GET['periodo'] ?? 'mes';
switch ($periodo) {
    case 'hoy': 
        $fdesde = date('Y-m-d'); 
        $fhasta = date('Y-m-d 23:59:59'); 
        $etiqueta = 'Hoy'; 
        break;
    case 'ayer': 
        $fdesde = date('Y-m-d', strtotime('-1 day')); 
        $fhasta = date('Y-m-d 23:59:59', strtotime('-1 day')); 
        $etiqueta = 'Ayer'; 
        break;
    case 'semana': 
        $fdesde = date('Y-m-d', strtotime('monday this week')); 
        $fhasta = date('Y-m-d 23:59:59'); 
        $etiqueta = 'Esta Semana'; 
        break;
    case 'mes_ant': 
        $fdesde = date('Y-m-01', strtotime('-1 month')); 
        $fhasta = date('Y-m-t 23:59:59', strtotime('-1 month')); 
        $etiqueta = 'Mes Anterior'; 
        break;
    default: 
        $fdesde = date('Y-m-01'); 
        $fhasta = date('Y-m-t 23:59:59'); 
        $etiqueta = 'Este Mes'; 
        break;
}

$fdesde_ant = date('Y-m-d', strtotime(($periodo == 'semana' ? '-7 days' : ($periodo == 'mes' ? '-1 month' : ($periodo == 'mes_ant' ? '-2 months' : '-1 month'))), strtotime($fdesde)));
$fhasta_ant = date('Y-m-d', strtotime($fdesde) - 1);
$fhasta_ant_s = date('Y-m-d H:i:s', strtotime($fdesde) - 1);

error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

// Verificación de autenticación
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
$urol = $_SESSION['urol'] ?? $_SESSION['rol'] ?? '';
$esAdmin = $urol === 'admin';

if (!$uid) { 
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.0;
$mes = date('Y-m-01 00:00:00');

// Función helper para ejecutar y obtener valor único de PDO
function fetchSingleValue($conexion, $sql, $params = []) {
    $stmt = $conexion->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

// Métricas Financieras Principales
$vMes    = floatval(fetchSingleValue($conexion, "SELECT COALESCE(SUM(total_bs),0) FROM ventas WHERE anulada=0 AND created_at BETWEEN :d1 AND :d2", [':d1'=>$fdesde, ':d2'=>$fhasta]));
$vMesAnt = floatval(fetchSingleValue($conexion, "SELECT COALESCE(SUM(total_bs),0) FROM ventas WHERE anulada=0 AND created_at BETWEEN :d1 AND :d2", [':d1'=>$fdesde_ant, ':d2'=>$fhasta_ant_s]));
$cMes    = floatval(fetchSingleValue($conexion, "SELECT COALESCE(SUM(total_bs),0) FROM compras WHERE created_at BETWEEN :d1 AND :d2", [':d1'=>$fdesde, ':d2'=>$fhasta]));
$mMes    = floatval(fetchSingleValue($conexion, "SELECT COALESCE(SUM(perdida_bs),0) FROM mermas WHERE created_at BETWEEN :d1 AND :d2", [':d1'=>$fdesde, ':d2'=>$fhasta]));

// Costo de la Mercancía Vendida (CMV)
$cmv = floatval(fetchSingleValue($conexion, "SELECT COALESCE(SUM(vi.cantidad * COALESCE(p.costo_bs,0)),0) FROM ventas_items vi INNER JOIN ventas v ON vi.venta_id=v.id LEFT JOIN productos p ON vi.producto_id=p.id WHERE v.anulada=0 AND v.created_at BETWEEN :d1 AND :d2", [':d1'=>$fdesde, ':d2'=>$fhasta]));

// Gastos del mes
$gastosMes = floatval(fetchSingleValue($conexion, "SELECT COALESCE(SUM(monto_bs),0) FROM gastos WHERE created_at BETWEEN :d1 AND :d2 ", [':d1'=>$fdesde, ':d2'=>$fhasta]));

$gB = $vMes - $cmv;
$gN = $vMes - $cmv - $mMes - $gastosMes;

$trans = intval(fetchSingleValue($conexion, "SELECT COUNT(*) FROM ventas WHERE created_at BETWEEN :d1 AND :d2 AND anulada=0", [':d1'=>$fdesde, ':d2'=>$fhasta]));
$cred = $conexion->query("SELECT COUNT(*) as t, COALESCE(SUM(monto_bs - abonado_bs), 0) as p FROM creditos WHERE estado IN('pendiente','parcial')")->fetch(PDO::FETCH_ASSOC);

// Ventas últimos 30 días: consulta única para evitar 30 round-trips a la BD
$v30 = [];
$ventasPorDia = [];
$start30 = date('Y-m-d', strtotime('-29 days'));
$end30 = date('Y-m-d 23:59:59');

try {
    $stmtV30 = $conexion->prepare("SELECT DATE(created_at) AS fecha, COALESCE(SUM(total_bs), 0) AS total FROM ventas WHERE anulada = 0 AND created_at BETWEEN :start AND :end GROUP BY DATE(created_at)");
    $stmtV30->execute([':start' => $start30, ':end' => $end30]);
    foreach ($stmtV30->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $ventasPorDia[$row['fecha']] = floatval($row['total']);
    }
} catch (Exception $e) {
    $ventasPorDia = [];
}

for ($i = 29; $i >= 0; $i--) {
    $dia = date('Y-m-d', strtotime("-{$i} days"));
    $v30[] = [
        "fecha" => date('d/m', strtotime($dia)),
        "total" => floatval($ventasPorDia[$dia] ?? 0)
    ];
}

// Alertas de Stock y Deudas
$agotados = intval($conexion->query("SELECT COUNT(*) FROM productos WHERE stock <= 0")->fetchColumn());

$stockCriticoVal = function_exists('obtenerStockCritico') ? obtenerStockCritico() : 5;
$alertasStmt = $conexion->prepare("SELECT id, nombre, stock FROM productos WHERE stock <= :s AND stock > 0 ORDER BY stock ASC LIMIT 10");
$alertasStmt->execute([':s' => $stockCriticoVal]);
$alertas = $alertasStmt->fetchAll(PDO::FETCH_ASSOC);

$deudas = $conexion->query("SELECT id, cliente, monto_bs, abonado_bs, DATEDIFF(NOW(), created_at) as dias FROM creditos WHERE estado IN('pendiente','parcial') AND DATEDIFF(NOW(), created_at) >= 7 ORDER BY dias DESC")->fetchAll(PDO::FETCH_ASSOC);
$top = $conexion->query("SELECT producto_nombre, SUM(cantidad) as total FROM ventas_items vi INNER JOIN ventas v ON vi.venta_id = v.id WHERE v.created_at >= '{$mes}' AND v.anulada = 0 GROUP BY producto_nombre ORDER BY total DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$prods = $conexion->query("SELECT * FROM productos ORDER BY nombre ASC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);

// Métodos de pago
$mp = ["efectivo" => 0, "tarjeta" => 0, "pago_movil" => 0, "transferencia" => 0];
try {
    $stmtMp = $conexion->prepare("SELECT COALESCE(SUM(case when vp.metodo='efectivo' then vp.monto_bs else 0 end),0) as efectivo, COALESCE(SUM(case when vp.metodo='tarjeta' then vp.monto_bs else 0 end),0) as tarjeta, COALESCE(SUM(case when vp.metodo='pago_movil' then vp.monto_bs else 0 end),0) as pago_movil, COALESCE(SUM(case when vp.metodo='transferencia' then vp.monto_bs else 0 end),0) as transferencia FROM ventas_pagos vp JOIN ventas v ON vp.venta_id=v.id WHERE v.anulada=0 AND v.created_at BETWEEN :d1 AND :d2");
    $stmtMp->execute([':d1' => $fdesde, ':d2' => $fhasta]);
    $resMp = $stmtMp->fetch(PDO::FETCH_ASSOC);
    if ($resMp) {
        $mp = $resMp;
    }
} catch (Exception $e) {
    // Manejo de excepción silencioso con valores por defecto
}

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px"><h2 style="margin:0;border:none;padding:0">📊 Panel de Control <span style="font-size:14px;opacity:.7">(<?= $etiqueta ?>)</span></h2><div style="display:flex;gap:6px;flex-wrap:wrap"><a href="?periodo=hoy" class="btn btn-sm <?= $periodo=='hoy'?'btn-purple':'' ?>">Hoy</a><a href="?periodo=ayer" class="btn btn-sm <?= $periodo=='ayer'?'btn-purple':'' ?>">Ayer</a><a href="?periodo=semana" class="btn btn-sm <?= $periodo=='semana'?'btn-purple':'' ?>">Semana</a><a href="?periodo=mes" class="btn btn-sm <?= $periodo=='mes'?'btn-purple':'' ?>">Este Mes</a><a href="?periodo=mes_ant" class="btn btn-sm <?= $periodo=='mes_ant'?'btn-purple':'' ?>">Mes Ant.</a><button class="btn btn-sm" onclick="window.print()">🖨️ PDF</button></div></div>
        <div style="display:flex; gap:8px; flex-wrap:wrap">
            <a href="index.php" class="btn">← Volver</a>
            <a href="reportes.php" class="btn btn-blue">📊 Reportes</a>
            <button onclick="recalcularPreciosUSD()" class="btn btn-purple">💱 Recalcular USD</button>
        </div>
    </div>

    <!-- Banner dinámico de notificaciones -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <!-- RESUMEN DE ESTADÍSTICAS -->
    <div class="stats-row" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">💰 Ventas Mes</div>
            <div class="stat-value text-green" style="font-size:18px; font-weight:bold;">Bs. <?= number_format($vMes, 2) ?> <?php $tv=$vMesAnt>0?round(($vMes-$vMesAnt)/$vMesAnt*100,1):0; ?><span style="font-size:13px;color:<?= $tv>=0?'#16a34a':'#dc2626' ?>"><?= $tv>=0?'↑':'↓' ?> <?= abs($tv) ?>%</span></div>
            <div style="font-size:11px; color:#94a3b8;">$<?= number_format($tasa > 0 ? $vMes / $tasa : 0, 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px; border-left:4px solid #16a34a;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">📊 Ingreso Bruto</div>
            <div class="stat-value text-green" style="font-size:18px; font-weight:bold;">Bs. <?= number_format($gB, 2) ?></div>
            <div style="font-size:11px; color:#94a3b8;">$<?= number_format($tasa > 0 ? $gB / $tasa : 0, 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">📥 Compras Mes</div>
            <div class="stat-value text-blue" style="font-size:18px; font-weight:bold;">Bs. <?= number_format($cMes, 2) ?></div>
            <div style="font-size:11px; color:#94a3b8;">$<?= number_format($tasa > 0 ? $cMes / $tasa : 0, 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">🗑️ Mermas Mes</div>
            <div class="stat-value text-red" style="font-size:18px; font-weight:bold;">Bs. <?= number_format($mMes, 2) ?></div>
            <div style="font-size:11px; color:#94a3b8;">$<?= number_format($tasa > 0 ? $mMes / $tasa : 0, 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">💸 Gastos Mes</div>
            <div class="stat-value text-orange" style="font-size:18px; font-weight:bold; color:#f59e0b;">Bs. <?= number_format($gastosMes, 2) ?></div>
            <div style="font-size:11px; color:#94a3b8;">$<?= number_format($tasa > 0 ? $gastosMes / $tasa : 0, 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">📈 Ganancia Bruta</div>
            <div class="stat-value" style="font-size:18px; font-weight:bold; color:#8b5cf6;">Bs. <?= number_format($gB, 2) ?></div>
            <div style="font-size:11px; color:#94a3b8;">$<?= number_format($tasa > 0 ? $gB / $tasa : 0, 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px; border-left:4px solid #8b5cf6;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">💎 Ganancia NETA (<?= $etiqueta ?>)</div>
            <div class="stat-value" style="font-size:18px; font-weight:bold; color:#7c3aed;">Bs. <?= number_format($gN, 2) ?></div>
            <div style="font-size:11px; color:#94a3b8;">$<?= number_format($tasa > 0 ? $gN / $tasa : 0, 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px;">🛒 Transacciones</div>
            <div class="stat-value" style="font-size:18px; font-weight:bold;"><?= $trans ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">📋 Por Cobrar</div>
            <div class="stat-value text-red" style="font-size:18px; font-weight:bold;">Bs. <?= number_format($cred['p'] ?? 0, 2) ?></div>
            <div style="font-size:11px; color:#94a3b8;">$<?= number_format($tasa > 0 ? ($cred['p'] ?? 0) / $tasa : 0, 2) ?></div>
        </div>
    </div>

    <!-- SECCIÓN DE GRÁFICOS Y TABLAS -->
    <div style="display:grid; grid-template-columns: 2.8fr 1.2fr; gap:20px; align-items:start;">
        <div>
            <div class="stat-card" style="padding:20px; margin-bottom:20px;">
                <h3 style="margin-top:0; color:#1e293b; font-size:15px; border-bottom:1px solid #f1f5f9; padding-bottom:8px;">📈 Ventas Últimos 7 Días (Bs.)</h3>
                <div style="position:relative; height:240px;">
                    <canvas id="cv"></canvas>
                </div>
            </div>

            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:15px; margin-bottom:20px;">
                <div class="stat-card" style="padding:15px;margin-top:15px"><h3 style="margin-top:0;font-size:14px">💳 Metodos de Pago</h3><div style="position:relative;height:200px"><canvas id="cm"></canvas></div></div>
<div class="stat-card" style="padding:15px;">
                    <h3 style="margin-top:0; color:#1e293b; font-size:14px;">📊 Resumen Financiero</h3>
                    <div style="position:relative; height:200px;">
                        <canvas id="cr"></canvas>
                    </div>
                </div>
                <div class="stat-card" style="padding:15px;">
                    <h3 style="margin-top:0; color:#1e293b; font-size:14px;">📦 Top Productos</h3>
                    <div style="position:relative; height:200px;">
                        <canvas id="ct"></canvas>
                    </div>
                </div>
            </div>

            <!-- MARGENES POR PRODUCTO -->
            <div class="stat-card" style="padding:20px;">
                <h3 style="margin-top:0; color:#1e293b; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📋 Márgenes por Producto</h3>
                <div class="table-wrap" style="overflow-x:auto; max-height:350px;">
                    <table style="width:100%; border-collapse:collapse; font-size:12px;">
                        <thead>
                            <tr style="background:#f1f5f9; text-align:left;">
                                <th style="padding:8px;">Producto</th>
                                <th style="padding:8px;">Costo Bs.</th>
                                <th style="padding:8px;">Venta Bs.</th>
                                <th style="padding:8px;">Margen Bs.</th>
                                <th style="padding:8px;">% Margen</th>
                                <th style="padding:8px;">Stock</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($prods as $p): 
                            $cu = function_exists('costoEfectivo') ? costoEfectivo($p) : floatval($p['costo_bs'] ?? 0);
                            $pu = function_exists('precioVentaEfectivo') ? precioVentaEfectivo($p, $tasa) : floatval($p['precio_bs'] ?? 0);
                            $mg = $pu - $cu;
                            $pc = $cu > 0 ? ($mg / $cu) * 100 : 0;
                            $colorCls = $mg >= 0 ? 'color:#16a34a;' : 'color:#dc2626;';
                            $cuUsd = floatval($p['costo_usd'] ?? 0);
                            $puUsd = floatval($p['precio_usd'] ?? 0);
                        ?>
                            <tr style="border-bottom:1px solid #f1f5f9;">
                                <td style="padding:8px;">
                                    <b><?= htmlspecialchars($p['nombre']) ?></b>
                                    <?= $puUsd > 0 ? ' <small style="color:#16a34a;">($' . number_format($puUsd, 2) . ')</small>' : '' ?>
                                </td>
                                <td style="padding:8px;">
                                    Bs. <?= number_format($cu, 2) ?>
                                    <?= $cuUsd > 0 ? ' <small style="color:#0284c7;">($' . number_format($cuUsd, 2) . ')</small>' : '' ?>
                                </td>
                                <td style="padding:8px;">Bs. <?= number_format($pu, 2) ?></td>
                                <td style="padding:8px; font-weight:bold; <?= $colorCls ?>">
                                    <?= $mg >= 0 ? '+' : '' ?>Bs. <?= number_format($mg, 2) ?>
                                </td>
                                <td style="padding:8px; <?= $colorCls ?>"><?= number_format($pc, 1) ?>%</td>
                                <td style="padding:8px;"><?= intval($p['stock']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- PANEL DE ALERTAS DERECHO -->
        <div class="stat-card" style="padding:15px; background:#fafafa;">
            <h3 style="margin-top:0; color:#1e293b; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">🔔 Alertas y Pendientes</h3>
            
            <h4 style="font-size:12px; color:#64748b; margin:12px 0 6px 0;">📉 Stock Bajo</h4>
            <?php if (count($alertas) === 0): ?>
                <p style="font-size:12px; color:#16a34a; margin:0 0 10px 0;">✅ Todo en niveles óptimos</p>
            <?php else: foreach ($alertas as $a): ?>
                <div style="padding:6px 10px; background:#fefce8; border:1px solid #fef08a; border-radius:4px; margin-bottom:6px; font-size:12px; display:flex; justify-content:space-between; align-items:center;">
                    <span style="color:#854d0e;"><b><?= htmlspecialchars($a['nombre']) ?></b></span>
                    <span style="background:#fef08a; color:#854d0e; padding:2px 6px; border-radius:4px; font-size:10px; font-weight:bold;"><?= $a['stock'] ?> und</span>
                </div>
            <?php endforeach; endif; ?>

            <h4 style="font-size:12px; color:#64748b; margin:16px 0 6px 0;">⚠️ Agotados</h4>
            <p style="font-size:12px; font-weight:bold; color:<?= $agotados > 0 ? '#dc2626' : '#16a34a' ?>; margin:0 0 10px 0;">
                <?= $agotados > 0 ? '❌ ' . $agotados . ' producto(s) sin existencias' : '✅ Sin productos agotados' ?>
            </p>

            <h4 style="font-size:12px; color:#64748b; margin:16px 0 6px 0;">📋 Créditos Vencidos (>7 Días)</h4>
            <?php if (count($deudas) === 0): ?>
                <p style="font-size:12px; color:#16a34a; margin:0;">✅ Cuentas por cobrar al día</p>
            <?php else: foreach ($deudas as $dv): 
                $saldoDv = floatval($dv['monto_bs']) - floatval($dv['abonado_bs']);
            ?>
                <div style="padding:6px 10px; background:#fef2f2; border:1px solid #fecaca; border-radius:4px; margin-bottom:6px; font-size:12px; display:flex; justify-content:space-between; align-items:center;">
                    <div>
                        <b style="color:#991b1b;"><?= htmlspecialchars($dv['cliente']) ?></b><br>
                        <span style="color:#b91c1c; font-size:11px;">Bs. <?= number_format($saldoDv, 2) ?></span>
                    </div>
                    <span style="background:#fca5a5; color:#7f1d1d; padding:2px 6px; border-radius:4px; font-size:10px; font-weight:bold;"><?= $dv['dias'] ?>d</span>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-zoom@2.0.1"></script>
<script src="https://cdn.jsdelivr.net/npm/hammerjs@2.0.8"></script>
<script>
function showMsg(text, type) {
    var msgDiv = document.getElementById('status-msg');
    msgDiv.textContent = text;
    msgDiv.style.display = 'block';
    msgDiv.style.background = (type === 'success') ? '#f0fdf4' : '#fef2f2';
    msgDiv.style.color = (type === 'success') ? '#15803d' : '#b91c1c';
    msgDiv.style.border = '1px solid ' + ((type === 'success') ? '#bbf7d0' : '#fecaca');
    window.scrollTo({ top: 0, behavior: 'smooth' });
    setTimeout(function() { msgDiv.style.display = 'none'; }, 3500);
}

async function recalcularPreciosUSD() {
    if (!confirm('¿Desea recalcular los precios en Bolívares de los productos anclados al USD con la tasa BCV actual (Bs. <?= number_format($tasa, 2) ?>)?')) {
        return;
    }

    try {
        var fd = new FormData();
        fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
        var r = await fetch('recalcular_precios_usd.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) {
            showMsg('✅ Se actualizaron ' + (d.actualizados || 0) + ' productos con éxito', 'success');
            setTimeout(function() { location.reload(); }, 1200);
        } else {
            showMsg('❌ ' + (d.message || 'Error al recalcular precios'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de comunicación con el servidor', 'error');
    }
}

new Chart(document.getElementById('cm'),{type:'doughnut',data:{labels:['Efectivo','Tarjeta','Pago Movil','Transferencia'],datasets:[{data:[<?=$mp['efectivo']??0?>,<?=$mp['tarjeta']??0?>,<?=$mp['pago_movil']??0?>,<?=$mp['transferencia']??0?>],backgroundColor:['#16a34a','#3b82f6','#f59e0b','#8b5cf6'],borderWidth:2,borderColor:'var(--bg-card)'}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{color:'var(--text-secondary)',padding:15}},tooltip:{callbacks:{label:function(c){return'Bs. '+c.parsed.toLocaleString('es-VE',{minimumFractionDigits:2})}}}}}});
// Inicialización de gráficos Chart.js
new Chart(document.getElementById('cv'), {
    type: 'line',
    data: {
        labels: <?= json_encode(array_column($v30, 'fecha')) ?>,
        datasets: [{
            label: 'Ventas (Bs.)',
            data: <?= json_encode(array_column($v30, 'total')) ?>,
            borderColor: '#16a34a',
            backgroundColor: 'rgba(22, 163, 74, 0.1)',
            borderWidth: 2,
            fill: true,
            tension: 0.3
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } }
    }
});

new Chart(document.getElementById('cr'), {
    type: 'bar',
    data: {
        labels: ['Ventas', 'CMV', 'Mermas', 'Gastos', 'Gan. Neta'],
        datasets: [{
            data: [<?= $vMes ?>, <?= $cmv ?>, <?= $mMes ?>, <?= $gastosMes ?>, <?= $gN ?>],
            backgroundColor: ['#16a34a', '#eab308', '#dc2626', '#f59e0b', '#8b5cf6'],
            borderRadius: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } }
    }
});

new Chart(document.getElementById('ct'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_map(function($x) { return mb_substr($x['producto_nombre'], 0, 14); }, $top)) ?>,
        datasets: [{
            data: <?= json_encode(array_column($top, 'total')) ?>,
            backgroundColor: '#0284c7',
            borderRadius: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        indexAxis: 'y',
        plugins: { legend: { display: false } }
    }
});
</script>

<?php include __DIR__ . '/footer.php'; ?>