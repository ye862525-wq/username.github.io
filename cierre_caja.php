<?php
$page_title = '💵 Cierre de Caja · Ventrix';
error_reporting(E_ALL); ini_set('display_errors', 0);
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';
if (!isset($_SESSION['uid'])) { header('Location: index.php'); exit; }
$uid = intval($_SESSION['uid']);
$uname = $_SESSION['uname'] ?? 'Usuario';
$tasa = obtenerTasa();
$esAdmin = ($_SESSION['urol']??'') === 'admin';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!verificarAuth(false)) {
        echo json_encode(['success'=>false,'message'=>'Sesión expirada o no autenticado.']);
        exit;
    }
    validarCSRFRequerido();
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'abrir') {
            $existente = cierreActivo($uid);
            if ($existente) throw new Exception("Ya tienes una caja abierta (#{$existente['id']})");
            $iBs = floatval($_POST['inicial_bs'] ?? 0);
            $conexion->prepare("INSERT INTO cierres_caja (usuario_id, usuario_nombre, inicial_bs) VALUES (:u,:un,:ib)")
              ->execute([':u'=>$uid, ':un'=>$uname, ':ib'=>$iBs]);
            $cid = $conexion->lastInsertId();
            registrarBitacora('Apertura Caja', 'cierre_caja', "Cierre #{$cid} · Bs.{$iBs}");
            echo json_encode(["success"=>true, "id"=>$cid]); exit;
        }
        if ($accion === 'cerrar') {
            $cid = intval($_POST['cierre_id'] ?? 0);
            $q = $conexion->prepare("SELECT * FROM cierres_caja WHERE id=:i AND estado='abierto' AND (usuario_id=:u OR :admin=1)");
            $q->execute([':i'=>$cid, ':u'=>$uid, ':admin'=>$esAdmin ? 1 : 0]); $c = $q->fetch();
            if (!$c) throw new Exception("Cierre no encontrado o ya cerrado");

            // Total recibido en ventas
            $qV = $conexion->prepare("SELECT COALESCE(SUM(total_bs),0) as tb FROM ventas WHERE cierre_id=:c AND anulada=0");
            $qV->execute([':c'=>$cid]); $totalRecBs = floatval($qV->fetchColumn());

            // Pagos por método desde ventas_pagos
            $qTar = $conexion->prepare("SELECT COALESCE(SUM(vp.monto_bs),0) FROM ventas_pagos vp INNER JOIN ventas v ON vp.venta_id=v.id WHERE v.cierre_id=:c AND v.anulada=0 AND vp.metodo LIKE '%tarjeta%'");
            $qTar->execute([':c'=>$cid]); $espTar = floatval($qTar->fetchColumn());

            $qPm = $conexion->prepare("SELECT COALESCE(SUM(vp.monto_bs),0) FROM ventas_pagos vp INNER JOIN ventas v ON vp.venta_id=v.id WHERE v.cierre_id=:c AND v.anulada=0 AND (vp.metodo LIKE '%movil%' OR vp.metodo LIKE '%móvil%')");
            $qPm->execute([':c'=>$cid]); $espPm = floatval($qPm->fetchColumn());
            $qCred = $conexion->prepare("SELECT COALESCE(SUM(vp.monto_bs),0) FROM ventas_pagos vp INNER JOIN ventas v ON vp.venta_id=v.id WHERE v.cierre_id=:c AND v.anulada=0 AND vp.metodo LIKE '%credito%'");
            $qCred->execute([':c'=>$cid]); $espCred = floatval($qCred->fetchColumn());

            $espEfvo = $totalRecBs - $espTar - $espPm - $espCred + floatval($c['inicial_bs']);

            $cEfvo = floatval($_POST['contado_efectivo_bs'] ?? 0);
            $cTar = floatval($_POST['contado_tarjeta_bs'] ?? 0);
            $cPm = floatval($_POST['contado_pm_bs'] ?? 0);
            $cCred = floatval($_POST['contado_credito_bs'] ?? 0);
            if (min($cEfvo, $cTar, $cPm, $cCred) < 0) {
                throw new Exception('Los importes del arqueo no pueden ser negativos.');
            }
            $notas = trim($_POST['notas'] ?? '');
            $dif = ($cEfvo - $espEfvo) + ($cTar - $espTar) + ($cPm - $espPm) + ($cCred - $espCred);

            $conexion->prepare("UPDATE cierres_caja SET estado='cerrado', cerrado_at=NOW(), contado_efectivo_bs=:ce, contado_tarjeta_bs=:ct, contado_pm_bs=:cp, contado_credito_bs=:cc, esperado_efectivo_bs=:ee, esperado_tarjeta_bs=:et, esperado_pm_bs=:ep, esperado_credito_bs=:ec, diferencia_bs=:df, notas=:nt WHERE id=:i")
              ->execute([':ce'=>$cEfvo,':ct'=>$cTar,':cp'=>$cPm,':cc'=>$cCred,':ee'=>$espEfvo,':et'=>$espTar,':ep'=>$espPm,':ec'=>$espCred,':df'=>$dif,':nt'=>$notas,':i'=>$cid]);

            // Guardar arqueo de billetes (v7.3)
            $arqueoJson = trim($_POST['arqueo_json'] ?? '');
            if (!empty($arqueoJson)) {
                $conexion->prepare("UPDATE cierres_caja SET arqueo_json = :aj WHERE id = :i")->execute([':aj'=>$arqueoJson, ':i'=>$cid]);
            }
            registrarBitacora('Cierre Caja', 'cierre_caja', "Cierre #{$cid} · Dif: Bs." . number_format($dif, 2));
            echo json_encode(["success"=>true,"diferencia"=>$dif,"esperado_bs"=>$espEfvo,"esperado_tarjeta"=>$espTar,"esperado_pm"=>$espPm]); exit;
        }
        throw new Exception("Acción no válida");
    } catch (Exception $e) { echo json_encode(["success"=>false,"message"=>$e->getMessage()]); exit; }
}

$activo = cierreActivo($uid);
$listaCierres = $conexion->query("SELECT * FROM cierres_caja ORDER BY id DESC LIMIT 30")->fetchAll();
?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>💵 Cierre de Caja</title><link rel="stylesheet" href="estilos.css"><?php if(file_exists('estilos_dinamico.css')):?><link rel="stylesheet" href="estilos_dinamico.css"><?php endif;?></head><body>
<div class="contenedor"><div class="flex-between mb-20"><h2 style="border-bottom:3px solid #ddd;padding-bottom:8px">💵 Arqueo / Cierre de Caja</h2><a href="index.php" class="btn">← Volver</a></div>
<?php if (!$activo): ?>
<div class="tarjeta"><h3>🔓 Abrir Caja</h3>
<p style="font-size:13px;color:#888;margin:10px 0">Ingresa el efectivo inicial en caja.</p>
<div class="form-group"><label>Efectivo Inicial (Bs.):</label><input type="number" id="ini-bs" class="form-control form-control-lg" step="0.01" value="0"></div>
<button class="btn btn-green btn-block btn-lg" onclick="abrirCaja()">🔓 Abrir Caja</button></div>
<?php else: ?>
<div class="tarjeta" style="border:2px solid #25a746"><h3>🟢 Caja Abierta #<?php echo $activo['id'];?> — <?php echo htmlspecialchars($activo['usuario_nombre']);?></h3>
<p style="font-size:13px;color:#888;margin:8px 0">Abierta: <?php echo date('d/m/Y H:i', strtotime($activo['abierto_at']));?> · Inicial: Bs.<?php echo number_format($activo['inicial_bs'],2);?></p>
<?php $vC = $conexion->prepare("SELECT COUNT(*) as c, COALESCE(SUM(total_bs),0) as b FROM ventas WHERE cierre_id=:c AND anulada=0"); $vC->execute([':c'=>$activo['id']]); $rvc = $vC->fetch();?>
<div class="stats-row"><div class="stat-card"><div class="stat-label">Ventas</div><div class="stat-value"><?php echo $rvc['c'];?></div></div><div class="stat-card"><div class="stat-label">Recibido</div><div class="stat-value text-green">Bs.<?php echo number_format($rvc['b'],2);?></div></div></div>
<hr style="margin:15px 0;border:1px dashed #666">
<h3>🔒 Cerrar Caja</h3>
<div class="grid-2">
<div class="form-group"><label>Efectivo Contado (Bs.):</label><input type="number" id="c-efvo" class="form-control form-control-lg" step="0.01" value="0"></div>
<div class="form-group"><label>Tarjeta/Punto (Bs.):</label><input type="number" id="c-tar" class="form-control form-control-lg" step="0.01" value="0"></div>
<div class="form-group"><label>Pago Móvil (Bs.):</label><input type="number" id="c-pm" class="form-control form-control-lg" step="0.01" value="0"></div>
<div class="form-group"><label>Crédito (Bs.):</label><input type="number" id="c-cred" class="form-control form-control-lg" step="0.01" value="0"></div>
</div>
<div class="form-group"><label>Notas:</label><textarea id="c-notas" class="form-control form-control-lg" rows="2"></textarea></div>
<button class="btn btn-red btn-block btn-lg" onclick="cerrarCaja(<?php echo $activo['id'];?>)">🔒 Cerrar Caja</button>
<div id="cierre-resultado" style="margin-top:15px"></div></div>
<?php endif; ?>

<div class="tarjeta mt-20"><h3>📋 Historial</h3><div class="table-wrap"><table><thead><tr><th>#</th><th>Cajero</th><th>Abierto</th><th>Cerrado</th><th>Inicial</th><th>Dif.</th><th>Estado</th></tr></thead><tbody>
<?php if (count($listaCierres)==0):?><tr><td colspan="7" style="text-align:center;padding:20px;color:#888">Sin cierres</td></tr>
<?php else: foreach($listaCierres as $c): $dc=floatval($c['diferencia_bs']); $cls=$dc==0?'text-green':($dc>0?'text-blue':'text-red');?>
<tr><td><b>#<?php echo $c['id'];?></b></td><td><?php echo htmlspecialchars($c['usuario_nombre']);?></td><td><?php echo date('d/m H:i',strtotime($c['abierto_at']));?></td><td><?php echo $c['cerrado_at']?date('d/m H:i',strtotime($c['cerrado_at'])):'—';?></td><td>Bs.<?php echo number_format($c['inicial_bs'],2);?></td><td class="<?php echo $cls;?> fw-bold"><?php echo $dc>=0?'+':'';?>Bs.<?php echo number_format($dc,2);?></td><td><span class="badge <?php echo $c['estado']==='abierto'?'badge-green':'badge-blue';?>"><?php echo strtoupper($c['estado']);?></span></td></tr>
<?php endforeach; endif;?></tbody></table></div></div></div>

<script>
function getCajaCsrfToken(){return document.querySelector('meta[name="csrf-token"]')?.content || ''}
function abrirCaja(){var iBs=document.getElementById('ini-bs').value||0;var fd=new FormData();fd.append('accion','abrir');fd.append('inicial_bs',iBs);fd.append('csrf_token', getCajaCsrfToken());fetch('cierre_caja.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success){alert('✅ Caja #'+d.id+' abierta');location.reload();}else alert('❌ '+d.message);});}
function cerrarCaja(cid){if(!confirm('¿Cerrar caja?'))return;var fd=new FormData();fd.append('accion','cerrar');fd.append('cierre_id',cid);fd.append('contado_efectivo_bs',document.getElementById('c-efvo').value||0);fd.append('contado_tarjeta_bs',document.getElementById('c-tar').value||0);fd.append('contado_pm_bs',document.getElementById('c-pm').value||0);
fd.append('contado_credito_bs',document.getElementById('c-cred').value||0);
// Arqueo de billetes
var arq={};document.querySelectorAll('.denominacion').forEach(function(i){var v=parseFloat(i.value)||0;if(v>0)arq[i.dataset.val]=v});
fd.append('arqueo_json',JSON.stringify(arq));
fd.append('notas',document.getElementById('c-notas').value||'');
fd.append('csrf_token', getCajaCsrfToken());
fetch('cierre_caja.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success){var dif=d.diferencia;var msg=dif==0?'✅ CUADRA PERFECTO':(dif>0?'💰 SOBRANTE Bs.'+dif.toFixed(2):'⚠️ FALTANTE Bs.'+Math.abs(dif).toFixed(2));document.getElementById('cierre-resultado').innerHTML='<div class="tarjeta" style="background:'+(dif==0?'#d4edda':(dif>0?'#cce7ff':'#f8d7da'))+';color:#212529"><h3>'+msg+'</h3><p>Esperado Efectivo: <b>Bs.'+d.esperado_bs.toFixed(2)+'</b></p><p>Esperado Tarjeta: <b>Bs.'+d.esperado_tarjeta.toFixed(2)+'</b></p><p>Esperado PM: <b>Bs.'+d.esperado_pm.toFixed(2)+'</b></p></div>';setTimeout(()=>location.reload(),5000)}else alert('❌ '+d.message)});}
</script>
<div class="stat-card" style="margin-top:20px"><h3>Arqueo de Billetes</h3><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px"><?php $den=[100,50,20,10,5,2,1,0.5,0.25,0.10,0.05];foreach($den as $d):?><div style="text-align:center"><label style="font-size:11px;color:var(--text-muted)">Bs.<?=number_format($d,2)?></label><input type="number" class="denominacion form-control" data-val="<?=$d?>" placeholder="0" style="text-align:center;font-weight:700" oninput="calcArqueo()"></div><?php endforeach;?></div><div style="margin-top:12px;display:flex;gap:20px"><div><b>Total:</b> <span id="arqueo-total" style="font-size:18px;color:var(--accent)">Bs.0</span></div><div><b>Dif:</b> <span id="arqueo-dif" style="font-size:18px;font-weight:900">Bs.0</span></div></div></div><script>function calcArqueo(){var t=0;document.querySelectorAll(".denominacion").forEach(function(i){t+=(parseFloat(i.value)||0)*parseFloat(i.dataset.val)});document.getElementById("arqueo-total").textContent="Bs."+t.toFixed(2)}</script>
</body></html>
