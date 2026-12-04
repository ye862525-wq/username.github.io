<?php
/**
 * Ventrix v7.2 — Cuentas por Cobrar (Créditos)
 */
$page_title = '📋 Cuentas por Cobrar · Ventrix';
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
// Interés por mora configurable (v7.3)
$interesMora = 0;
try { $cfgInt = $conexion->query("SELECT interes_mora_pct FROM config WHERE id=1")->fetch(); $interesMora = floatval($cfgInt['interes_mora_pct'] ?? 0); } catch (Exception $e) {}
// Filtro por estado (v7.3)
$filtroEstado = $_GET['estado'] ?? 'todos';

// Registrar abono vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'abonar') {
    header('Content-Type: application/json; charset=utf-8');
    validarCSRFRequerido();
    $cid = intval($_POST['credito_id'] ?? 0); 
    $monto = floatval($_POST['monto'] ?? 0); 
    $metodo = trim($_POST['metodo'] ?? 'Efectivo'); 
    $ref = trim($_POST['ref'] ?? '');
    
    try {
        if ($cid <= 0 || $monto <= 0) {
            throw new Exception("Datos de abono inválidos.");
        }
        
        $stmtC = $conexion->prepare("SELECT * FROM creditos WHERE id = :id AND tenant_id = :tenant LIMIT 1");
        $stmtC->execute([':id' => $cid, ':tenant' => tenantActual()]); 
        $cr = $stmtC->fetch(PDO::FETCH_ASSOC);
        
        if (!$cr) {
            throw new Exception("El crédito especificado no existe.");
        }
        
        $pendiente = floatval($cr['monto_bs']) - floatval($cr['abonado_bs']);
        if ($monto > $pendiente) {
            throw new Exception("El abono excede el saldo pendiente (Bs. " . number_format($pendiente, 2) . ").");
        }
        
        $conexion->beginTransaction();
        
        // Registrar el abono
        $conexion->prepare("INSERT INTO abonos (credito_id, monto_bs, metodo, referencia) VALUES (:cid, :m, :met, :ref)")
                 ->execute([':cid' => $cid, ':m' => $monto, ':met' => $metodo, ':ref' => $ref]);
                 
        // Registrar en ventas_pagos para mantener las estadísticas al día
        $vid = intval($cr['venta_id']);
        if ($vid > 0) {
            $conexion->prepare("INSERT INTO ventas_pagos (venta_id, metodo, monto_bs, referencia) VALUES (:v, :met2, :m2, :ref2)")
                     ->execute([':v' => $vid, ':met2' => $metodo, ':m2' => $monto, ':ref2' => $ref]);
        }
        
        $nAb = floatval($cr['abonado_bs']) + $monto;
        $nEst = $nAb >= floatval($cr['monto_bs']) ? 'pagado' : 'parcial';
        
        $conexion->prepare("UPDATE creditos SET abonado_bs = :ab, estado = :est WHERE id = :id AND tenant_id = :tenant")
             ->execute([':ab' => $nAb, ':est' => $nEst, ':id' => $cid, ':tenant' => tenantActual()]);
                 
        if (function_exists('registrarBitacora')) {
            registrarBitacora('Abono Crédito', 'creditos', "Crédito #{$cid} · Bs. " . number_format($monto, 2));
        }
        
        $conexion->commit();
        echo json_encode(["success" => true, "saldo" => $pendiente - $monto]);
    } catch (Exception $e) { 
        if ($conexion->inTransaction()) $conexion->rollBack(); 
        echo json_encode(["success" => false, "message" => $e->getMessage()]); 
    }
    exit;
}

// Consultas principales
$whereEstado = ($filtroEstado !== 'todos') ? " AND estado = :est" : "";
$creditos = $conexion->prepare("SELECT * FROM creditos WHERE tenant_id = :tenant $whereEstado ORDER BY FIELD(estado, 'pendiente', 'parcial', 'pagado', 'anulado'), created_at DESC");
$paramsCreditos = [':tenant' => tenantActual()];
if ($filtroEstado !== 'todos') $paramsCreditos[':est'] = $filtroEstado;
$creditos->execute($paramsCreditos);
$creditos = $creditos->fetchAll(PDO::FETCH_ASSOC);
$statsCred = $conexion->prepare("SELECT COUNT(*) as t, COALESCE(SUM(monto_bs), 0) as tb, COALESCE(SUM(abonado_bs), 0) as ab FROM creditos WHERE tenant_id = :tenant AND estado IN ('pendiente', 'parcial')");
$statsCred->execute([':tenant' => tenantActual()]);
$statsCred = $statsCred->fetch(PDO::FETCH_ASSOC);

// Configuración de recordatorios WhatsApp
$msgWp = "Hola, saldo pendiente: Bs. {DEUDA}";
try {
    $cfg = $conexion->query("SELECT msg_whatsapp FROM config LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($cfg && !empty($cfg['msg_whatsapp'])) {
        $msgWp = $cfg['msg_whatsapp'];
    }
} catch (Exception $e) {}

// Mapa de teléfonos de clientes
$telMap = [];
try {
    $clientes = $conexion->query("SELECT nombre, telefono FROM clientes WHERE telefono IS NOT NULL AND telefono != ''")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($clientes as $cl) { 
        $telMap[mb_strtolower(trim($cl['nombre']))] = $cl['telefono']; 
    }
} catch (Exception $e) {}

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📋 Cuentas por Cobrar (Créditos)</h2>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:15px">
        <a href="?estado=todos" class="btn btn-sm <?= $filtroEstado=='todos'?'btn-purple':'' ?>">📋 Todos</a>
        <a href="?estado=pendiente" class="btn btn-sm <?= $filtroEstado=='pendiente'?'btn-purple':'' ?>">🔴 Pendientes</a>
        <a href="?estado=parcial" class="btn btn-sm <?= $filtroEstado=='parcial'?'btn-purple':'' ?>">🟡 Parciales</a>
        <a href="?estado=pagado" class="btn btn-sm <?= $filtroEstado=='pagado'?'btn-purple':'' ?>">🟢 Pagados</a>
        <a href="?estado=anulado" class="btn btn-sm <?= $filtroEstado=='anulado'?'btn-purple':'' ?>">⚫ Anulados</a>
    </div>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Banner dinámico de notificaciones -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <div class="stats-row" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Créditos Activos</div>
            <div class="stat-value" style="font-size:20px; font-weight:bold; margin-top:4px;"><?= $statsCred['t'] ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Total Prestado</div>
            <div class="stat-value text-red" style="font-size:20px; font-weight:bold; margin-top:4px;">Bs. <?= number_format($statsCred['tb'], 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Total Abonado</div>
            <div class="stat-value text-green" style="font-size:20px; font-weight:bold; margin-top:4px;">Bs. <?= number_format($statsCred['ab'], 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px; border-left: 4px solid #f97316;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Capital por Cobrar</div>
            <div class="stat-value" style="font-size:20px; font-weight:bold; color:#ea580c; margin-top:4px;">Bs. <?= number_format($statsCred['tb'] - $statsCred['ab'], 2) ?></div>
        </div>
    </div>

    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📋 Listado de Créditos</h3>
        <div class="table-wrap" style="overflow-x:auto; margin-top:14px;">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="background:#f1f5f9; text-align:left;">
                        <th style="padding:10px;">#</th>
                        <th style="padding:10px;">Cliente</th>
                        <th style="padding:10px;">Monto Original</th>
                        <th style="padding:10px;">Abonado</th>
                        <th style="padding:10px;">Pendiente</th>
                        <th style="padding:10px; text-align:center;">Estado</th>
                        <th style="padding:10px;">Fecha</th>
                        <th style="padding:10px; text-align:center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($creditos) === 0): ?>
                    <tr><td colspan="8" style="text-align:center; padding:20px; color:#94a3b8;">No hay registros de créditos</td></tr>
                <?php else: foreach ($creditos as $cr): 
                    $pendiente = floatval($cr['monto_bs']) - floatval($cr['abonado_bs']); 
                    $tasaCredito = floatval($cr['tasa_bcv'] ?? $tasa);
                    if ($tasaCredito <= 0) $tasaCredito = $tasa;
                    
                    $montoUsd = $tasaCredito > 0 ? $cr['monto_bs'] / $tasaCredito : 0;
                    $pendienteUsd = $tasaCredito > 0 ? $pendiente / $tasaCredito : 0;
                    
                    $clienteNombre = trim($cr['cliente']);
                    $telCliente = $telMap[mb_strtolower($clienteNombre)] ?? '';
                    
                    $e = $cr['estado'];
                    $styleBadge = ($e === 'pendiente') ? 'background:#fee2e2; color:#b91c1c;' : (($e === 'parcial') ? 'background:#fef3c7; color:#d97706;' : 'background:#dcfce7; color:#15803d;');
                ?>
                    <tr style="border-bottom:1px solid #f1f5f9;">
                        <td style="padding:10px;"><b>#<?= $cr['id'] ?></b></td>
                        <td style="padding:10px;"><b><?= htmlspecialchars($cr['cliente']) ?></b></td>
                        <td style="padding:10px;">Bs. <?= number_format($cr['monto_bs'], 2) ?> <br><small style="color:#94a3b8">($<?= number_format($montoUsd, 2) ?>)</small></td>
                        <td style="padding:10px; color:#16a34a; font-weight:bold;">Bs. <?= number_format($cr['abonado_bs'], 2) ?></td>
                        <td style="padding:10px; color:#dc2626; font-weight:bold;">Bs. <?= number_format($pendiente, 2) ?> <br><small style="color:#fca5a5">($<?= number_format($pendienteUsd, 2) ?>)</small></td>
                        <td style="padding:10px; text-align:center;">
                            <span style="padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold; <?= $styleBadge ?>"><?= ucfirst($cr['estado']) ?></span>
                        </td>
                        <td style="padding:10px;"><?= date('d/m/Y', strtotime($cr['created_at'])) ?></td>
                        <td style="padding:10px; text-align:center; display:flex; gap:6px; justify-content:center;">
                            <?php if ($cr['estado'] !== 'pagado'): ?>
                                <button class="btn btn-sm btn-green" onclick="abrirAbono(<?= $cr['id'] ?>, '<?= htmlspecialchars(addslashes($cr['cliente'])) ?>', <?= $pendiente ?>)" title="Registrar Pago">💵 Abonar</button>
                            <?php endif; ?>
                            <button class="btn btn-sm" onclick="verHistorial(<?= $cr['id'] ?>)" title="Ver Historial de Pagos">📄</button>
                            <button class="btn btn-sm" style="background:#25D366; color:#fff;" onclick="enviarRecordatorio('<?= htmlspecialchars(addslashes($clienteNombre)) ?>', '<?= number_format($pendiente, 2) ?>', '<?= $telCliente ?>')" title="Notificar por WhatsApp">🔔</button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL REGISTRO DE ABONO -->
<div id="modal-abono" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center; z-index:1000;">
    <div style="background:#fff; padding:20px; border-radius:8px; width:90%; max-width:450px; position:relative;">
        <button onclick="closeModal('modal-abono')" style="position:absolute; top:10px; right:15px; border:none; background:none; font-size:20px; cursor:pointer; color:#64748b;">&times;</button>
        <h3 style="margin-top:0; color:#1e293b;">💵 Registrar Abono</h3>
        
        <div id="abono-info" style="margin-bottom:15px; padding:10px; background:#f8fafc; border-radius:6px; border:1px dashed #cbd5e1; font-size:14px;"></div>
        
        <form id="form-abono" onsubmit="registrarAbono(event)">
            <div class="form-group" style="margin-bottom:12px;">
                <label style="display:block; font-size:13px; font-weight:bold; margin-bottom:5px; color:#475569;">Monto (Bs.):</label>
                <input type="number" id="abono-monto" class="form-control" step="0.01" min="0.01" required style="width:100%;">
            </div>
            <div class="form-group" style="margin-bottom:12px;">
                <label style="display:block; font-size:13px; font-weight:bold; margin-bottom:5px; color:#475569;">Método de Pago:</label>
                <select id="abono-metodo" class="form-control" style="width:100%;">
                    <option value="Efectivo">Efectivo</option>
                    <option value="Pago Móvil">Pago Móvil</option>
                    <option value="Transferencia">Transferencia</option>
                    <option value="Tarjeta">Punto de Venta</option>
                    <option value="Divisas">Divisas Efectivo</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:20px;">
                <label style="display:block; font-size:13px; font-weight:bold; margin-bottom:5px; color:#475569;">Referencia (Opcional):</label>
                <input type="text" id="abono-ref" class="form-control" placeholder="Ej. 123456" style="width:100%;">
            </div>
            
            <button type="submit" class="btn btn-green btn-lg" style="width:100%; font-weight:bold;">💵 Procesar Pago</button>
        </form>
    </div>
</div>

<!-- MODAL HISTORIAL DE ABONOS -->
<div id="modal-historial" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center; z-index:1000;">
    <div style="background:#fff; padding:20px; border-radius:8px; width:90%; max-width:550px; position:relative;">
        <button onclick="closeModal('modal-historial')" style="position:absolute; top:10px; right:15px; border:none; background:none; font-size:20px; cursor:pointer; color:#64748b;">&times;</button>
        <h3 style="margin-top:0; color:#1e293b;">📄 Historial de Abonos</h3>
        <div id="historial-contenido" style="margin-top:15px; max-height:400px; overflow-y:auto;"></div>
    </div>
</div>

<script>
var cidAb = 0;
var pAb = 0;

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

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

function abrirAbono(id, nombre, pendiente) {
    cidAb = id;
    pAb = pendiente;
    document.getElementById('abono-info').innerHTML = '<b>Cliente:</b> ' + nombre + '<br><span style="color:#dc2626; font-weight:bold;">Saldo Pendiente: Bs. ' + pAb.toFixed(2) + '</span>';
    document.getElementById('abono-monto').value = '';
    document.getElementById('abono-ref').value = '';
    document.getElementById('abono-monto').max = pAb; // Limitar el input numérico
    document.getElementById('modal-abono').style.display = 'flex';
}

async function registrarAbono(e) {
    e.preventDefault();
    var m = parseFloat(document.getElementById('abono-monto').value);
    var mt = document.getElementById('abono-metodo').value;
    var rf = document.getElementById('abono-ref').value;

    if (!m || m <= 0 || m > pAb) {
        alert('Monto inválido. Verifique que no supere la deuda pendiente.');
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'abonar');
    fd.append('credito_id', cidAb);
    fd.append('monto', m);
    fd.append('metodo', mt);
    fd.append('ref', rf);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');

    try {
        var r = await fetch('creditos.php', { method: 'POST', body: fd });
        var d = await r.json();

        if (d.success) {
            closeModal('modal-abono');
            showMsg('✅ Abono procesado correctamente. Nuevo saldo: Bs. ' + d.saldo.toFixed(2), 'success');
            setTimeout(function() { location.reload(); }, 1200);
        } else {
            showMsg('❌ ' + (d.message || 'Error al procesar el abono'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de conexión al servidor', 'error');
    }
}

async function verHistorial(id) {
    try {
        var r = await fetch('obtener_abonos.php?credito_id=' + id);
        var d = await r.json();
        var c = document.getElementById('historial-contenido');

        if (d.success && d.abonos && d.abonos.length > 0) {
            c.innerHTML = '<table style="width:100%; border-collapse:collapse; font-size:13px;">' +
                '<thead><tr style="background:#f1f5f9; text-align:left;"><th style="padding:8px;">Fecha</th><th style="padding:8px;">Monto</th><th style="padding:8px;">Método</th><th style="padding:8px;">Ref.</th></tr></thead><tbody>' +
                d.abonos.map(function(a) {
                    return '<tr style="border-bottom:1px solid #e2e8f0;">' +
                        '<td style="padding:8px;">' + a.created_at + '</td>' +
                        '<td style="padding:8px; color:#16a34a; font-weight:bold;">Bs. ' + parseFloat(a.monto_bs).toFixed(2) + '</td>' +
                        '<td style="padding:8px;">' + a.metodo + '</td>' +
                        '<td style="padding:8px; color:#64748b;">' + (a.referencia || '—') + '</td>' +
                        '</tr>';
                }).join('') + '</tbody></table>';
        } else {
            c.innerHTML = '<p style="color:#64748b; text-align:center; padding:15px;">No se registran abonos para este crédito.</p>';
        }
        document.getElementById('modal-historial').style.display = 'flex';
    } catch (err) {
        showMsg('❌ Error al obtener el historial', 'error');
    }
}

function enviarRecordatorio(nombre, deuda, telExistente) {
    var tel = telExistente || '';
    if (!tel) {
        tel = prompt('Teléfono WhatsApp para ' + nombre + ':', '');
        if (!tel) return;
    }
    
    tel = tel.replace(/[^0-9]/g, '');
    if (tel.length < 8) {
        alert('Número de teléfono inválido');
        return;
    }

    var baseMsg = "<?= addslashes(str_replace(['{NOMBRE}', '{DEUDA}', '{NEGOCIO}'], ['REPLACE_NOMBRE', 'REPLACE_DEUDA', ''], $msgWp)) ?>";
    var mensaje = baseMsg.replace('REPLACE_NOMBRE', nombre).replace('REPLACE_DEUDA', deuda);
    
    var url = "https://wa.me/" + tel + "?text=" + encodeURIComponent(mensaje);
    window.open(url, '_blank');
}
</script>

<div class="stat-card" style="margin-top:20px"><h3>Plan de Pagos</h3><div style="display:flex;gap:12px;align-items:end;flex-wrap:wrap;margin-top:10px"><div><label style="font-size:11px">Monto</label><input type="number" id="plan-monto" class="form-control" placeholder="1000" style="width:110px"></div><div><label style="font-size:11px">Cuotas</label><select id="plan-cuotas" class="form-control" style="width:90px"><option>1</option><option>2</option><option>3</option><option selected>4</option><option>6</option><option>8</option><option>12</option></select></div><div><label style="font-size:11px">Interes%</label><input type="number" id="plan-interes" class="form-control" value="0" step="0.5" style="width:70px"></div><div><label style="font-size:11px">1ra Cuota</label><input type="date" id="plan-inicio" class="form-control" style="width:130px"></div><button class="btn btn-purple btn-sm" onclick="calcularPlan()">Calcular</button></div><div id="plan-resultado" style="margin-top:12px"></div></div><script>document.getElementById("plan-inicio").valueAsDate=new Date();function calcularPlan(){var m=parseFloat(document.getElementById("plan-monto").value)||0,q=parseInt(document.getElementById("plan-cuotas").value)||1,i=parseFloat(document.getElementById("plan-interes").value)||0,ini=document.getElementById("plan-inicio").value;if(m<=0||!ini){alert("Ingresa monto y fecha");return}var t=i>0?m*(1+i/100):m,c=t/q,h="<table><tr><th>#</th><th>Fecha</th><th>Monto</th></tr>",f=new Date(ini+"T00:00:00");for(var j=0;j<q;j++){var fd=new Date(f);fd.setMonth(fd.getMonth()+j);h+="<tr><td>"+(j+1)+"</td><td>"+fd.toISOString().slice(0,10)+"</td><td>Bs."+c.toFixed(2)+"</td></tr>"}h+="<tr><td colspan=2>TOTAL</td><td>Bs."+t.toFixed(2)+"</td></tr></table>";document.getElementById("plan-resultado").innerHTML=h}</script>
<div class="stat-card" style="margin-top:20px"><h3>Cobranza del Dia</h3><?php $cobrarHoy=$conexion->query("SELECT * FROM creditos WHERE estado IN('pendiente','parcial') AND DATE_ADD(created_at, INTERVAL COALESCE(plazo_dias,30) DAY) <= NOW() ORDER BY created_at ASC")->fetchAll();if($cobrarHoy):?><div style="max-height:300px;overflow:auto"><?php foreach($cobrarHoy as $ch):$dv=floor((time()-strtotime($ch["created_at"]))/86400)-intval($ch["plazo_dias"]??30);?><div style="padding:8px 12px;margin:4px 0;border-radius:6px;display:flex;justify-content:space-between;background:<?=$dv>15?"rgba(220,38,38,.15)":"rgba(59,130,246,.1)"?>"><div><b><?=htmlspecialchars($ch["cliente"])?></b><br><small>Vence hace <?=max($dv,0)?>d | Bs.<?=number_format($ch["monto_bs"]-$ch["abonado_bs"],2)?></small></div><button class="btn btn-sm btn-green" onclick="registrarCobro(<?=$ch["id"]?>)">Cobrado</button></div><?php endforeach;?></div><?php else:?><p style="color:#22c55e">Sin cobranza pendiente</p><?php endif;?></div><script>function registrarCobro(id){var m=prompt("Monto:");if(m)fetch("guardar_venta.php",{method:"POST",body:"accion=abonar_credito&id="+id+"&monto="+m+"&csrf_token="+(document.querySelector("meta[name=csrf-token]")?.content||"")}).then(r=>r.json()).then(d=>{alert(d.success?"OK":"Error");location.reload()})}</script>
<?php include __DIR__ . '/footer.php'; ?>