<?php
$page_title = '📝 Bitácora';
?>
<?php
session_start(); error_reporting(E_ALL); ini_set('display_errors', 0);
include 'conexion.php';
if (!isset($_SESSION['uid']) || ($_SESSION['urol']??'')!=='admin') { header('Location: index.php'); exit; }

$fDesde = $_GET['desde'] ?? date('Y-m-d', strtotime('-7 days'));
$fHasta = $_GET['hasta'] ?? date('Y-m-d');
$mod = $_GET['modulo'] ?? '';

$where = "WHERE DATE(created_at) BETWEEN :d AND :h";
$params = [':d'=>$fDesde, ':h'=>$fHasta];

if ($mod) { $where .= " AND modulo=:m"; $params[':m']=$mod; }

$logs = [];
$modulos = [];

try {
    $q = $conexion->prepare("SELECT * FROM bitacora {$where} ORDER BY id DESC LIMIT 1000");
    $q->execute($params);
    $logs = $q->fetchAll();

    $modulos = $conexion->query("SELECT DISTINCT modulo FROM bitacora WHERE modulo IS NOT NULL AND modulo != '' ORDER BY modulo")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $error_db = $e->getMessage();
}
?>

<?php include __DIR__ . '/sidebar.php'; ?>
<div class="contenedor" style="max-width:1200px">
<div class="flex-between mb-20"><h2 style="border-bottom:3px solid #ddd;padding-bottom:8px">📝 Bitácora del Sistema</h2><a href="index.php" class="btn">← Volver</a></div>

<?php if (isset($error_db)): ?>
<div style="background:#f8d7da; color:#721c24; padding:15px; border-radius:5px; margin-bottom:20px;"><b>Error BD:</b> <?php echo htmlspecialchars($error_db); ?></div>
<?php endif; ?>

<div class="tarjeta">
<form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
<div class="form-group"><label>Desde:</label><input type="date" name="desde" value="<?php echo htmlspecialchars($fDesde); ?>" class="form-control"></div>
<div class="form-group"><label>Hasta:</label><input type="date" name="hasta" value="<?php echo htmlspecialchars($fHasta); ?>" class="form-control"></div>
<div class="form-group"><label>Módulo:</label><select name="modulo" class="form-control"><option value="">Todos</option><?php foreach($modulos as $mm): ?><option value="<?php echo htmlspecialchars($mm); ?>" <?php echo $mod==$mm?'selected':''; ?>><?php echo htmlspecialchars($mm); ?></option><?php endforeach; ?></select></div>
<button type="submit" class="btn btn-blue">🔍 Filtrar</button>
</form></div>

<div class="tarjeta"><h3>📋 Actividad (<?php echo count($logs); ?>)</h3>
<div class="table-wrap"><table><thead><tr><th>Fecha</th><th>Usuario</th><th>Módulo</th><th>Acción</th><th>Descripción</th></tr></thead><tbody>
<?php if(count($logs)==0): ?><tr><td colspan="5" style="text-align:center;padding:20px;color:#888">Sin registros en este período</td></tr>
<?php else: foreach ($logs as $l): ?>
<tr>
<td style="font-size:11px"><?php echo date('d/m/Y H:i:s', strtotime($l['created_at'] ?? 'now')); ?></td>
<td><b><?php echo htmlspecialchars($l['usuario'] ?? 'Sistema'); ?></b></td>
<td><span class="badge badge-blue"><?php echo htmlspecialchars($l['modulo'] ?? 'General'); ?></span></td>
<td><?php echo htmlspecialchars($l['accion'] ?? ''); ?></td>
<td style="font-size:11px"><?php echo htmlspecialchars($l['descripcion'] ?? ''); ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
