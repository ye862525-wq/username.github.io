<?php
$page_title = '💵 Cajas Simultáneas · Ventrix';
?>
<?php
/**
 * Ventrix v6.0 — Cajas Simultáneas / Múltiples Turnos
 */
session_start(); require_once 'conexion.php';
if (!isset($_SESSION['uid']) || ($_SESSION['urol']??'')!=='admin') { header('Location: index.php'); exit; }

$cajas = $conexion->query("SELECT c.*, u.nombre as usuario_nombre FROM cierres_caja c LEFT JOIN usuarios u ON c.usuario_id=u.id ORDER BY c.abierto_at DESC LIMIT 50")->fetchAll();
$abiertas = array_filter($cajas, fn($c)=>$c['estado']=='abierto');
?>

<?php include __DIR__ . '/sidebar.php'; ?>
<div class="contenedor"><div class="flex-between mb-20">
<h2>💵 Control de Cajas Simultáneas</h2><a href="index.php" class="btn">← Volver</a></div>

<div class="stats-row">
<div class="stat-card"><div class="stat-label">Cajas Abiertas</div><div class="stat-value"><?=count($abiertas)?></div></div>
<div class="stat-card"><div class="stat-label">Total Efectivo</div><div class="stat-value text-green">Bs.<?=number_format(array_sum(array_map(fn($c)=>floatval($c['contado_efectivo_bs']??0),$abiertas)),2)?></div></div>
<div class="stat-card"><div class="stat-label">Total Tarjeta</div><div class="stat-value">Bs.<?=number_format(array_sum(array_map(fn($c)=>floatval($c['contado_tarjeta_bs']??0),$abiertas)),2)?></div></div>
<div class="stat-card"><div class="stat-label">Total Pago Móvil</div><div class="stat-value" style="color:#b08ce6">Bs.<?=number_format(array_sum(array_map(fn($c)=>floatval($c['contado_pm_bs']??0),$abiertas)),2)?></div></div>
</div>

<div class="table-wrap"><table><thead><tr><th>#</th><th>Usuario</th><th>Apertura</th><th>Efectivo</th><th>Tarjeta</th><th>Pago Móvil</th><th>Estado</th><th>Turno (h)</th></tr></thead><tbody>
<?php foreach($cajas as $c): $abierto = strtotime($c['abierto_at']); $cerrado = $c['cerrado_at']?strtotime($c['cerrado_at']):time(); $horas=round(($cerrado-$abierto)/3600,1); ?>
<tr><td>#<?=$c['id']?></td><td><b><?=htmlspecialchars($c['usuario_nombre']??'—')?></b></td>
<td><?=date('d/m/Y H:i',strtotime($c['abierto_at']))?></td>
<td>Bs.<?=number_format($c['contado_efectivo_bs']??0,2)?></td><td>Bs.<?=number_format($c['contado_tarjeta_bs']??0,2)?></td>
<td>Bs.<?=number_format($c['contado_pm_bs']??0,2)?></td>
<td><span class="badge <?=$c['estado']=='abierto'?'badge-green':'badge-gray'?>"><?=$c['estado']?></span></td>
<td><?=$horas?>h</td></tr>
<?php endforeach; ?></tbody></table></div>

<?php if(count($abiertas)>1): ?>
<div class="card mt-20" style="border:2px solid #f39c12"><h3>⚠️ Atención</h3>
<p style="color:#f39c12">Hay <b><?=count($abiertas)?></b> cajas abiertas simultáneamente. Asegúrate de que no haya solapamiento de turnos.</p></div>
<?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
