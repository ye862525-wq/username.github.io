<?php
/**
 * Ventrix v7.2 — Conciliación Bancaria
 * Cotejar pagos registrados con extractos bancarios.
 */
$page_title = '🏦 Conciliación Bancaria · Ventrix';
session_start(); 

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificación de autenticación y permisos de administrador
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
$urol = $_SESSION['urol'] ?? $_SESSION['rol'] ?? '';

if (!verificarAdmin(false)) { 
    header('Location: index.php'); 
    exit; 
}

// Acción de conciliar vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'conciliar') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pagoId = intval($_POST['pago_id'] ?? 0);
        $ref = trim($_POST['referencia'] ?? '');

        if ($pagoId <= 0) {
            throw new Exception("ID de pago no válido.");
        }

        $stmt = $conexion->prepare("UPDATE ventas_pagos SET conciliado = 1, ref_conciliacion = :r WHERE id = :id");
        $stmt->execute([':r' => $ref, ':id' => $pagoId]);

        if (function_exists('registrarBitacora')) {
            registrarBitacora('Conciliar Pago', 'ventas_pagos', "Pago #{$pagoId} - Ref: {$ref}");
        }

        echo json_encode(['success' => true]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

$mes = $_GET['mes'] ?? date('Y-m');
$desde = $mes . '-01'; 
$hasta = date('Y-m-t', strtotime($desde));

// Pagos no conciliados
$stmtPagos = $conexion->prepare("
    SELECT vp.*, v.cliente, v.created_at as fecha_venta 
    FROM ventas_pagos vp 
    JOIN ventas v ON vp.venta_id = v.id 
    WHERE vp.conciliado = 0 AND DATE(v.created_at) BETWEEN :d AND :h 
    ORDER BY vp.created_at DESC
");
$stmtPagos->execute([':d' => $desde, ':h' => $hasta]);
$pagos = $stmtPagos->fetchAll(PDO::FETCH_ASSOC);

// Pagos ya conciliados
$stmtConciliados = $conexion->prepare("
    SELECT vp.*, v.cliente 
    FROM ventas_pagos vp 
    JOIN ventas v ON vp.venta_id = v.id 
    WHERE vp.conciliado = 1 AND DATE(v.created_at) BETWEEN :d AND :h 
    ORDER BY vp.created_at DESC 
    LIMIT 50
");
$stmtConciliados->execute([':d' => $desde, ':h' => $hasta]);
$conciliados = $stmtConciliados->fetchAll(PDO::FETCH_ASSOC);

// Totales acumulados según el método de pago
$totales = ['efectivo' => 0, 'tarjeta' => 0, 'movil' => 0, 'credito' => 0];
foreach ($pagos as $p) {
    $m = strtolower($p['metodo']);
    $monto = floatval($p['monto_bs']);
    
    if (strpos($m, 'efectivo') !== false) {
        $totales['efectivo'] += $monto;
    } elseif (strpos($m, 'tarjeta') !== false) {
        $totales['tarjeta'] += $monto;
    } elseif (strpos($m, 'movil') !== false || strpos($m, 'móvil') !== false) {
        $totales['movil'] += $monto;
    } else {
        $totales['credito'] += $monto;
    }
}

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🏦 Conciliación Bancaria</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Banner dinámico de alertas -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <form method="GET" action="conciliacion_bancaria.php" style="margin-bottom:20px;">
        <input type="month" name="mes" value="<?= htmlspecialchars($mes) ?>" class="form-control" style="width:180px;" onchange="this.form.submit()">
    </form>

    <!-- CARDS DE ESTADÍSTICAS -->
    <div class="stats-row" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">💵 Efectivo Sin Conciliar</div>
            <div class="stat-value text-green" style="font-size:20px; font-weight:bold; margin-top:4px;">Bs. <?= number_format($totales['efectivo'], 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">💳 Tarjeta Sin Conciliar</div>
            <div class="stat-value" style="font-size:20px; font-weight:bold; color:#0284c7; margin-top:4px;">Bs. <?= number_format($totales['tarjeta'], 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">📲 Pago Móvil Sin Conciliar</div>
            <div class="stat-value" style="font-size:20px; font-weight:bold; color:#a855f7; margin-top:4px;">Bs. <?= number_format($totales['movil'], 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">⚠️ Cantidad Pendiente</div>
            <div class="stat-value text-red" style="font-size:20px; font-weight:bold; margin-top:4px;"><?= count($pagos) ?></div>
        </div>
    </div>

    <!-- LISTADOS EN GRID -->
    <div class="grid-2" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap:20px;">
        
        <!-- SECCIÓN DE PAGOS SIN CONCILIAR -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">⚠️ Pagos Sin Conciliar (<?= count($pagos) ?>)</h3>
            <div style="max-height:480px; overflow-y:auto; margin-top:15px; padding-right:5px;">
            <?php foreach ($pagos as $p): ?>
                <div style="display:flex; justify-content:space-between; align-items:center; padding:10px; background:#fef2f2; border:1px solid #fecaca; border-radius:6px; margin-bottom:8px; flex-wrap:wrap; gap:8px;">
                    <div>
                        <div style="font-size:13px; font-weight:bold; color:#991b1b;">
                            Venta #<?= $p['venta_id'] ?> — <?= htmlspecialchars($p['cliente'] ?? 'Cliente') ?>
                        </div>
                        <div style="font-size:12px; color:#475569;">
                            <?= htmlspecialchars($p['metodo']) ?>: <b>Bs. <?= number_format($p['monto_bs'], 2) ?></b>
                        </div>
                    </div>
                    
                    <div style="display:flex; gap:6px; align-items:center;">
                        <input id="ref-<?= $p['id'] ?>" class="form-control" placeholder="Ref. Bancaria" style="width:110px; font-size:12px;">
                        <button onclick="conciliar(<?= $p['id'] ?>)" class="btn btn-green btn-sm" title="Marcar como Conciliado">✅</button>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if (empty($pagos)): ?>
                <p style="color:#16a34a; text-align:center; padding:20px; font-weight:bold;">✅ ¡Genial! Todos los pagos del mes están conciliados.</p>
            <?php endif; ?>
            </div>
        </div>

        <!-- SECCIÓN DE PAGOS CONCILIADOS -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">✅ Últimos Conciliados (<?= count($conciliados) ?>)</h3>
            <div style="max-height:480px; overflow-y:auto; margin-top:15px; padding-right:5px;">
            <?php foreach ($conciliados as $c): ?>
                <div style="padding:10px; font-size:12px; border-bottom:1px solid #f1f5f9; display:flex; justify-content:space-between; align-items:center;">
                    <div>
                        <b>#<?= $c['venta_id'] ?></b> — <?= htmlspecialchars($c['cliente'] ?? 'Cliente') ?><br>
                        <span style="color:#64748b;"><?= htmlspecialchars($c['metodo']) ?>: Bs. <?= number_format($c['monto_bs'], 2) ?></span>
                    </div>
                    <div style="background:#f1f5f9; padding:4px 8px; border-radius:4px; font-family:monospace; color:#334155;">
                        Ref: <?= htmlspecialchars($c['ref_conciliacion'] ?? '—') ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if (empty($conciliados)): ?>
                <p style="color:#94a3b8; text-align:center; padding:20px;">No hay movimientos conciliados para este período.</p>
            <?php endif; ?>
            </div>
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
    setTimeout(function() { msgDiv.style.display = 'none'; }, 3000);
}

async function conciliar(id) {
    var ref = document.getElementById('ref-' + id).value.trim();
    var fd = new FormData();
    fd.append('accion', 'conciliar');
    fd.append('pago_id', id);
    fd.append('referencia', ref);

    try {
        var r = await fetch('conciliacion_bancaria.php', { method: 'POST', body: fd });
        var d = await r.json();
        
        if (d.success) {
            location.reload();
        } else {
            showMsg('❌ ' + (d.message || 'Error al procesar la conciliación'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de conexión al servidor', 'error');
    }
}
</script>

<?php include __DIR__ . '/footer.php'; ?>