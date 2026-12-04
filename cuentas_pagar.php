<?php
/**
 * Ventrix v7.2 — Cuentas por Pagar a Proveedores
 */
$page_title = '📋 Cuentas por Pagar · Ventrix';
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificación de autenticación y rol de administrador
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
$urol = $_SESSION['urol'] ?? $_SESSION['rol'] ?? '';

if (!verificarAdmin(false)) { 
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.0;

// Registrar Pago vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'registrar_pago') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $id = intval($_POST['id'] ?? 0); 
    $monto = floatval($_POST['monto'] ?? 0);

    try {
        if ($id <= 0 || $monto <= 0) {
            throw new Exception("Monto o identificador de cuenta por pagar inválido.");
        }

        $conexion->beginTransaction();

        $stmtCxp = $conexion->prepare("SELECT * FROM cuentas_por_pagar WHERE id = :id FOR UPDATE");
        $stmtCxp->execute([':id' => $id]);
        $cxp = $stmtCxp->fetch(PDO::FETCH_ASSOC);

        if (!$cxp) {
            throw new Exception("No se encontró la cuenta por pagar.");
        }

        $saldoActual = floatval($cxp['saldo_pendiente_bs']);
        if ($monto > $saldoActual + 0.01) {
            throw new Exception("El monto ingresado excede el saldo pendiente (Bs. " . number_format($saldoActual, 2) . ").");
        }

        $nuevoSaldo = max(0, $saldoActual - $monto);
        $edo = $nuevoSaldo <= 0.01 ? 'pagada' : 'parcial';

        $stmtUpd = $conexion->prepare("UPDATE cuentas_por_pagar SET saldo_pendiente_bs = :s, estado = :e WHERE id = :id");
        $stmtUpd->execute([':s' => $nuevoSaldo, ':e' => $edo, ':id' => $id]);

        if (function_exists('registrarBitacora')) {
            registrarBitacora('Pago CxP #' . $id, 'cuentas_pagar', "Bs. " . number_format($monto, 2) . " | " . $cxp['proveedor_nombre']);
        }

        $conexion->commit();
        echo json_encode(['success' => true, 'nuevo_saldo' => $nuevoSaldo]);
    } catch (Exception $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// Consultas de listado y métricas
$cxps = $conexion->query("SELECT * FROM cuentas_por_pagar ORDER BY FIELD(estado, 'pendiente', 'parcial', 'pagada'), fecha_vencimiento ASC")->fetchAll(PDO::FETCH_ASSOC);

// Métricas acumuladas
$totalPendiente = array_reduce($cxps, function($acc, $c) {
    return $acc + ($c['estado'] !== 'pagada' ? floatval($c['saldo_pendiente_bs']) : 0);
}, 0);

$proxVencer = count(array_filter($cxps, function($c) {
    if ($c['estado'] === 'pagada') return false;
    $venc = strtotime($c['fecha_vencimiento']);
    $ahora = time();
    return ($venc - $ahora < 604800) && ($venc >= $ahora);
}));

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📋 Cuentas por Pagar a Proveedores</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Banner dinámico para notificaciones -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <div class="stats-row" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Deuda Total Pendiente</div>
            <div class="stat-value text-red" style="font-size:20px; font-weight:bold; margin-top:4px;">Bs. <?= number_format($totalPendiente, 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Próximas a Vencer (7 Días)</div>
            <div class="stat-value" style="font-size:20px; font-weight:bold; color:#d97706; margin-top:4px;"><?= $proxVencer ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Tasa BCV Aplicada</div>
            <div class="stat-value" style="font-size:20px; font-weight:bold; color:#0284c7; margin-top:4px;">Bs. <?= number_format($tasa, 2) ?></div>
        </div>
    </div>

    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; color:#1e293b; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">🏭 Facturas y Obligaciones Pendientes</h3>
        
        <div class="table-wrap" style="overflow-x:auto; margin-top:14px;">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="background:#f1f5f9; text-align:left;">
                        <th style="padding:10px;">Proveedor</th>
                        <th style="padding:10px;">Monto Original</th>
                        <th style="padding:10px;">Saldo Pendiente</th>
                        <th style="padding:10px;">Fecha Vencimiento</th>
                        <th style="padding:10px; text-align:center;">Estado</th>
                        <th style="padding:10px; text-align:center;">Procesar Pago</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($cxps) === 0): ?>
                    <tr><td colspan="6" style="text-align:center; padding:20px; color:#94a3b8;">No se registran cuentas por pagar en el sistema</td></tr>
                <?php else: foreach ($cxps as $c): 
                    $vencida = $c['estado'] !== 'pagada' && strtotime($c['fecha_vencimiento']) < time();
                    $e = $c['estado'];
                    $styleBadge = ($e === 'pendiente') ? 'background:#fee2e2; color:#b91c1c;' : (($e === 'parcial') ? 'background:#fef3c7; color:#d97706;' : 'background:#dcfce7; color:#15803d;');
                ?>
                    <tr style="border-bottom:1px solid #f1f5f9;">
                        <td style="padding:10px;"><b><?= htmlspecialchars($c['proveedor_nombre']) ?></b></td>
                        <td style="padding:10px;">Bs. <?= number_format($c['monto_original_bs'], 2) ?></td>
                        <td style="padding:10px; font-weight:bold; color:<?= $c['saldo_pendiente_bs'] > 0 ? '#dc2626' : '#16a34a' ?>;">
                            Bs. <?= number_format($c['saldo_pendiente_bs'], 2) ?>
                        </td>
                        <td style="padding:10px; font-weight:<?= $vencida ? 'bold' : 'normal' ?>; color:<?= $vencida ? '#dc2626' : 'inherit' ?>;">
                            <?= date('d/m/Y', strtotime($c['fecha_vencimiento'])) ?>
                            <?= $vencida ? ' <span style="font-size:11px; background:#fca5a5; color:#7f1d1d; padding:2px 5px; border-radius:3px; margin-left:4px;">⚠️ Vencida</span>' : '' ?>
                        </td>
                        <td style="padding:10px; text-align:center;">
                            <span style="padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold; <?= $styleBadge ?>">
                                <?= strtoupper($e) ?>
                            </span>
                        </td>
                        <td style="padding:10px; text-align:center;">
                            <?php if ($c['estado'] !== 'pagada'): ?>
                                <div style="display:flex; gap:6px; justify-content:center; align-items:center;">
                                    <input type="number" id="pago-<?= $c['id'] ?>" value="<?= number_format($c['saldo_pendiente_bs'], 2, '.', '') ?>" step="0.01" max="<?= $c['saldo_pendiente_bs'] ?>" class="form-control" style="width:110px; font-size:12px; padding:4px 8px;">
                                    <button onclick="pagar(<?= $c['id'] ?>)" class="btn btn-sm btn-green" title="Registrar Pago">💵 Pagar</button>
                                </div>
                            <?php else: ?>
                                <span style="color:#16a34a; font-weight:bold;">✅ Pagado</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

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

async function pagar(id) {
    var inp = document.getElementById('pago-' + id);
    var m = parseFloat(inp ? inp.value : 0) || 0;

    if (m <= 0) {
        showMsg('⚠️ Ingrese un monto válido para abonar o pagar', 'error');
        return;
    }

    if (!confirm('¿Desea registrar el pago de Bs. ' + m.toFixed(2) + ' a esta cuenta por pagar?')) {
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'registrar_pago');
    fd.append('id', id);
    fd.append('monto', m);

    try {
        var r = await fetch('cuentas_pagar.php', { method: 'POST', body: fd });
        var d = await r.json();

        if (d.success) {
            showMsg('✅ Pago procesado exitosamente', 'success');
            setTimeout(function() { location.reload(); }, 1200);
        } else {
            showMsg('❌ ' + (d.message || 'Error al abonar la cuenta por pagar'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de comunicación con el servidor', 'error');
    }
}
</script>

<?php include __DIR__ . '/footer.php'; ?>