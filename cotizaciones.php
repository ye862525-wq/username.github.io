<?php
/**
 * Ventrix v7.2 — Cotizaciones y Presupuestos
 */
$page_title = '📋 Cotizaciones / Presupuestos · Ventrix';
session_start();

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificación de autenticación
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
if (!verificarAuth(false)) { 
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.0;

// Obtener nombre del negocio
$cfg = $conexion->query("SELECT nombre_negocio FROM config LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$negocio = $cfg['nombre_negocio'] ?? 'Ventrix POS';

// Productos para selección
$productos = $conexion->query("SELECT id, codigo, nombre, precio_bs, precio_usd, stock FROM productos WHERE stock > 0 ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);

// Cotizaciones existentes
$cotizaciones = $conexion->query("SELECT * FROM cotizaciones ORDER BY created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);

// Procesar creación de cotización vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear_cotizacion') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $cliente = trim($_POST['cliente'] ?? 'Público General');
    $telefono = trim($_POST['telefono'] ?? '');
    $items = json_decode($_POST['items'] ?? '[]', true);
    $notas = trim($_POST['notas'] ?? '');
    
    if (empty($items)) {
        echo json_encode(['success' => false, 'message' => 'Agregue productos a la cotización']);
        exit;
    }
    
    $conexion->beginTransaction();
    try {
        $totalBs = 0;
        foreach ($items as $item) {
            $totalBs += floatval($item['cantidad']) * floatval($item['precio_bs']);
        }
        
        $validezDias = intval($_POST['validez_dias'] ?? 15);
        $fechaVenc = date('Y-m-d', strtotime("+{$validezDias} days"));
        
        $stmt = $conexion->prepare("INSERT INTO cotizaciones (cliente, telefono, total_bs, tasa_bcv, estado, validez_dias, fecha_vencimiento, notas) VALUES (:cli, :tel, :tot, :tasa, 'pendiente', :vd, :fv, :notas)");
        $stmt->execute([
            ':cli'   => $cliente, 
            ':tel'   => $telefono, 
            ':tot'   => $totalBs, 
            ':tasa'  => $tasa, 
            ':vd'    => $validezDias, 
            ':fv'    => $fechaVenc, 
            ':notas' => $notas
        ]);
        $cotId = $conexion->lastInsertId();
        
        $stmtItem = $conexion->prepare("INSERT INTO cotizaciones_items (cotizacion_id, producto_id, producto_nombre, cantidad, precio_bs, total_bs) VALUES (:cid, :pid, :pn, :cant, :prec, :tot)");
        foreach ($items as $item) {
            $cant = floatval($item['cantidad']);
            $prec = floatval($item['precio_bs']);
            $stmtItem->execute([
                ':cid'  => $cotId, 
                ':pid'  => $item['producto_id'], 
                ':pn'   => $item['producto_nombre'], 
                ':cant' => $cant, 
                ':prec' => $prec, 
                ':tot'  => $cant * $prec
            ]);
        }
        
        if (function_exists('registrarBitacora')) {
            registrarBitacora('Cotización #' . $cotId, 'cotizaciones', "Cliente: {$cliente} - Total: Bs. {$totalBs}");
        }
        $conexion->commit();
        
        echo json_encode(['success' => true, 'id' => $cotId, 'total_bs' => $totalBs]);
    } catch (Exception $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// Convertir cotización a venta vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'convertir_a_venta') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $cotId = intval($_POST['cotizacion_id'] ?? 0);
    
    $stmt = $conexion->prepare("SELECT * FROM cotizaciones WHERE id = :id");
    $stmt->execute([':id' => $cotId]);
    $cot = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$cot) {
        echo json_encode(['success' => false, 'message' => 'Cotización no encontrada']);
        exit;
    }
    
    $conexion->beginTransaction();
    try {
        $stmtVenta = $conexion->prepare("INSERT INTO ventas (total_bs, tasa_bcv, cliente, created_at) VALUES (:tot, :tasa, :cli, NOW())");
        $stmtVenta->execute([':tot' => $cot['total_bs'], ':tasa' => $cot['tasa_bcv'], ':cli' => $cot['cliente']]);
        $ventaId = $conexion->lastInsertId();
        
        $stmtItems = $conexion->prepare("SELECT * FROM cotizaciones_items WHERE cotizacion_id = :id");
        $stmtItems->execute([':id' => $cotId]);
        $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

        $stmtVentaItem = $conexion->prepare("INSERT INTO ventas_items (venta_id, producto_id, producto_nombre, cantidad, precio_unitario_bs, total_bs) VALUES (:vid, :pid, :pn, :cant, :prec, :tot)");
        $stmtProd = $conexion->prepare("SELECT stock FROM productos WHERE id = :pid");
        $stmtUpdStock = $conexion->prepare("UPDATE productos SET stock = :s WHERE id = :pid");

        foreach ($items as $item) {
            $stmtVentaItem->execute([
                ':vid'  => $ventaId, 
                ':pid'  => $item['producto_id'], 
                ':pn'   => $item['producto_nombre'], 
                ':cant' => $item['cantidad'], 
                ':prec' => $item['precio_bs'], 
                ':tot'  => $item['total_bs']
            ]);
            
            $stmtProd->execute([':pid' => $item['producto_id']]);
            $prod = $stmtProd->fetch(PDO::FETCH_ASSOC);
            
            $stockAntes = floatval($prod['stock'] ?? 0);
            $stockNuevo = max(0, $stockAntes - floatval($item['cantidad']));
            
            $stmtUpdStock->execute([':s' => $stockNuevo, ':pid' => $item['producto_id']]);
            
            if (function_exists('registrarKardex')) {
                registrarKardex($item['producto_id'], $item['producto_nombre'], 'venta', $item['cantidad'], $stockAntes, $stockNuevo, $ventaId, 'venta');
            }
        }
        
        $conexion->prepare("UPDATE cotizaciones SET estado = 'convertida', venta_id = :vid WHERE id = :id")->execute([':vid' => $ventaId, ':id' => $cotId]);
        
        if (function_exists('registrarBitacora')) {
            registrarBitacora('Cotización→Venta #' . $ventaId, 'cotizaciones', "Cotización {$cotId} convertida a venta {$ventaId}");
        }
        $conexion->commit();
        
        echo json_encode(['success' => true, 'venta_id' => $ventaId]);
    } catch (Exception $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// Obtener items de cotización vía GET
if (($_GET['accion'] ?? '') === 'ver_items') {
    header('Content-Type: application/json; charset=utf-8');
    $cotId = intval($_GET['id'] ?? 0);
    $stmt = $conexion->prepare("SELECT * FROM cotizaciones_items WHERE cotizacion_id = :id");
    $stmt->execute([':id' => $cotId]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📋 Cotizaciones / Presupuestos</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Banner dinámico de notificaciones -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <!-- BLOQUE FORMULARIO NUEVA COTIZACIÓN -->
    <div class="stat-card" style="margin-bottom:25px; padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📝 Nueva Cotización</h3>
         <style>
input{
    color: white;
}select{
   color: white; 
}option{
    background-color: #1a1a2e;
}
</style>
        <form id="cotizacion-form">
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:15px; margin-bottom:15px;">
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:13px;">Cliente</label>
                    <input type="text" id="cot-cliente" name="cliente" class="form-control" placeholder="Nombre del cliente" required>
                </div>
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:13px;">Teléfono</label>
                    <input type="text" id="cot-telefono" name="telefono" class="form-control" placeholder="0412-XXXXXXX">
                </div>
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:13px;">Validez (días)</label>
                    <input type="number" id="cot-validez" name="validez_dias" class="form-control" value="15" min="1" max="90">
                </div>
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:13px;">Tasa BCV</label>
                    <input type="text" class="form-control" value="Bs. <?= number_format($tasa, 2) ?>" disabled style="background:#f1f5f9; color:#64748b;">
                </div>
            </div>

            <h4 style="margin:20px 0 10px 0; font-size:14px;">Seleccionar Productos</h4>
            <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:15px;">
                <select id="producto-select" class="form-control" style="flex:1; min-width:250px;">
                    <option value="">Buscar producto...</option>
                    <?php foreach ($productos as $p): 
                        $pEfectivo = function_exists('precioVentaEfectivo') ? precioVentaEfectivo($p, $tasa) : $p['precio_bs'];
                    ?>
                    <option value="<?= $p['id'] ?>" 
                        data-nombre="<?= htmlspecialchars($p['nombre']) ?>"
                        data-precio-bs="<?= $pEfectivo ?>"
                        data-stock="<?= $p['stock'] ?>">
                        <?= htmlspecialchars($p['codigo'] ? $p['codigo'].' - ' : '') . htmlspecialchars($p['nombre']) ?> (Bs. <?= number_format($pEfectivo, 2) ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
                <input type="number" id="cantidad-input" class="form-control" placeholder="Cant" min="0.01" step="0.01" value="1" style="width:100px;">
                <button type="button" class="btn btn-blue" onclick="agregarProducto()">➕ Agregar</button>
            </div>

            <!-- TABLA DINÁMICA DE ÍTEMS -->
            <div class="table-wrap" style="margin-bottom:20px; overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="background:#f1f5f9; text-align:left;">
                            <th style="padding:8px;">Producto</th>
                            <th style="padding:8px; width:100px;">Cant</th>
                            <th style="padding:8px; width:130px;">Precio Unit.</th>
                            <th style="padding:8px; width:130px;">Subtotal</th>
                            <th style="padding:8px; width:60px; text-align:center;">Acción</th>
                        </tr>
                    </thead>
                    <tbody id="items-cotizacion">
                        <tr>
                            <td colspan="5" style="text-align:center; color:#94a3b8; padding:15px;">No has agregado productos a la cotización</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:20px; flex-wrap:wrap;">
                <div style="flex:1; min-width:280px;">
                    <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:13px;">Notas / Condiciones</label>
                    <textarea id="cot-notas" name="notas" class="form-control" rows="3" placeholder="Observaciones, validez de la oferta, etc."></textarea>
                </div>
                <div style="text-align:right;">
                    <h3 style="margin:0 0 10px 0;">Total: <span style="color:#16a34a;">Bs. <span id="cot-total">0.00</span></span></h3>
                    <button type="submit" class="btn btn-green btn-lg" style="font-weight:bold;">💾 Guardar Cotización</button>
                </div>
            </div>
        </form>
    </div>

    <!-- LISTADO DE COTIZACIONES -->
    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px;">📋 Cotizaciones Recientes</h3>
        <div class="table-wrap" style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="background:#f1f5f9; text-align:left;">
                        <th style="padding:8px;">#</th>
                        <th style="padding:8px;">Cliente</th>
                        <th style="padding:8px;">Teléfono</th>
                        <th style="padding:8px;">Total Bs.</th>
                        <th style="padding:8px;">Estado</th>
                        <th style="padding:8px;">Vence</th>
                        <th style="padding:8px;">Fecha</th>
                        <th style="padding:8px; text-align:center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($cotizaciones)): ?>
                        <tr><td colspan="8" style="text-align:center; color:#94a3b8; padding:20px;">No hay cotizaciones registradas.</td></tr>
                    <?php else: ?>
                        <?php foreach ($cotizaciones as $c): ?>
                        <tr style="border-bottom:1px solid #f1f5f9;">
                            <td style="padding:8px;"><b>#<?= $c['id'] ?></b></td>
                            <td style="padding:8px;"><?= htmlspecialchars($c['cliente']) ?></td>
                            <td style="padding:8px;"><?= htmlspecialchars($c['telefono'] ?? '—') ?></td>
                            <td style="padding:8px; font-weight:bold;">Bs. <?= number_format($c['total_bs'], 2) ?></td>
                            <td style="padding:8px;">
                                <?php 
                                    $e = $c['estado'];
                                    $styleBadge = ($e === 'pendiente') 
                                        ? 'background:#fef3c7; color:#d97706;' 
                                        : (($e === 'convertida') ? 'background:#dcfce7; color:#15803d;' : 'background:#fee2e2; color:#b91c1c;');
                                ?>
                                <span style="padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold; <?= $styleBadge ?>">
                                    <?= strtoupper($e) ?>
                                </span>
                            </td>
                            <td style="padding:8px;"><?= $c['fecha_vencimiento'] ? date('d/m/Y', strtotime($c['fecha_vencimiento'])) : '-' ?></td>
                            <td style="padding:8px;"><?= date('d/m/Y h:i A', strtotime($c['created_at'])) ?></td>
                            <td style="padding:8px; text-align:center; display:flex; gap:4px; justify-content:center;">
                                <?php if ($c['estado'] === 'pendiente'): ?>
                                <button class="btn btn-sm btn-green" onclick="convertirAVenta(<?= $c['id'] ?>)" title="Convertir en Venta">💰 Vender</button>
                                <?php endif; ?>
                                <button class="btn btn-sm btn-blue" onclick="verItems(<?= $c['id'] ?>)" title="Ver Detalle">👁️ Ver</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL PARA VER DETALLE -->
<div id="md" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center; z-index:1000;">
    <div style="background:#fff; padding:20px; border-radius:8px; width:90%; max-width:550px; position:relative;">
        <button onclick="closeModal()" style="position:absolute; top:10px; right:15px; border:none; background:none; font-size:20px; cursor:pointer;">&times;</button>
        <h3 style="margin-top:0;" id="modal-title">📦 Detalle de Cotización</h3>
        <div id="modal-content" style="margin-top:15px; max-height:400px; overflow-y:auto;"></div>
    </div>
</div>

<script>
var itemsCotizacion = [];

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

function agregarProducto() {
    var sel = document.getElementById('producto-select');
    var opt = sel.options[sel.selectedIndex];
    if (!opt.value) return;
    
    var id = opt.value;
    var nombre = opt.getAttribute('data-nombre');
    var precio = parseFloat(opt.getAttribute('data-precio-bs')) || 0;
    var cant = parseFloat(document.getElementById('cantidad-input').value) || 1;
    
    var existente = itemsCotizacion.find(function(i) { return i.producto_id == id; });
    if (existente) {
        existente.cantidad += cant;
    } else {
        itemsCotizacion.push({
            producto_id: id,
            producto_nombre: nombre,
            cantidad: cant,
            precio_bs: precio
        });
    }
    
    renderItems();
    document.getElementById('cantidad-input').value = 1;
    sel.value = '';
}

function renderItems() {
    var tbody = document.getElementById('items-cotizacion');
    var html = '';
    var total = 0;

    if (itemsCotizacion.length === 0) {
        html = '<tr><td colspan="5" style="text-align:center; color:#94a3b8; padding:15px;">No has agregado productos a la cotización</td></tr>';
    } else {
        itemsCotizacion.forEach(function(item, i) {
            var subtotal = item.cantidad * item.precio_bs;
            total += subtotal;
            html += '<tr style="border-bottom:1px solid #f1f5f9;">' +
                '<td style="padding:8px;"><b>' + item.producto_nombre + '</b></td>' +
                '<td style="padding:8px;">' + item.cantidad + '</td>' +
                '<td style="padding:8px;">Bs. ' + item.precio_bs.toFixed(2) + '</td>' +
                '<td style="padding:8px; font-weight:bold;">Bs. ' + subtotal.toFixed(2) + '</td>' +
                '<td style="padding:8px; text-align:center;"><button type="button" class="btn btn-sm btn-red" onclick="itemsCotizacion.splice(' + i + ',1); renderItems()">🗑</button></td>' +
                '</tr>';
        });
    }

    tbody.innerHTML = html;
    document.getElementById('cot-total').textContent = total.toFixed(2);
}

document.getElementById('cotizacion-form').addEventListener('submit', async function(e) {
    e.preventDefault();
    if (itemsCotizacion.length === 0) { 
        showMsg('⚠️ Agregue al menos un producto a la cotización', 'error'); 
        return; 
    }
    
    var fd = new FormData();
    fd.append('accion', 'crear_cotizacion');
    fd.append('cliente', document.getElementById('cot-cliente').value);
    fd.append('telefono', document.getElementById('cot-telefono').value);
    fd.append('validez_dias', document.getElementById('cot-validez').value);
    fd.append('notas', document.getElementById('cot-notas').value);
    fd.append('items', JSON.stringify(itemsCotizacion));

    try {
        var r = await fetch('cotizaciones.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) {
            showMsg('✅ Cotización #' + d.id + ' creada exitosamente', 'success');
            setTimeout(function() { location.reload(); }, 1200);
        } else {
            showMsg('❌ ' + (d.message || 'Error al procesar solicitud'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de conexión al servidor', 'error');
    }
});

async function convertirAVenta(id) {
    if (!confirm('¿Convertir cotización #' + id + ' a venta? Esto descontará los productos del inventario.')) return;
    
    var fd = new FormData();
    fd.append('accion', 'convertir_a_venta');
    fd.append('cotizacion_id', id);

    try {
        var r = await fetch('cotizaciones.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) {
            showMsg('✅ Venta #' + d.venta_id + ' generada con éxito', 'success');
            setTimeout(function() { location.reload(); }, 1200);
        } else {
            showMsg('❌ ' + (d.message || 'Error al convertir cotización'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de comunicación con el servidor', 'error');
    }
}

async function verItems(id) {
    try {
        var r = await fetch('cotizaciones.php?accion=ver_items&id=' + id);
        var items = await r.json();
        var c = document.getElementById('modal-content');
        document.getElementById('modal-title').textContent = '📦 Cotización #' + id;

        if (items && items.length > 0) {
            var html = '<table style="width:100%; border-collapse:collapse; font-size:12px;">' +
                '<thead><tr style="background:#f1f5f9; text-align:left;"><th style="padding:6px;">Producto</th><th style="padding:6px;">Cant.</th><th style="padding:6px;">Precio U.</th><th style="padding:6px;">Total</th></tr></thead><tbody>';
            items.forEach(function(i) {
                html += '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:6px;">' + i.producto_nombre + '</td><td style="padding:6px;">' + i.cantidad + '</td><td style="padding:6px;">Bs. ' + parseFloat(i.precio_bs).toFixed(2) + '</td><td style="padding:6px; font-weight:bold;">Bs. ' + parseFloat(i.total_bs).toFixed(2) + '</td></tr>';
            });
            html += '</tbody></table>';
            c.innerHTML = html;
        } else {
            c.innerHTML = '<p style="color:#64748b; text-align:center;">Sin ítems registrados</p>';
        }
        document.getElementById('md').style.display = 'flex';
    } catch (err) {
        showMsg('❌ Error al cargar los ítems', 'error');
    }
}

function closeModal() {
    document.getElementById('md').style.display = 'none';
}
</script>

<?php include __DIR__ . '/footer.php'; ?>