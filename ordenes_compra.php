<?php
$page_title = '📦 Órdenes de Compra';
session_start();
require_once 'conexion.php';

if (!isset($_SESSION['uid'])) { 
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 45;

$proveedores = $conexion->query("SELECT id, nombre FROM proveedores ORDER BY nombre")->fetchAll();
$productos = $conexion->query("SELECT id, codigo, nombre, costo_bs, costo_usd FROM productos ORDER BY nombre")->fetchAll();
$ordenes = $conexion->query("SELECT * FROM ordenes_compra ORDER BY created_at DESC LIMIT 50")->fetchAll();

// ── CREAR ÓRDEN DE COMPRA ──
if (($_POST['accion'] ?? '') === 'crear_orden') {
    header('Content-Type: application/json; charset=utf-8');
    $proveedorId = intval($_POST['proveedor_id'] ?? 0);
    $proveedorNombre = trim($_POST['proveedor_nombre'] ?? '');
    $items = json_decode($_POST['items'] ?? '[]', true);
    
    if (empty($items)) {
        echo json_encode(['success' => false, 'message' => 'Agrega productos a la orden.']);
        exit;
    }
    
    $conexion->beginTransaction();
    try {
        $totalBs = 0;
        foreach ($items as $item) {
            $totalBs += floatval($item['cantidad']) * floatval($item['costo_bs']);
        }
        
        $stmt = $conexion->prepare("INSERT INTO ordenes_compra (proveedor_id, proveedor_nombre, total_bs, tasa, estado, fecha_esperada, notas) VALUES (:pid, :pn, :tot, :tasa, 'borrador', :fe, :notas)");
        $stmt->execute([
            ':pid'   => $proveedorId,
            ':pn'    => $proveedorNombre,
            ':tot'   => $totalBs,
            ':tasa'  => $tasa,
            ':fe'    => $_POST['fecha_esperada'] ?: null,
            ':notas' => $_POST['notas'] ?? ''
        ]);
        $ordenId = $conexion->lastInsertId();
        
        foreach ($items as $item) {
            $stmt2 = $conexion->prepare("INSERT INTO ordenes_compra_items (orden_id, producto_id, producto_nombre, cantidad, costo_estimado_bs, total_bs) VALUES (:oid, :pid, :pn, :cant, :costo, :tot)");
            $stmt2->execute([
                ':oid'   => $ordenId, 
                ':pid'   => $item['producto_id'], 
                ':pn'    => $item['producto_nombre'], 
                ':cant'  => $item['cantidad'], 
                ':costo' => $item['costo_bs'], 
                ':tot'   => $item['cantidad'] * $item['costo_bs']
            ]);
        }
        
        if (function_exists('registrarBitacora')) {
            registrarBitacora('OC #' . $ordenId, 'ordenes_compra', "Proveedor: {$proveedorNombre} - Total: Bs {$totalBs}");
        }
        $conexion->commit();
        
        echo json_encode(['success' => true, 'id' => $ordenId, 'total_bs' => $totalBs]);
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── CAMBIAR ESTADO ──
if (($_POST['accion'] ?? '') === 'cambiar_estado') {
    header('Content-Type: application/json; charset=utf-8');
    $ordenId = intval($_POST['orden_id'] ?? 0);
    $estado = $_POST['estado'] ?? '';
    
    $conexion->prepare("UPDATE ordenes_compra SET estado = :e WHERE id = :id")->execute([':e' => $estado, ':id' => $ordenId]);
    if (function_exists('registrarBitacora')) {
        registrarBitacora('OC #' . $ordenId . ' → ' . $estado, 'ordenes_compra');
    }
    echo json_encode(['success' => true]);
    exit;
}

// ── CONVERTIR OC A COMPRA ──
if (($_POST['accion'] ?? '') === 'convertir_a_compra') {
    header('Content-Type: application/json; charset=utf-8');
    $ordenId = intval($_POST['orden_id'] ?? 0);
    
    $stmtO = $conexion->prepare("SELECT * FROM ordenes_compra WHERE id = :id");
    $stmtO->execute([':id' => $ordenId]);
    $orden = $stmtO->fetch();

    if (!$orden) {
        echo json_encode(['success' => false, 'message' => 'Orden no encontrada.']);
        exit;
    }
    
    $conexion->beginTransaction();
    try {
        $stmt = $conexion->prepare("INSERT INTO compras (proveedor, total_bs, tasa) VALUES (:prov, :tot, :tasa)");
        $stmt->execute([':prov' => $orden['proveedor_nombre'], ':tot' => $orden['total_bs'], ':tasa' => $orden['tasa']]);
        $compraId = $conexion->lastInsertId();
        
        $stmtItems = $conexion->prepare("SELECT * FROM ordenes_compra_items WHERE orden_id = :id");
        $stmtItems->execute([':id' => $ordenId]);
        $items = $stmtItems->fetchAll();

        foreach ($items as $item) {
            $stmt2 = $conexion->prepare("INSERT INTO compras_items (compra_id, producto_id, producto_nombre, cantidad, costo_unitario_bs, total_bs) VALUES (:cid, :pid, :pn, :cant, :costo, :tot)");
            $stmt2->execute([
                ':cid'   => $compraId, 
                ':pid'   => $item['producto_id'], 
                ':pn'    => $item['producto_nombre'], 
                ':cant'  => $item['cantidad'], 
                ':costo' => $item['costo_estimado_bs'], 
                ':tot'   => $item['total_bs']
            ]);
            
            // Aumentar inventario
            $pQuery = $conexion->prepare("SELECT * FROM productos WHERE id = :pid");
            $pQuery->execute([':pid' => $item['producto_id']]);
            $prod = $pQuery->fetch();

            if ($prod) {
                $stockAntes = floatval($prod['stock']);
                $stockNuevo = $stockAntes + floatval($item['cantidad']);
                
                $upd = $conexion->prepare("UPDATE productos SET stock = :s WHERE id = :pid");
                $upd->execute([':s' => $stockNuevo, ':pid' => $item['producto_id']]);

                if (function_exists('registrarKardex')) {
                    registrarKardex($item['producto_id'], $item['producto_nombre'], 'compra', $item['cantidad'], $stockAntes, $stockNuevo, $compraId, 'compra');
                }
            }
        }
        
        $conexion->prepare("UPDATE ordenes_compra SET estado = 'completa', compra_id = :cid WHERE id = :id")->execute([':cid' => $compraId, ':id' => $ordenId]);
        
        if (function_exists('registrarBitacora')) {
            registrarBitacora('OC→Compra #' . $compraId, 'ordenes_compra', "OC {$ordenId} recibida como compra {$compraId}");
        }
        $conexion->commit();
        
        echo json_encode(['success' => true, 'compra_id' => $compraId]);
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── VER ITEMS ──
if (($_GET['accion'] ?? '') === 'ver_items') {
    header('Content-Type: application/json; charset=utf-8');
    $ordenId = intval($_GET['id'] ?? 0);
    $stmtItems = $conexion->prepare("SELECT * FROM ordenes_compra_items WHERE orden_id = :id");
    $stmtItems->execute([':id' => $ordenId]);
    echo json_encode($stmtItems->fetchAll());
    exit;
}
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="contenedor" style="max-width:100%">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📦 Órdenes de Compra</h2>
        <div style="display:flex; gap:8px;">
            <a href="compras.php" class="btn">← Compras</a>
            <a href="dashboard.php" class="btn btn-blue">📊 Dashboard</a>
        </div>
    </div>

    <!-- Nueva Orden -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px; border-bottom:1px solid #eee; padding-bottom:8px">📝 Nueva Orden de Compra</h3>
        <form id="orden-form">
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:15px; margin-bottom:20px;">
                <div style="grid-column: span 2;">
                    <label style="display:block; font-weight:bold; margin-bottom:5px">Proveedor</label>
                    <select name="proveedor_id" class="form-control" id="proveedor-select" onchange="
                        var opt = this.selectedOptions[0];
                        document.getElementById('proveedor_nombre').value = opt.dataset.nombre || '';
                    ">
                        <option value="">Seleccionar proveedor...</option>
                        <?php foreach ($proveedores as $p): ?>
                        <option value="<?= $p['id'] ?>" data-nombre="<?= htmlspecialchars($p['nombre']) ?>"><?= htmlspecialchars($p['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="proveedor_nombre" id="proveedor_nombre">
                </div>
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px">Fecha Esperada</label>
                    <input type="date" name="fecha_esperada" class="form-control">
                </div>
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px">Tasa Oficial</label>
                    <input type="text" class="form-control" value="Bs. <?= number_format($tasa, 2) ?>" disabled style="background:#f4f4f4">
                </div>
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px">Estado Inicial</label>
                    <input type="text" class="form-control" value="Borrador" disabled style="background:#f4f4f4">
                </div>
            </div>
            
            <h4 style="margin-bottom:10px; border-bottom:1px solid #f0f0f0; padding-bottom:5px">Agregar Productos</h4>
            <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:15px;">
                <div style="flex:2; min-width:250px;">
                    <select id="producto-select" class="form-control">
                        <option value="">Buscar producto...</option>
                        <?php foreach ($productos as $p): 
                            $costoBs = function_exists('costoEfectivo') ? costoEfectivo($p, $tasa) : (floatval($p['costo_bs']) > 0 ? floatval($p['costo_bs']) : floatval($p['costo_usd']) * $tasa);
                        ?>
                        <option value="<?= $p['id'] ?>"
                            data-nombre="<?= htmlspecialchars($p['nombre']) ?>"
                            data-costo-bs="<?= $costoBs ?>">
                            <?= htmlspecialchars($p['codigo'] ? $p['codigo'].' - ' : '') . htmlspecialchars($p['nombre']) ?> (Costo Bs. <?= number_format($costoBs, 2) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="width:120px;">
                    <input type="number" id="cantidad-input" class="form-control" placeholder="Cant" min="0.01" step="0.01" value="1">
                </div>
                <button type="button" class="btn btn-blue" onclick="agregarProducto()">+ Agregar Item</button>
            </div>
            
            <div class="table-wrap mb-20" style="background:#fff;">
                <table>
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th style="width:120px">Cantidad</th>
                            <th style="width:140px">Costo Unit. (Bs)</th>
                            <th style="width:140px">Subtotal</th>
                            <th style="width:60px; text-align:center">Acción</th>
                        </tr>
                    </thead>
                    <tbody id="items-orden-tbody">
                        <tr><td colspan="5" style="text-align:center; color:#888; padding:15px;">No se han agregado productos a la orden.</td></tr>
                    </tbody>
                </table>
            </div>
            
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:20px; align-items:end;">
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px">Notas / Observaciones</label>
                    <textarea name="notas" class="form-control" rows="2" placeholder="Observaciones adicionales sobre esta orden..."></textarea>
                </div>
                <div style="text-align:right;">
                    <h3 style="margin-bottom:10px;">Total Estimado: <span class="text-green">Bs. <span id="oc-total">0.00</span></span></h3>
                    <button type="submit" class="btn btn-green btn-lg">📦 Guardar Órden de Compra</button>
                </div>
            </div>
        </form>
    </div>

    <!-- Listado -->
    <div>
        <h3 style="margin-bottom:15px">📋 Órdenes Recientes</h3>
        <div class="table-wrap">
            <table style="min-width: 850px;">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Proveedor</th>
                        <th>Total Bs.</th>
                        <th>Estado</th>
                        <th>F. Esperada</th>
                        <th>Fecha Creación</th>
                        <th style="text-align:center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($ordenes)): foreach ($ordenes as $o): 
                    $badgeClass = 'badge-yellow';
                    if ($o['estado'] === 'enviada') $badgeClass = 'badge-blue';
                    elseif ($o['estado'] === 'completa') $badgeClass = 'badge-green';
                    elseif ($o['estado'] === 'cancelada') $badgeClass = 'badge-red';
                ?>
                <tr>
                    <td><b>#<?= $o['id'] ?></b></td>
                    <td><?= htmlspecialchars($o['proveedor_nombre']) ?></td>
                    <td class="fw-bold">Bs. <?= number_format($o['total_bs'], 2) ?></td>
                    <td><span class="badge <?= $badgeClass ?>"><?= strtoupper($o['estado']) ?></span></td>
                    <td><?= $o['fecha_esperada'] ? date('d/m/Y', strtotime($o['fecha_esperada'])) : '-' ?></td>
                    <td><?= date('d/m/Y h:i A', strtotime($o['created_at'])) ?></td>
                    <td style="text-align:center; display:flex; gap:5px; justify-content:center;">
                        <?php if ($o['estado'] === 'borrador'): ?>
                        <button type="button" class="btn btn-sm btn-blue" onclick="cambiarEstado(<?= $o['id'] ?>, 'enviada')">📤 Enviar</button>
                        <?php endif; ?>
                        
                        <?php if (in_array($o['estado'], ['enviada', 'parcial', 'borrador'])): ?>
                        <button type="button" class="btn btn-sm btn-green" onclick="convertirACompra(<?= $o['id'] ?>)">📥 Recibir</button>
                        <?php endif; ?>
                        
                        <?php if (in_array($o['estado'], ['borrador', 'enviada'])): ?>
                        <button type="button" class="btn btn-sm btn-red" onclick="cambiarEstado(<?= $o['id'] ?>, 'cancelada')">✕ Cancelar</button>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-sm" onclick="verItems(<?= $o['id'] ?>)" title="Ver Detalle">👁</button>
                    </td>
                </tr>
                <?php endforeach; else: ?>
                <tr><td colspan="7" style="text-align:center; color:#888; padding:20px;">No hay órdenes de compra registradas.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
var itemsOrden = [];

function agregarProducto() {
    var sel = $('#producto-select');
    var opt = sel.find('option:selected');
    if (!opt.val()) return;
    
    var id = opt.val();
    var nombre = opt.data('nombre');
    var costo = parseFloat(opt.data('costo-bs')) || 0;
    var cant = parseFloat($('#cantidad-input').val()) || 1;
    
    var existente = itemsOrden.find(i => i.producto_id == id);
    if (existente) {
        existente.cantidad += cant;
    } else {
        itemsOrden.push({ producto_id: id, producto_nombre: nombre, cantidad: cant, costo_bs: costo });
    }
    renderItems();
    $('#cantidad-input').val(1);
    sel.val('');
}

function renderItems() {
    var tbody = $('#items-orden-tbody');
    tbody.empty();
    
    if (itemsOrden.length === 0) {
        tbody.append('<tr><td colspan="5" style="text-align:center; color:#888; padding:15px;">No se han agregado productos a la orden.</td></tr>');
        $('#oc-total').text('0.00');
        return;
    }

    var total = 0;
    itemsOrden.forEach(function(item, i) {
        var subtotal = item.cantidad * item.costo_bs;
        total += subtotal;
        
        var tr = '<tr>' +
            '<td><b>' + item.producto_nombre + '</b></td>' +
            '<td>x' + item.cantidad + '</td>' +
            '<td>Bs. ' + item.costo_bs.toFixed(2) + '</td>' +
            '<td class="fw-bold">Bs. ' + subtotal.toFixed(2) + '</td>' +
            '<td style="text-align:center"><button type="button" class="btn btn-sm btn-red" onclick="itemsOrden.splice(' + i + ',1);renderItems()">🗑</button></td>' +
            '</tr>';
        tbody.append(tr);
    });
    
    $('#oc-total').text(total.toFixed(2));
}

$('#orden-form').submit(function(e) {
    e.preventDefault();
    if (itemsOrden.length === 0) { alert('⚠️ Agrega al menos un producto.'); return; }
    
    $.post('ordenes_compra.php', {
        accion: 'crear_orden',
        proveedor_id: $('[name=proveedor_id]').val(),
        proveedor_nombre: $('#proveedor_nombre').val() || 'Sin proveedor',
        fecha_esperada: $('[name=fecha_esperada]').val(),
        notas: $('[name=notas]').val(),
        items: JSON.stringify(itemsOrden)
    }, function(r) {
        if (r.success) { 
            alert('✅ Orden #' + r.id + ' creada exitosamente.'); 
            location.reload(); 
        } else { 
            alert('❌ ' + r.message); 
        }
    }, 'json').fail(function() {
        alert('❌ Error de comunicación con el servidor.');
    });
});

function cambiarEstado(id, estado) {
    if(!confirm('¿Seguro que deseas cambiar el estado de la Orden #' + id + ' a ' + estado.toUpperCase() + '?')) return;
    $.post('ordenes_compra.php', { accion: 'cambiar_estado', orden_id: id, estado: estado }, function(r) {
        if (r.success) location.reload();
    }, 'json');
}

function convertirACompra(id) {
    if (!confirm('¿Recibir mercancía de la Orden #' + id + '? Esto aumentará el inventario en el sistema.')) return;
    $.post('ordenes_compra.php', { accion: 'convertir_a_compra', orden_id: id }, function(r) {
        if (r.success) { 
            alert('✅ Compra #' + r.compra_id + ' registrada y mercancía agregada al inventario.'); 
            location.reload(); 
        } else { 
            alert('❌ ' + r.message); 
        }
    }, 'json');
}

function verItems(id) {
    $.getJSON('ordenes_compra.php?accion=ver_items&id=' + id, function(items) {
        if(!items || items.length === 0) {
            alert('Esta orden no contiene productos registrados.');
            return;
        }
        var msg = 'Detalle de Orden de Compra #' + id + ':\n\n';
        items.forEach(function(i) {
            msg += '• ' + i.producto_nombre + ' | Cantidad: ' + i.cantidad + ' | Total: Bs. ' + parseFloat(i.total_bs).toFixed(2) + '\n';
        });
        alert(msg);
    });
}
</script>

<?php include __DIR__ . '/footer.php'; ?>