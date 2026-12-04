<?php
/**
 * Ventrix v7.2 — Módulo de Listas de Precios Personalizados por Cliente
 */
$page_title = '💲 Precios por Cliente · Ventrix';
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 0;

// Verificación estricta de autenticación y rol de administrador
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
$urol = $_SESSION['urol'] ?? $_SESSION['rol'] ?? '';
if (!verificarAdmin(false)) { 
    header('Location: index.php'); 
    exit; 
}

// Procesar peticiones POST vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar') {
        $cid = intval($_POST['cliente_id'] ?? 0);
        $pid = intval($_POST['producto_id'] ?? 0);
        $precio = floatval($_POST['precio_bs'] ?? 0);

        try {
            if ($cid <= 0 || $pid <= 0 || $precio < 0) {
                throw new Exception("Datos proporcionados inválidos.");
            }

            $stmt = $conexion->prepare("INSERT INTO precios_cliente (cliente_id, producto_id, precio_bs) VALUES (:c, :p, :pr) ON DUPLICATE KEY UPDATE precio_bs = :pr2");
            $stmt->execute([
                ':c' => $cid,
                ':p' => $pid,
                ':pr' => $precio,
                ':pr2' => $precio
            ]);

            if (function_exists('registrarBitacora')) {
                registrarBitacora('Precio especial asignado (Cliente ID: ' . $cid . ')', 'precios_cliente', "Producto ID: {$pid} · Precio: Bs. " . number_format($precio, 2));
            }

            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if ($accion === 'eliminar') {
        $id = intval($_POST['id'] ?? 0);
        try {
            $stmt = $conexion->prepare("DELETE FROM precios_cliente WHERE id = :id");
            $stmt->execute([':id' => $id]);

            if (function_exists('registrarBitacora')) {
                registrarBitacora('Precio especial eliminado ID: ' . $id, 'precios_cliente');
            }

            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// Consultas de datos para la vista
$clientes = $conexion->query("SELECT id, nombre FROM clientes ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$productos = $conexion->query("SELECT id, codigo, nombre, precio_bs, precio_usd FROM productos ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);

$clienteSel = intval($_GET['cliente_id'] ?? 0);
$precios = [];
if ($clienteSel > 0) {
    $stmt = $conexion->prepare("SELECT pc.*, p.nombre as producto_nombre, p.precio_bs as precio_normal FROM precios_cliente pc JOIN productos p ON pc.producto_id = p.id WHERE pc.cliente_id = :c ORDER BY p.nombre ASC");
    $stmt->execute([':c' => $clienteSel]);
    $precios = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">💲 Listas de Precios Especiales por Cliente</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Selector de Cliente -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">👤 Seleccionar Cliente</h3>
        <form method="GET" style="display:flex; gap:12px; align-items:end; margin-top:14px; flex-wrap:wrap;">
            <div style="flex:2; min-width:260px;">
                <label style="font-size:11px; display:block; margin-bottom:4px;">Cliente Asociado</label>
                <select name="cliente_id" class="form-control" style="width:100%;">
                    <option value="">-- Seleccione un cliente --</option>
                    <?php foreach ($clientes as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $c['id'] == $clienteSel ? 'selected' : '' ?>><?= htmlspecialchars($c['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-blue" style="height:38px;">🔍 Ver Precios Asignados</button>
            </div>
        </form>
    </div>

    <?php if ($clienteSel > 0): ?>
    <!-- Asignar Precio Especial -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">➕ Asignar Precio Especial a Producto</h3>
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:end; margin-top:14px;">
            <div style="flex:2; min-width:240px;">
                <label style="font-size:11px; display:block; margin-bottom:4px;">Producto</label>
                <select id="pc-prod" class="form-control" style="width:100%;">
                    <?php foreach ($productos as $p): 
                        $precioEfectivo = function_exists('precioVentaEfectivo') ? precioVentaEfectivo($p, $tasa) : floatval($p['precio_bs']);
                    ?>
                        <option value="<?= $p['id'] ?>" data-normal="<?= $precioEfectivo ?>">
                            <?= htmlspecialchars(($p['codigo'] ? $p['codigo'] . ' - ' : '') . $p['nombre']) ?> (Normal: Bs. <?= number_format($precioEfectivo, 2) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex:1; min-width:150px;">
                <label style="font-size:11px; display:block; margin-bottom:4px;">Precio Especial (Bs.)</label>
                <input id="pc-precio" type="number" class="form-control" placeholder="0.00" step="0.01" min="0" style="width:100%;" onfocus="if(!this.value) this.value=document.getElementById('pc-prod').selectedOptions[0].dataset.normal;">
            </div>
            <div>
                <button onclick="guardar()" class="btn btn-green" style="height:38px;">💾 Asignar Precio</button>
            </div>
        </div>
    </div>

    <!-- Listado de Precios Especiales -->
    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📋 Precios Diferenciados Activos</h3>
        <div class="table-wrap" style="overflow-x:auto; margin-top:14px;">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="background:#f1f5f9; text-align:left;">
                        <th style="padding:10px;">Producto</th>
                        <th style="padding:10px; text-align:right;">Precio Normal</th>
                        <th style="padding:10px; text-align:right;">Precio Especial</th>
                        <th style="padding:10px; text-align:center;">Diferencia / Descuento</th>
                        <th style="padding:10px; text-align:center;">Acción</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($precios)): ?>
                    <tr><td colspan="5" style="text-align:center; color:#94a3b8; padding:30px;">Este cliente no cuenta con precios especiales registrados</td></tr>
                <?php else: foreach ($precios as $pr): 
                    $dif = floatval($pr['precio_normal']) - floatval($pr['precio_bs']);
                    $pctDesc = $pr['precio_normal'] > 0 ? round(($dif / $pr['precio_normal']) * 100) : 0;
                ?>
                    <tr style="border-bottom:1px solid #f1f5f9;">
                        <td style="padding:10px; font-weight:bold;"><?= htmlspecialchars($pr['producto_nombre']) ?></td>
                        <td style="padding:10px; text-align:right;">Bs. <?= number_format(floatval($pr['precio_normal']), 2) ?></td>
                        <td style="padding:10px; text-align:right; color:#16a34a; font-weight:bold;">Bs. <?= number_format(floatval($pr['precio_bs']), 2) ?></td>
                        <td style="padding:10px; text-align:center; color:<?= $dif >= 0 ? '#16a34a' : '#dc2626' ?>; font-weight:bold;">
                            <?= ($dif >= 0 ? '-' : '+') . 'Bs. ' . number_format(abs($dif), 2) ?> (<?= ($pctDesc >= 0 ? '-' : '+') . abs($pctDesc) ?>%)
                        </td>
                        <td style="padding:10px; text-align:center;">
                            <button class="btn btn-sm" style="background:#dc2626; color:#fff;" onclick="eliminar(<?= $pr['id'] ?>)">🗑 Eliminar</button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
async function guardar() {
    var prodId = document.getElementById('pc-prod').value;
    var precioVal = document.getElementById('pc-precio').value;

    if (!prodId || !precioVal || parseFloat(precioVal) < 0) {
        alert('❌ Por favor seleccione un producto e ingrese un precio válido.');
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'guardar');
    fd.append('cliente_id', '<?= $clienteSel ?>');
    fd.append('producto_id', prodId);
    fd.append('precio_bs', precioVal);

    try {
        let res = await fetch('precios_cliente.php?cliente_id=<?= $clienteSel ?>', { method: 'POST', body: fd });
        let data = await res.json();
        if (data.success) {
            location.reload();
        } else {
            alert('❌ ' + (data.message || 'Error al guardar el precio especial'));
        }
    } catch (e) {
        alert('❌ Error de comunicación con el servidor.');
    }
}

async function eliminar(id) {
    if (!confirm('¿Está seguro de eliminar este precio especial?')) return;

    var fd = new FormData();
    fd.append('accion', 'eliminar');
    fd.append('id', id);

    try {
        let res = await fetch('precios_cliente.php?cliente_id=<?= $clienteSel ?>', { method: 'POST', body: fd });
        let data = await res.json();
        if (data.success) {
            location.reload();
        } else {
            alert('❌ ' + (data.message || 'No se pudo eliminar el registro'));
        }
    } catch (e) {
        alert('❌ Error de comunicación con el servidor.');
    }
}
</script>

<?php include __DIR__ . '/footer.php'; ?>
