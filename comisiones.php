<?php
/**
 * Ventrix v7.2 — Comisiones por Vendedor
 */
$page_title = '💵 Comisiones · Ventrix';
session_start(); 

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificación de autenticación y rol
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
$urol = $_SESSION['urol'] ?? $_SESSION['rol'] ?? '';

if (!verificarAdmin(false)) { 
    header('Location: index.php'); 
    exit; 
}

// Guardar porcentaje vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $userId = intval($_POST['usuario_id'] ?? 0);
        $pct = floatval($_POST['pct'] ?? 0);

        if ($userId <= 0) {
            throw new Exception("Usuario inválido.");
        }

        $stmt = $conexion->prepare("UPDATE usuarios SET comision_pct = :p WHERE id = :id");
        $stmt->execute([':p' => $pct, ':id' => $userId]);

        if (function_exists('registrarBitacora')) {
            registrarBitacora('Configurar Comisión', 'usuarios', "Usuario #{$userId} -> {$pct}%");
        }

        echo json_encode(['success' => true]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Obtener vendedores
$usuarios = $conexion->query("SELECT id, nombre, rol, comision_pct FROM usuarios ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);

$mes = $_GET['mes'] ?? date('Y-m');
$desde = $mes . '-01'; 
$hasta = date('Y-m-t', strtotime($desde));

// Calcular comisiones del mes seleccionado
$stmtComisiones = $conexion->prepare("
    SELECT u.id, u.nombre, u.comision_pct, COUNT(v.id) as ventas, COALESCE(SUM(v.total_bs), 0) as total_bs,
           COALESCE(SUM(v.total_bs * u.comision_pct / 100), 0) as comision_bs
    FROM usuarios u 
    LEFT JOIN ventas v ON v.usuario_id = u.id AND DATE(v.created_at) BETWEEN :d AND :h AND v.anulada = 0
    WHERE u.comision_pct > 0 
    GROUP BY u.id 
    ORDER BY comision_bs DESC
");
$stmtComisiones->execute([':d' => $desde, ':h' => $hasta]);
$comisiones = $stmtComisiones->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">💵 Comisiones por Vendedor</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Banner de notificación dinámico -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <!-- CONFIGURACIÓN DE PORCENTAJES -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; color:#1e293b;">⚙️ Configurar % de Comisión</h3>
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:stretch; margin-top:15px;">
        <?php foreach ($usuarios as $u): ?>
            <div style="background:rgba(0,0,0,.03); border:1px solid #e2e8f0; padding:12px 16px; border-radius:8px; text-align:center; min-width:160px;">
                <div style="font-weight:bold; color:#1e293b;"><?= htmlspecialchars($u['nombre']) ?></div>
                <div style="font-size:11px; color:#64748b; text-transform:uppercase; margin-bottom:8px;"><?= htmlspecialchars($u['rol']) ?></div>
                
                <div style="display:flex; align-items:center; justify-content:center; gap:6px;">
                    <input type="number" id="pct-<?= $u['id'] ?>" value="<?= floatval($u['comision_pct']) ?>" step="0.1" min="0" max="100" class="form-control" style="width:75px; text-align:center;">
                    <span style="font-weight:bold; color:#475569;">%</span>
                    <button onclick="guardar(<?= $u['id'] ?>)" class="btn btn-green btn-sm" title="Guardar">💾</button>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    </div>

    <!-- COMISIONES DEL MES -->
    <div class="flex-between mb-10" style="display:flex; justify-content:space-between; align-items:center;">
        <h3 style="margin:0; color:#1e293b;">📊 Reporte de Comisiones</h3>
        <form method="GET" action="comisiones.php" style="margin:0;">
            <input type="month" name="mes" value="<?= htmlspecialchars($mes) ?>" class="form-control" style="width:180px;" onchange="this.form.submit()">
        </form>
    </div>

    <div class="stats-row" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:15px; margin-top:15px;">
    <?php foreach ($comisiones as $c): ?>
        <div class="stat-card" style="border-left:4px solid #f39c12; padding:16px;">
            <div class="stat-label" style="font-size:13px; font-weight:bold; color:#475569;">
                <?= htmlspecialchars($c['nombre']) ?> (<?= floatval($c['comision_pct']) ?>%)
            </div>
            <div class="stat-value" style="color:#f39c12; font-size:22px; font-weight:bold; margin:6px 0;">
                Bs. <?= number_format($c['comision_bs'], 2) ?>
            </div>
            <div style="font-size:12px; color:#64748b;">
                Ventas: <b><?= $c['ventas'] ?></b> | Total Vendido: <b>Bs. <?= number_format($c['total_bs'], 2) ?></b>
            </div>
        </div>
    <?php endforeach; ?>
    </div>

    <?php if (empty($comisiones)): ?>
        <div class="stat-card" style="text-align:center; padding:30px; margin-top:15px; color:#94a3b8;">
            🚫 No hay usuarios con porcentajes de comisión configurados (> 0%) para el período seleccionado.
        </div>
    <?php endif; ?>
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

async function guardar(uid) {
    var pct = document.getElementById('pct-' + uid).value;
    var fd = new FormData();
    fd.append('accion', 'guardar');
    fd.append('usuario_id', uid);
    fd.append('pct', pct);

    try {
        var r = await fetch('comisiones.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) {
            showMsg('✅ Porcentaje de comisión actualizado con éxito', 'success');
        } else {
            showMsg('❌ ' + (d.message || 'Error al guardar la comisión'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de conexión al servidor', 'error');
    }
}
</script>

<?php include __DIR__ . '/footer.php'; ?>