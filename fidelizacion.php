<?php
/**
 * Ventrix v6.0 — Sistema de Fidelización (Puntos + Canje)
 */
session_start(); require_once 'conexion.php';
if (!isset($_SESSION['uid'])) { header('Location: index.php'); exit; }

$cfg = $conexion->query("SELECT puntos_activo, puntos_por_bs, puntos_valor_bs FROM config LIMIT 1")->fetch();

if ($_POST['accion'] === 'config') {
    header('Content-Type: application/json');
    $conexion->prepare("UPDATE config SET puntos_activo=:a, puntos_por_bs=:pb, puntos_valor_bs=:pv WHERE id=1")
        ->execute([':a'=>intval($_POST['activo']??0),':pb'=>floatval($_POST['por_bs']??0),':pv'=>floatval($_POST['valor']??0)]);
    echo json_encode(['success'=>true]); exit;
}
if ($_POST['accion'] === 'canjear') {
    header('Content-Type: application/json');
    $cid=intval($_POST['cliente_id']); $puntos=intval($_POST['puntos']);
    $cli=db("SELECT * FROM clientes WHERE id=:id FOR UPDATE", [':id'=>$cid])->fetch();
    if($cli['puntos'] < $puntos) { echo json_encode(['success'=>false,'message'=>'Puntos insuficientes']); exit; }
    $conexion->prepare("UPDATE clientes SET puntos=puntos-:p WHERE id=:id")->execute([':p'=>$puntos,':id'=>$cid]);
    $conexion->prepare("INSERT INTO puntos_historial (cliente_id, puntos, tipo, notas) VALUES (:c,:p,'usa',:n)")
        ->execute([':c'=>$cid,':p'=>-$puntos,':n'=>"Canje en caja"]);
    $valor = floatval($cfg['puntos_valor_bs'])*$puntos;
    registrarBitacora('Canje '.$puntos.' pts','fidelizacion',"Cliente #{$cid} — Bs.{$valor}");
    echo json_encode(['success'=>true,'valor_bs'=>$valor]); exit;
}
if ($_POST['accion'] === 'ajustar') {
    header('Content-Type: application/json');
    $cid=intval($_POST['cliente_id']); $puntos=intval($_POST['puntos']); $tipo=$_POST['tipo'];
    $conexion->prepare("UPDATE clientes SET puntos=puntos".($tipo=='sumar'?'+':'-').":p WHERE id=:id")->execute([':p'=>$puntos,':id'=>$cid]);
    $conexion->prepare("INSERT INTO puntos_historial (cliente_id, puntos, tipo, notas) VALUES (:c,:p,:t,:n)")
        ->execute([':c'=>$cid,':p'=>$tipo=='sumar'?$puntos:-$puntos,':t'=>'ajuste',':n'=>$_POST['notas']??'Ajuste manual']);
    echo json_encode(['success'=>true]); exit;
}
$clientes = $conexion->query("SELECT id, nombre, telefono, puntos FROM clientes WHERE puntos > 0 ORDER BY puntos DESC")->fetchAll();
$historial = $conexion->query("SELECT ph.*, c.nombre as cliente_nombre FROM puntos_historial ph JOIN clientes c ON ph.cliente_id=c.id ORDER BY ph.created_at DESC LIMIT 50")->fetchAll();
?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>⭐ Fidelización · Ventrix</title>
<link rel="stylesheet" href="estilos.css"><style>
.stars{color:#f1c40f;font-size:20px}
</style></head><body>
<div class="contenedor"><div class="flex-between mb-20">
<h2>⭐ Programa de Fidelización</h2><a href="index.php" class="btn">← Volver</a></div>

<div class="grid-2">
<div class="card"><h3>⚙️ Configuración</h3>
<label class="chk-label"><input type="checkbox" id="cfg-activo" <?=$cfg['puntos_activo']?'checked':''?>> Programa Activo</label>
<div class="form-group"><label>Puntos por Bs. en compra</label><input id="cfg-por-bs" type="number" class="form-control" value="<?=$cfg['puntos_por_bs']?>" step="0.001"></div>
<div class="form-group"><label>Valor de cada punto (Bs.)</label><input id="cfg-valor" type="number" class="form-control" value="<?=$cfg['puntos_valor_bs']?>" step="0.01"></div>
<button onclick="guardarConfig()" class="btn btn-green">💾 Guardar</button></div>

<div class="card"><h3>🎁 Canjear Puntos</h3>
<select id="canje-cliente" class="form-control mb-10"><?php foreach($clientes as $c): ?>
<option value="<?=$c['id']?>" data-puntos="<?=$c['puntos']?>"><?=htmlspecialchars($c['nombre'])?> — ⭐<?=$c['puntos']?> pts (Bs.<?=number_format($c['puntos']*floatval($cfg['puntos_valor_bs']),2)?>)</option><?php endforeach; ?></select>
<input id="canje-puntos" type="number" class="form-control mb-10" placeholder="Puntos a canjear" min="1">
<div style="font-size:13px;color:#888;margin-bottom:10px">Valor: Bs. <span id="canje-valor">0.00</span></div>
<label class="chk-label"><input type="checkbox" id="canje-pin"> Requerir PIN Admin</label>
<button onclick="canjear()" class="btn btn-yellow btn-block" style="margin-top:10px">🎁 Canjear Puntos</button></div>
</div>

<div class="card mt-20"><h3>👥 Clientes con Puntos</h3>
<div class="table-wrap"><table><thead><tr><th>Cliente</th><th>Teléfono</th><th>Puntos</th><th>Valor Bs.</th><th>Ajuste</th></tr></thead><tbody>
<?php foreach($clientes as $c): ?>
<tr><td><b><?=htmlspecialchars($c['nombre'])?></b></td><td><?=htmlspecialchars($c['telefono'])?></td>
<td class="stars">⭐ <?=number_format($c['puntos'])?></td>
<td>Bs.<?=number_format($c['puntos']*floatval($cfg['puntos_valor_bs']),2)?></td>
<td><div style="display:flex;gap:5px"><input type="number" id="aj-<?=$c['id']?>" class="form-control" placeholder="Pts" style="width:70px">
<button onclick="ajustar(<?=$c['id']?>,'sumar')" class="btn btn-sm btn-green">+</button>
<button onclick="ajustar(<?=$c['id']?>,'restar')" class="btn btn-sm btn-red">−</button></div></td></tr>
<?php endforeach; ?></tbody></table></div></div>

<div class="card mt-20"><h3>📋 Historial</h3>
<div class="table-wrap"><table><thead><tr><th>Cliente</th><th>Puntos</th><th>Tipo</th><th>Notas</th><th>Fecha</th></tr></thead><tbody>
<?php foreach($historial as $h): ?>
<tr><td><?=htmlspecialchars($h['cliente_nombre'])?></td><td style="color:<?=$h['puntos']>=0?'#2ecc71':'#e74c3c'?>"><?=$h['puntos']>=0?'+':''?><?=$h['puntos']?></td>
<td><span class="badge <?=$h['tipo']=='gana'?'badge-green':($h['tipo']=='usa'?'badge-yellow':'badge-blue')?>"><?=$h['tipo']?></span></td>
<td><?=htmlspecialchars($h['notas'])?></td><td><?=date('d/m/Y H:i',strtotime($h['created_at']))?></td></tr>
<?php endforeach; ?></tbody></table></div></div></div>
<script>
function guardarConfig(){var fd=new FormData();fd.append('accion','config');fd.append('activo',document.getElementById('cfg-activo').checked?1:0);
fd.append('por_bs',document.getElementById('cfg-por-bs').value);fd.append('valor',document.getElementById('cfg-valor').value);
fetch('fidelizacion.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)location.reload()});}
var cfgValor=<?=floatval($cfg['puntos_valor_bs'])?>;
document.getElementById('canje-puntos').addEventListener('input',function(){document.getElementById('canje-valor').textContent=(parseFloat(this.value||0)*cfgValor).toFixed(2)});
function canjear(){var fd=new FormData();fd.append('accion','canjear');fd.append('cliente_id',document.getElementById('canje-cliente').value);
fd.append('puntos',document.getElementById('canje-puntos').value);
fetch('fidelizacion.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success){alert('✅ Canjeado — Bs.'+d.valor_bs.toFixed(2));location.reload()}else alert('❌ '+d.message)});}
function ajustar(cid,tipo){var pts=parseInt(document.getElementById('aj-'+cid).value)||0;if(!pts)return;var fd=new FormData();fd.append('accion','ajustar');
fd.append('cliente_id',cid);fd.append('puntos',pts);fd.append('tipo',tipo);fd.append('notas',tipo=='sumar'?'Ajuste +'+pts:'Ajuste -'+pts);
fetch('fidelizacion.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)location.reload()});}
</script></body></html>
