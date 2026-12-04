<?php
/**
 * Ventrix v6.1 — Proveedores (CORREGIDO: sin subconsultas frágiles)
 */
session_start(); error_reporting(E_ALL); ini_set('display_errors', 0);
include 'conexion.php'; include 'helpers.php';
if (!verificarAdmin(false)) { header('Location: index.php'); exit; }
$tasa = obtenerTasa();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion==='crear') {
            $conexion->prepare("INSERT INTO proveedores (nombre,rif,telefono,direccion,contacto,notas) VALUES (:n,:r,:t,:d,:c,:no)")
              ->execute([':n'=>trim($_POST['nombre']),':r'=>trim($_POST['rif']??''),':t'=>trim($_POST['telefono']??''),':d'=>trim($_POST['direccion']??''),':c'=>trim($_POST['contacto']??''),':no'=>trim($_POST['notas']??'')]);
            registrarBitacora('Nuevo Proveedor','proveedores',$_POST['nombre']);
            echo json_encode(["success"=>true]); exit;
        }
        if ($accion==='eliminar') { $conexion->prepare("DELETE FROM proveedores WHERE id=:i")->execute([':i'=>intval($_POST['id'])]); echo json_encode(["success"=>true]); exit; }
        if ($accion==='pagar') {
            registrarBitacora('Pago Proveedor','proveedores',"Bs.".number_format(floatval($_POST['monto']),2)." a #".intval($_POST['proveedor_id']));
            echo json_encode(["success"=>true,"message"=>"Usa Cuentas por Pagar para gestionar pagos"]); exit;
        }
    } catch (Exception $e) { echo json_encode(["success"=>false,"message"=>$e->getMessage()]); exit; }
}
// Consulta simple sin subconsultas frágiles
$provs = $conexion->query("SELECT * FROM proveedores ORDER BY nombre")->fetchAll();
// Calcular deuda y compras en PHP
foreach($provs as &$p){
    try {
        $d = $conexion->prepare("SELECT COALESCE(SUM(total_bs),0) as deuda, COUNT(*) as compras FROM compras WHERE proveedor = :n");
        $d->execute([':n'=>$p['nombre']]);
        $r = $d->fetch();
        $p['deuda'] = floatval($r['deuda'] ?? 0);
        $p['compras'] = intval($r['compras'] ?? 0);
    } catch(Exception $e) {
        $p['deuda'] = 0; $p['compras'] = 0;
    }
} unset($p);
$totalDeuda = array_sum(array_column($provs,'deuda'));
?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>🏢 Proveedores</title><link rel="stylesheet" href="estilos.css">
<?php if(file_exists('estilos_dinamico.css')): ?><link rel="stylesheet" href="estilos_dinamico.css"><?php endif; ?></head><body>
<div class="contenedor" style="max-width:1200px">
<div class="flex-between mb-20"><h2 style="border-bottom:3px solid #ddd;padding-bottom:8px">🏢 Proveedores</h2><a href="index.php" class="btn">← Volver</a></div>
<div class="stats-row">
<div class="stat-card"><div class="stat-label">Total</div><div class="stat-value"><?php echo count($provs); ?></div></div>
<div class="stat-card"><div class="stat-label">Cuentas por Pagar</div><div class="stat-value text-red">Bs.<?php echo number_format($totalDeuda,2); ?></div></div>
</div>
<div class="grid-2">
<div class="tarjeta"><h3>➕ Nuevo Proveedor</h3>
<div class="form-group"><label>Nombre:</label><input type="text" id="nom" class="form-control form-control-lg" required></div>
<div class="form-group"><label>RIF:</label><input type="text" id="rif" class="form-control form-control-lg"></div>
<div class="form-group"><label>Teléfono:</label><input type="text" id="tel" class="form-control form-control-lg"></div>
<div class="form-group"><label>Contacto:</label><input type="text" id="con" class="form-control form-control-lg"></div>
<div class="form-group"><label>Dirección:</label><input type="text" id="dir" class="form-control form-control-lg"></div>
<div class="form-group"><label>Notas:</label><textarea id="not" class="form-control form-control-lg" rows="2"></textarea></div>
<button class="btn btn-green btn-block btn-lg" onclick="crear()">💾 Guardar</button>
</div>
<div class="tarjeta"><h3>📋 Listado</h3>
<div class="table-wrap"><table><thead><tr><th>#</th><th>Nombre</th><th>Teléfono</th><th>Compras</th><th>Deuda</th><th>Acciones</th></tr></thead><tbody>
<?php if (count($provs)==0): ?><tr><td colspan="6" style="text-align:center;padding:20px;color:#888">Sin proveedores</td></tr>
<?php else: foreach ($provs as $p): ?>
<tr><td><b>#<?php echo $p['id']; ?></b></td><td><b><?php echo htmlspecialchars($p['nombre']); ?></b><br><small><?php echo htmlspecialchars($p['contacto']); ?></small></td>
<td><?php echo htmlspecialchars($p['telefono']); ?></td>
<td style="text-align:center"><?php echo $p['compras']; ?></td>
<td style="color:#e74c3c;font-weight:bold">Bs.<?php echo number_format($p['deuda'],2); ?></td>
<td>
<button class="btn btn-sm btn-purple" onclick="pagar(<?php echo $p['id']; ?>)" title="Pagar">💵</button>
<button class="btn btn-sm btn-red" onclick="eliminar(<?php echo $p['id']; ?>)" title="Eliminar">🗑</button>
</td></tr>
<?php endforeach; endif; ?></tbody></table></div></div></div>
</div>
<script>
var csrfToken = <?php echo json_encode(obtenerCSRFToken()); ?>;
var ventrixFetch = window.fetch;
window.fetch = function(url, options) { if (options && options.body instanceof FormData) options.body.append('csrf_token', csrfToken); return ventrixFetch(url, options); };
function crear(){var fd=new FormData();fd.append('accion','crear');
['nom','rif','tel','con','dir','not'].forEach(function(k,i){var v=document.getElementById(k).value;var keys=['nombre','rif','telefono','contacto','direccion','notas'];fd.append(keys[i],v)});
fetch('proveedores.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)location.reload();else alert(d.message)})}
function eliminar(id){if(!confirm('Eliminar proveedor?'))return;var fd=new FormData();fd.append('accion','eliminar');fd.append('id',id);
fetch('proveedores.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)location.reload()})}
function pagar(id){var m=prompt('Monto a abonar (Bs.):');if(!m)return;var fd=new FormData();fd.append('accion','pagar');fd.append('proveedor_id',id);fd.append('monto',m);
fetch('proveedores.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{alert(d.message||'OK');location.reload()})}
</script></body></html>
