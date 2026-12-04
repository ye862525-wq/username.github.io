<?php
$page_title = '🔄 Devoluciones / Notas de Crédito';
session_start();
require_once 'conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificar sesión
if (!verificarAuth(false)) { 
    header('Location: index.php'); 
    exit; 
}

// ── PROCESAR PETICIÓN AJAX (Crear Devolución) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear_devolucion') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    
    $ventaId = intval($_POST['venta_id'] ?? 0);
    $motivo = trim($_POST['motivo'] ?? '');
    $tipo = $_POST['tipo'] ?? 'devolucion';
    $clienteNom = trim($_POST['cliente'] ?? 'Público General');
    $items = json_decode($_POST['items'] ?? '[]', true);
    
    if (empty($ventaId) || empty($items) || !is_array($items)) {
        echo json_encode(['success' => false, 'message' => 'Datos de devolución incompletos o inválidos.']);
        exit;
    }
    
    $conexion->beginTransaction();
    try {
        $qVenta = $conexion->prepare("SELECT * FROM ventas WHERE id = :id AND tenant_id = :tenant AND COALESCE(anulada, 0) = 0 FOR UPDATE");
        $qVenta->execute([':id' => $ventaId, ':tenant' => tenantActual()]);
        $venta = $qVenta->fetch();

        if (!$venta) {
            throw new Exception("La venta #{$ventaId} no existe.");
        }
        
        $totalBs = 0;
        $vendidos = [];
        $qItems = $conexion->prepare("SELECT producto_id, producto_nombre, cantidad, precio_unitario_bs FROM ventas_items WHERE venta_id = :venta");
        $qItems->execute([':venta' => $ventaId]);
        foreach ($qItems->fetchAll(PDO::FETCH_ASSOC) as $original) {
            $key = (int) $original['producto_id'];
            $vendidos[$key] = ['cantidad' => (float) $original['cantidad'], 'precio' => (float) $original['precio_unitario_bs'], 'nombre' => $original['producto_nombre']];
        }
        $qDev = $conexion->prepare("SELECT di.producto_id, COALESCE(SUM(di.cantidad), 0) FROM devoluciones_items di INNER JOIN devoluciones d ON d.id = di.devolucion_id WHERE d.venta_id = :venta GROUP BY di.producto_id");
        $qDev->execute([':venta' => $ventaId]);
        $devuelto = [];
        foreach ($qDev->fetchAll(PDO::FETCH_NUM) as $row) $devuelto[(int) $row[0]] = (float) $row[1];
        foreach ($items as $item) {
            $key = (int) ($item['producto_id'] ?? 0);
            $cant = floatval($item['cantidad'] ?? 0);
            if (!isset($vendidos[$key]) || $cant <= 0 || $cant > $vendidos[$key]['cantidad'] - ($devuelto[$key] ?? 0)) {
                throw new Exception('La cantidad a devolver supera la cantidad disponible de la venta.');
            }
            $prec = $vendidos[$key]['precio'];
            if ($cant > 0) {
                $totalBs += ($cant * $prec);
            }
        }
        
        if ($totalBs <= 0) {
            throw new Exception("La cantidad de productos a devolver debe ser mayor a 0.");
        }

        // 1. Insertar Devolución
        $stmt = $conexion->prepare("INSERT INTO devoluciones (venta_id, cliente, total_bs, motivo, tipo, afecta_inventario) VALUES (:vid, :cli, :tot, :mot, :tip, 1)");
        $stmt->execute([
            ':vid' => $ventaId, 
            ':cli' => $clienteNom, 
            ':tot' => $totalBs, 
            ':mot' => $motivo, 
            ':tip' => $tipo
        ]);
        $devId = $conexion->lastInsertId();
        
        // 2. Insertar Items e Incrementar Stock
        $stmtItem = $conexion->prepare("INSERT INTO devoluciones_items (devolucion_id, producto_id, producto_nombre, cantidad, precio_bs, total_bs) VALUES (:did, :pid, :pn, :cant, :prec, :tot)");
        $qProd = $conexion->prepare("SELECT stock FROM productos WHERE id = :pid FOR UPDATE");
        $qUpdProd = $conexion->prepare("UPDATE productos SET stock = stock + :cant WHERE id = :pid");

        foreach ($items as $item) {
            $pid = intval($item['producto_id']);
            $cant = floatval($item['cantidad']);
            $prec = $vendidos[$pid]['precio'];
            $pNom = $vendidos[$pid]['nombre'];
            $totItem = $cant * $prec;

            if ($cant <= 0) continue;

            $stmtItem->execute([
                ':did'  => $devId, 
                ':pid'  => $pid, 
                ':pn'   => $pNom, 
                ':cant' => $cant, 
                ':prec' => $prec, 
                ':tot'  => $totItem
            ]);
            
            if ($pid > 0) {
                $qProd->execute([':pid' => $pid]);
                $prod = $qProd->fetch();
                if ($prod) {
                    $stockAntes = floatval($prod['stock']);
                    $stockNuevo = $stockAntes + $cant;
                    
                    $qUpdProd->execute([':cant' => $cant, ':pid' => $pid]);
                    
                    if (function_exists('registrarKardex')) {
                        registrarKardex($pid, $pNom, 'devolucion', $cant, $stockAntes, $stockNuevo, $devId, 'devolucion', "Devolución #{$devId} - Factura #{$ventaId}");
                    }
                }
            }
        }
        
        // 3. Ajustar crédito si es Nota de Crédito
        if ($tipo === 'nota_credito') {
            $qCli = $conexion->prepare("SELECT id, limite_credito_bs FROM clientes WHERE LOWER(nombre) = LOWER(:n) LIMIT 1");
            $qCli->execute([':n' => $clienteNom]);
            $cliente = $qCli->fetch();
            
            if ($cliente && floatval($cliente['limite_credito_bs']) > 0) {
                $nuevoLimite = floatval($cliente['limite_credito_bs']) + $totalBs;
                $updCli = $conexion->prepare("UPDATE clientes SET limite_credito_bs = :l WHERE id = :id");
                $updCli->execute([':l' => $nuevoLimite, ':id' => $cliente['id']]);
            }
        }
        
        if (function_exists('registrarBitacora')) {
            registrarBitacora('Devolución #' . $devId, 'devoluciones', "Venta #{$ventaId} · Bs. " . number_format($totalBs, 2) . " · Motivo: {$motivo}");
        }

        $conexion->commit();
        echo json_encode(['success' => true, 'id' => $devId, 'total_bs' => $totalBs]);
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ── CARGA DE INTERFAZ HTML ──
$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 45;

$devoluciones = $conexion->query("
    SELECT d.*, v.id as vid 
    FROM devoluciones d 
    LEFT JOIN ventas v ON d.venta_id = v.id 
    ORDER BY d.created_at DESC LIMIT 50
")->fetchAll();

// Buscar ventas mostrando el estado de devolución
$ventas = [];
if (!empty($_GET['buscar_venta'])) {
    $q = '%' . trim($_GET['buscar_venta']) . '%';
    $sqlVentas = "
        SELECT 
            v.*,
            COALESCE(SUM(d.total_bs), 0) AS total_devuelto
        FROM ventas v
        LEFT JOIN devoluciones d ON d.venta_id = v.id
        WHERE (v.id LIKE :q OR v.cliente LIKE :q2) AND COALESCE(v.anulada, 0) = 0
        GROUP BY v.id
        ORDER BY v.id DESC LIMIT 20
    ";
    $stmt = $conexion->prepare($sqlVentas);
    $stmt->execute([':q' => $q, ':q2' => $q]);
    $ventas = $stmt->fetchAll();
}
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<div class="contenedor" style="max-width:100%">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🔄 Devoluciones / Notas de Crédito</h2>
        <div style="display:flex; gap:8px;">
            <a href="index.php" class="btn">← Caja</a>
            <a href="dashboard.php" class="btn btn-blue">📊 Dashboard</a>
        </div>
    </div>

    <!-- Buscar Factura/Venta -->
    <div class="stat-card" style="margin-bottom:20px; padding:20px;">
        <h3 style="margin-top:0; margin-bottom:12px">🔍 Buscar Venta para Devolución</h3>
        <form method="GET" style="display:flex; gap:10px; flex-wrap:wrap;">
            <input type="text" name="buscar_venta" class="form-control" placeholder="# Factura o Nombre del cliente" value="<?= htmlspecialchars($_GET['buscar_venta'] ?? '') ?>" style="flex:1; min-width:220px;" required>
            <button type="submit" class="btn btn-green">Buscar Factura</button>
        </form>
    </div>

    <?php if (!empty($ventas)): ?>
    <div class="table-wrap mb-20">
        <table>
            <thead>
                <tr>
                    <th># Venta</th>
                    <th>Cliente</th>
                    <th>Fecha</th>
                    <th>Total Factura</th>
                    <th>Estado Devolución</th>
                    <th style="text-align:center;">Acción</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($ventas as $v): 
                $totVenta = floatval($v['total_bs']);
                $totDev = floatval($v['total_devuelto']);
                $completa = ($totDev >= ($totVenta - 0.01));
                $parcial = ($totDev > 0 && !$completa);
            ?>
            <tr>
                <td><b>#<?= $v['id'] ?></b></td>
                <td><?= htmlspecialchars($v['cliente']) ?></td>
                <td><?= date('d/m/Y h:i A', strtotime($v['created_at'])) ?></td>
                <td class="fw-bold">Bs. <?= number_format($totVenta, 2) ?></td>
                <td>
                    <?php if ($completa): ?>
                        <span class="badge badge-red">Devuelto Total</span>
                    <?php elseif ($parcial): ?>
                        <span class="badge badge-yellow">Parcial (Dev. Bs. <?= number_format($totDev, 2) ?>)</span>
                    <?php else: ?>
                        <span class="badge badge-green">Sin Devoluciones</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:center;">
                    <?php if ($completa): ?>
                        <button class="btn btn-sm" disabled style="opacity:0.5; cursor:not-allowed">Procesado</button>
                    <?php else: ?>
                        <button class="btn btn-sm btn-blue" onclick="cargarDevolucion(<?= $v['id'] ?>, '<?= htmlspecialchars($v['cliente'], ENT_QUOTES) ?>')">Procesar Devolución</button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Formulario para realizar la devolución -->
    <div id="form-devolucion" class="stat-card" style="display:none; margin-bottom:25px; padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px; border-bottom:1px solid #eee; padding-bottom:8px">📝 Devolución de Factura #<span id="dev-venta-id"></span></h3>
        <form id="devolucion-form">
            <input type="hidden" name="venta_id" id="dev-venta-input">
            <input type="hidden" name="cliente" id="dev-cliente-input">
             <style>
input{
    color: white;
}select{
   color: white; 
}option{
    background-color: #1a1a2e;
}
</style>
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap:15px; margin-bottom:20px;">
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px">Tipo de Operación</label>
                    <select name="tipo" class="form-control">
                        <option value="devolucion">Devolución (Devuelve producto a Inventario)</option>
                        <option value="nota_credito">Nota de Crédito (Saldo a favor del cliente)</option>
                    </select>
                </div>
                <div>
                    <label style="display:block; font-weight:bold; margin-bottom:5px">Motivo</label>
                    <input type="text" name="motivo" class="form-control" placeholder="Ej: Producto en mal estado, vencido, cambio..." required>
                </div>
            </div>
            
            <h4 style="margin-bottom:5px">Productos disponibles para devolver</h4>
            <p style="font-size:12px; color:#888; margin-bottom:12px">Las cantidades mostradas representan únicamente lo que queda disponible de esta factura.</p>

            <div class="table-wrap mb-20">
                <table>
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th style="width:140px">Cant. Disponible</th>
                            <th style="width:140px">Cant. a Devolver</th>
                            <th style="width:140px">Precio Unit. (Bs)</th>
                            <th style="width:130px">Subtotal</th>
                            <th style="width:60px; text-align:center;">Acción</th>
                        </tr>
                    </thead>
                    <tbody id="items-container">
                        <!-- Productos cargados vía AJAX -->
                    </tbody>
                </table>
            </div>
            
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:15px;">
                <div style="font-size:18px;">
                    <strong>Monto a Reembolsar: <span class="text-green">Bs. <span id="dev-total">0.00</span></span></strong>
                </div>
                <button type="submit" class="btn btn-green btn-lg">✅ Confirmar Devolución</button>
            </div>
        </form>
    </div>

    <!-- Historial de Devoluciones -->
    <div>
        <h3 style="margin-bottom:15px">📋 Historial de Devoluciones</h3>
        <div class="table-wrap">
            <table style="min-width: 800px;">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Factura</th>
                        <th>Cliente</th>
                        <th>Tipo</th>
                        <th>Total Bs.</th>
                        <th>Motivo</th>
                        <th>Fecha</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($devoluciones)): foreach ($devoluciones as $d): ?>
                <tr>
                    <td><b>#<?= $d['id'] ?></b></td>
                    <td>#<?= $d['venta_id'] ?></td>
                    <td><?= htmlspecialchars($d['cliente']) ?></td>
                    <td>
                        <span class="badge <?= $d['tipo'] === 'nota_credito' ? 'badge-yellow' : 'badge-green' ?>">
                            <?= strtoupper(str_replace('_', ' ', $d['tipo'])) ?>
                        </span>
                    </td>
                    <td class="fw-bold">Bs. <?= number_format($d['total_bs'], 2) ?></td>
                    <td><?= htmlspecialchars($d['motivo'] ?? '') ?></td>
                    <td><?= date('d/m/Y h:i A', strtotime($d['created_at'])) ?></td>
                </tr>
                <?php endforeach; else: ?>
                <tr><td colspan="7" style="text-align:center; color:#888; padding:20px;">No hay devoluciones registradas.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
function cargarDevolucion(ventaId, cliente) {
    $('#dev-venta-id').text(ventaId);
    $('#dev-venta-input').val(ventaId);
    $('#dev-cliente-input').val(cliente);
    $('#items-container').empty();
    
    $.getJSON('obtener_detalle_venta.php?id=' + ventaId, function(res) {
        if (res.success && res.detalle && res.detalle.length > 0) {
            var itemsValidos = 0;
            res.detalle.forEach(function(item) {
                if (parseFloat(item.cantidad_disponible) > 0) {
                    agregarItem(item);
                    itemsValidos++;
                }
            });

            if (itemsValidos > 0) {
                $('#form-devolucion').slideDown();
            } else {
                alert('⚠️ Esta factura ya fue devuelta en su totalidad.');
            }
        } else {
            alert('⚠️ No se encontraron productos asociados a la Factura #' + ventaId);
        }
    }).fail(function() {
        alert('❌ Ocurrió un error al cargar la venta desde el servidor.');
    });
}

function agregarItem(item) {
    var pId = item.producto_id || 0;
    var pNom = item.producto_nombre || 'Producto';
    var cantDisp = parseFloat(item.cantidad_disponible || 0);
    var prec = parseFloat(item.precio_unitario_bs || 0);
    var subt = (cantDisp * prec).toFixed(2);

    var html = '<tr class="item-row">' +
        '<td><b>' + pNom + '</b><input type="hidden" class="item-nombre" value="' + pNom + '"><input type="hidden" class="item-producto-id" value="' + pId + '"></td>' +
        '<td><span class="badge badge-green">' + cantDisp + '</span></td>' +
        '<td><input type="number" class="form-control item-cantidad" value="' + cantDisp + '" max="' + cantDisp + '" min="0.01" step="0.01"></td>' +
        '<td><input type="number" class="form-control item-precio" value="' + prec.toFixed(2) + '" step="0.01" readonly style="background:#f4f4f4"></td>' +
        '<td class="fw-bold">Bs. <span class="item-subtotal">' + subt + '</span></td>' +
        '<td style="text-align:center"><button type="button" class="btn btn-sm btn-red" onclick="$(this).closest(\'tr\').remove();calcularTotal()">🗑</button></td>' +
        '</tr>';
        
    $('#items-container').append(html);
    
    $('.item-cantidad').off('input').on('input', function() {
        var row = $(this).closest('tr');
        var c = parseFloat(row.find('.item-cantidad').val()) || 0;
        if (c > cantDisp) {
            alert('La cantidad no puede superar lo disponible (' + cantDisp + ')');
            row.find('.item-cantidad').val(cantDisp);
            c = cantDisp;
        }
        var p = parseFloat(row.find('.item-precio').val()) || 0;
        row.find('.item-subtotal').text((c * p).toFixed(2));
        calcularTotal();
    });
    
    calcularTotal();
}

function calcularTotal() {
    var total = 0;
    $('.item-subtotal').each(function() { 
        total += parseFloat($(this).text()) || 0; 
    });
    $('#dev-total').text(total.toFixed(2));
}

$('#devolucion-form').submit(function(e) {
    e.preventDefault();
    var items = [];
    
    $('.item-row').each(function() {
        var cant = parseFloat($(this).find('.item-cantidad').val()) || 0;
        if (cant > 0) {
            items.push({
                producto_id: $(this).find('.item-producto-id').val(),
                producto_nombre: $(this).find('.item-nombre').val(),
                cantidad: cant,
                precio_bs: $(this).find('.item-precio').val()
            });
        }
    });
    
    if (items.length === 0) {
        alert('Debe incluir al menos un producto a devolver.');
        return;
    }
    
    $.post('devoluciones.php', {
        accion: 'crear_devolucion',
        venta_id: $('#dev-venta-input').val(),
        cliente: $('#dev-cliente-input').val(),
        tipo: $('[name=tipo]').val(),
        motivo: $('[name=motivo]').val(),
        items: JSON.stringify(items)
    }, function(r) {
        if (r.success) {
            alert('✅ Devolución #' + r.id + ' procesada correctamente por Bs. ' + parseFloat(r.total_bs).toFixed(2));
            location.reload();
        } else {
            alert('❌ Error: ' + r.message);
        }
    }, 'json').fail(function() {
        alert('❌ Error de comunicación con el servidor.');
    });
});
</script>

<?php include __DIR__ . '/footer.php'; ?>