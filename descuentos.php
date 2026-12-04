<?php
/**
 * Ventrix v7.2 — Descuentos Flexibles
 */
$page_title = '🏷️ Descuentos · Ventrix';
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

// Procesamiento de acciones AJAX (Guardar y Eliminar)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'];

    try {
        $conexion->beginTransaction();

        if ($accion === 'guardar') {
            $id = intval($_POST['id'] ?? 0);
            $nombre = trim($_POST['nombre'] ?? '');
            $tipo = $_POST['tipo'] ?? 'porcentaje';
            $valor = floatval($_POST['valor'] ?? 0);
            $aplicaA = $_POST['aplica_a'] ?? 'global';
            $targetId = intval($_POST['target_id'] ?? 0);
            $fechaInicio = !empty($_POST['fecha_inicio']) ? $_POST['fecha_inicio'] : null;
            $fechaFin = !empty($_POST['fecha_fin']) ? $_POST['fecha_fin'] : null;
            $activo = intval($_POST['activo'] ?? 1);

            if ($nombre === '' || $valor < 0) {
                throw new Exception("El nombre del descuento y un valor válido son obligatorios.");
            }

            if ($id > 0) {
                $sql = "UPDATE descuentos SET nombre = :n, tipo = :t, valor = :v, aplica_a = :ap, target_id = :tid, fecha_inicio = :fi, fecha_fin = :ff, activo = :act WHERE id = :id";
                $stmt = $conexion->prepare($sql);
                $stmt->execute([
                    ':n' => $nombre, ':t' => $tipo, ':v' => $valor, ':ap' => $aplicaA,
                    ':tid' => $targetId, ':fi' => $fechaInicio, ':ff' => $fechaFin, ':act' => $activo, ':id' => $id
                ]);
            } else {
                $sql = "INSERT INTO descuentos (nombre, tipo, valor, aplica_a, target_id, fecha_inicio, fecha_fin, activo) VALUES (:n, :t, :v, :ap, :tid, :fi, :ff, :act)";
                $stmt = $conexion->prepare($sql);
                $stmt->execute([
                    ':n' => $nombre, ':t' => $tipo, ':v' => $valor, ':ap' => $aplicaA,
                    ':tid' => $targetId, ':fi' => $fechaInicio, ':ff' => $fechaFin, ':act' => $activo
                ]);
            }

            if (function_exists('registrarBitacora')) {
                registrarBitacora(($id > 0 ? 'Actualizar' : 'Crear') . ' Descuento: ' . $nombre, 'descuentos', "Valor: {$valor} ({$tipo})");
            }
        } elseif ($accion === 'eliminar') {
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new Exception("Identificador de descuento inválido.");
            }
            $stmt = $conexion->prepare("DELETE FROM descuentos WHERE id = :id");
            $stmt->execute([':id' => $id]);

            if (function_exists('registrarBitacora')) {
                registrarBitacora('Eliminar Descuento ID #' . $id, 'descuentos', '');
            }
        }

        $conexion->commit();
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// Consultas iniciales de apoyo
$productos = $conexion->query("SELECT id, nombre FROM productos ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$categorias = $conexion->query("SELECT id, nombre FROM categorias ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$clientes = $conexion->query("SELECT id, nombre FROM clientes ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$descuentos = $conexion->query("SELECT * FROM descuentos ORDER BY activo DESC, fecha_inicio DESC")->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🏷️ Descuentos Flexibles y Promociones</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Banner dinámico de notificaciones -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; color:#1e293b; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">➕ Registrar Nuevo Descuento</h3>
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:end; margin-top:14px;">
            <div style="flex:1; min-width:180px;">
                <label style="font-size:11px; color:#64748b; display:block; margin-bottom:4px;">Nombre del Descuento</label>
                <input id="d-nombre" class="form-control" placeholder="Ej. Promo Verano" style="width:100%">
            </div>
            <div>
                <label style="font-size:11px; color:#64748b; display:block; margin-bottom:4px;">Tipo</label>
                <select id="d-tipo" class="form-control" style="width:140px">
                    <option value="porcentaje">% Porcentaje</option>
                    <option value="monto_fijo">Bs. Fijo</option>
                </select>
            </div>
            <div>
                <label style="font-size:11px; color:#64748b; display:block; margin-bottom:4px;">Valor</label>
                <input id="d-valor" type="number" class="form-control" placeholder="0.00" step="0.01" style="width:110px">
            </div>
            <div>
                <label style="font-size:11px; color:#64748b; display:block; margin-bottom:4px;">Aplica a</label>
                <select id="d-aplica" class="form-control" style="width:150px" onchange="toggleTarget()">
                    <option value="global">🌍 Global</option>
                    <option value="producto">📦 Producto</option>
                    <option value="categoria">🏷️ Categoría</option>
                    <option value="cliente">👤 Cliente</option>
                </select>
            </div>
            <div>
                <label style="font-size:11px; color:#64748b; display:block; margin-bottom:4px;">Destino (Target)</label>
                <select id="d-target" class="form-control" style="width:180px; display:none;"></select>
            </div>
            <div>
                <label style="font-size:11px; color:#64748b; display:block; margin-bottom:4px;">Desde</label>
                <input id="d-inicio" type="date" class="form-control" style="width:140px">
            </div>
            <div>
                <label style="font-size:11px; color:#64748b; display:block; margin-bottom:4px;">Hasta</label>
                <input id="d-fin" type="date" class="form-control" style="width:140px">
            </div>
            <div>
                <button onclick="guardar(0)" class="btn btn-green" style="height:38px;" title="Guardar Descuento">💾 Guardar</button>
            </div>
        </div>
    </div>

    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; color:#1e293b; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📋 Listado de Descuentos Activos</h3>
        
        <div class="table-wrap" style="overflow-x:auto; margin-top:14px;">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="background:#f1f5f9; text-align:left;">
                        <th style="padding:10px;">Descuento</th>
                        <th style="padding:10px;">Tipo</th>
                        <th style="padding:10px;">Valor</th>
                        <th style="padding:10px;">Aplica a</th>
                        <th style="padding:10px;">Vigencia</th>
                        <th style="padding:10px; text-align:center;">Estado</th>
                        <th style="padding:10px; text-align:center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($descuentos) === 0): ?>
                    <tr><td colspan="7" style="text-align:center; padding:20px; color:#94a3b8;">No hay descuentos configurados en el sistema</td></tr>
                <?php else: foreach ($descuentos as $d): 
                    $target = 'Global';
                    if ($d['aplica_a'] === 'producto') {
                        foreach ($productos as $p) if ($p['id'] == $d['target_id']) $target = $p['nombre'];
                    } elseif ($d['aplica_a'] === 'categoria') {
                        foreach ($categorias as $c) if ($c['id'] == $d['target_id']) $target = $c['nombre'];
                    } elseif ($d['aplica_a'] === 'cliente') {
                        foreach ($clientes as $c) if ($c['id'] == $d['target_id']) $target = $c['nombre'];
                    }
                    $badgeStyle = $d['activo'] ? 'background:#dcfce7; color:#15803d;' : 'background:#fee2e2; color:#b91c1c;';
                ?>
                    <tr style="border-bottom:1px solid #f1f5f9;">
                        <td style="padding:10px;"><b><?= htmlspecialchars($d['nombre']) ?></b></td>
                        <td style="padding:10px; text-transform:capitalize;"><?= htmlspecialchars($d['tipo']) ?></td>
                        <td style="padding:10px; font-weight:bold; color:#0284c7;">
                            <?= $d['tipo'] === 'porcentaje' ? $d['valor'] . '%' : 'Bs. ' . number_format($d['valor'], 2) ?>
                        </td>
                        <td style="padding:10px;"><?= htmlspecialchars($target) ?></td>
                        <td style="padding:10px; color:#64748b; font-size:12px;">
                            <?= $d['fecha_inicio'] ? date('d/m/Y', strtotime($d['fecha_inicio'])) : '—' ?> → 
                            <?= $d['fecha_fin'] ? date('d/m/Y', strtotime($d['fecha_fin'])) : '—' ?>
                        </td>
                        <td style="padding:10px; text-align:center;">
                            <span style="padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold; <?= $badgeStyle ?>">
                                <?= $d['activo'] ? 'ACTIVO' : 'INACTIVO' ?>
                            </span>
                        </td>
                        <td style="padding:10px; text-align:center;">
                            <button class="btn btn-sm btn-red" onclick="eliminar(<?= $d['id'] ?>)" title="Eliminar Descuento">🗑️ Eliminar</button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
var productos = <?= json_encode($productos) ?>,
    categorias = <?= json_encode($categorias) ?>,
    clientes = <?= json_encode($clientes) ?>;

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

function toggleTarget() {
    var s = document.getElementById('d-aplica'),
        t = document.getElementById('d-target');
    
    if (s.value === 'global') {
        t.style.display = 'none';
        t.innerHTML = '';
        return;
    }

    t.style.display = 'block';
    t.innerHTML = '';
    var items = s.value === 'producto' ? productos : (s.value === 'categoria' ? categorias : clientes);
    
    items.forEach(function(i) {
        var o = document.createElement('option');
        o.value = i.id;
        o.textContent = i.nombre;
        t.appendChild(o);
    });
}

async function guardar(id) {
    var nombre = document.getElementById('d-nombre').value.trim();
    var valor = parseFloat(document.getElementById('d-valor').value) || 0;

    if (!nombre || valor <= 0) {
        showMsg('⚠️ Ingrese un nombre válido y un valor mayor a cero para el descuento', 'error');
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'guardar');
    fd.append('id', id);
    ['nombre', 'tipo', 'valor', 'aplica_a'].forEach(function(k) {
        fd.append(k, document.getElementById('d-' + k).value);
    });
    
    var aplica = document.getElementById('d-aplica').value;
    var targetId = aplica !== 'global' ? document.getElementById('d-target').value : '0';
    fd.append('target_id', targetId);
    fd.append('fecha_inicio', document.getElementById('d-inicio').value);
    fd.append('fecha_fin', document.getElementById('d-fin').value);
    fd.append('activo', 1);

    try {
        var r = await fetch('descuentos.php', { method: 'POST', body: fd });
        var d = await r.json();

        if (d.success) {
            showMsg('✅ Descuento registrado correctamente', 'success');
            setTimeout(function() { location.reload(); }, 1200);
        } else {
            showMsg('❌ ' + (d.message || 'Error al guardar el descuento'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de comunicación con el servidor', 'error');
    }
}

async function eliminar(id) {
    if (!confirm('¿Está seguro de eliminar este descuento del sistema?')) return;

    var fd = new FormData();
    fd.append('accion', 'eliminar');
    fd.append('id', id);

    try {
        var r = await fetch('descuentos.php', { method: 'POST', body: fd });
        var d = await r.json();

        if (d.success) {
            showMsg('✅ Descuento eliminado con éxito', 'success');
            setTimeout(function() { location.reload(); }, 1200);
        } else {
            showMsg('❌ ' + (d.message || 'Error al eliminar el descuento'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de comunicación con el servidor', 'error');
    }
}
</script>

<?php include __DIR__ . '/footer.php'; ?>