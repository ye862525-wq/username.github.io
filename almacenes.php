<?php
/**
 * Ventrix v7.2 — Módulo de Almacenes y Transferencias
 */
$page_title = '🏪 Almacenes y Transferencias · Ventrix';
session_start();

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

if (!verificarAdmin(false)) { 
    header('Location: index.php'); 
    exit; 
}

$urol = $_SESSION['urol'] ?? $_SESSION['usuario_rol'] ?? '';
if ($urol !== 'admin') { 
    header('Location: index.php'); 
    exit; 
}

$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'];

// PROCESAMIENTO DE PETICIONES AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    
    if ($_POST['accion'] === 'crear_almacen') {
        $nombre = trim($_POST['nombre'] ?? '');
        $ubicacion = trim($_POST['ubicacion'] ?? '');
        $responsable = trim($_POST['responsable'] ?? '');
        
        if (empty($nombre)) {
            echo json_encode(['success' => false, 'message' => 'El nombre del almacén es obligatorio']);
            exit;
        }

        $stmt = $conexion->prepare("INSERT INTO almacenes (nombre, ubicacion, responsable, activo) VALUES (:n, :u, :r, 1)");
        $stmt->execute([':n' => $nombre, ':u' => $ubicacion, ':r' => $responsable]);
        
        if (function_exists('registrarBitacora')) {
            registrarBitacora('Almacén Creado: ' . $nombre, 'almacenes', $_SESSION['usuario_nombre'] ?? '');
        }
        
        echo json_encode(['success' => true]);
        exit;
    }

    if ($_POST['accion'] === 'transferir') {
        $origen = intval($_POST['origen_id'] ?? 0);
        $destino = intval($_POST['destino_id'] ?? 0);
        $items = json_decode($_POST['items'] ?? '[]', true);

        if ($origen === $destino) {
            echo json_encode(['success' => false, 'message' => 'El almacén de origen y destino no pueden ser el mismo.']);
            exit;
        }

        if (empty($items)) {
            echo json_encode(['success' => false, 'message' => 'Debes agregar al menos un producto a la transferencia.']);
            exit;
        }

        try {
            $conexion->beginTransaction();

            $stmtT = $conexion->prepare("INSERT INTO transferencias (almacen_origen_id, almacen_destino_id, usuario_id, estado) VALUES (:o, :d, :u, 'completada')");
            $stmtT->execute([':o' => $origen, ':d' => $destino, ':u' => $uid]);
            $tid = $conexion->lastInsertId();

            $stmtI = $conexion->prepare("INSERT INTO transferencias_items (transferencia_id, producto_id, cantidad) VALUES (:t, :p, :c)");
            $stmtUpdOrigen = $conexion->prepare("UPDATE inventario_almacen SET stock = stock - :c WHERE producto_id = :p AND almacen_id = :a");
            $stmtUpdDestino = $conexion->prepare("UPDATE inventario_almacen SET stock = stock + :c WHERE producto_id = :p AND almacen_id = :a");
            $stmtInsDestino = $conexion->prepare("INSERT INTO inventario_almacen (producto_id, almacen_id, stock) VALUES (:p, :a, :c)");
            $stmtCheckDestino = $conexion->prepare("SELECT stock FROM inventario_almacen WHERE producto_id = :p AND almacen_id = :a");

            foreach ($items as $it) {
                $pid = intval($it['producto_id']);
                $cant = floatval($it['cantidad']);

                if ($cant <= 0) continue;

                $stmtI->execute([':t' => $tid, ':p' => $pid, ':c' => $cant]);

                // Descontar del origen
                $stmtUpdOrigen->execute([':c' => $cant, ':p' => $pid, ':a' => $origen]);

                // Añadir al destino
                $stmtCheckDestino->execute([':p' => $pid, ':a' => $destino]);
                $std = $stmtCheckDestino->fetch(PDO::FETCH_ASSOC);

                if ($std) {
                    $stmtUpdDestino->execute([':c' => $cant, ':p' => $pid, ':a' => $destino]);
                } else {
                    $stmtInsDestino->execute([':p' => $pid, ':a' => $destino, ':c' => $cant]);
                }
            }

            $conexion->commit();

            if (function_exists('registrarBitacora')) {
                registrarBitacora('Transferencia #' . $tid, 'almacenes', $_SESSION['usuario_nombre'] ?? '');
            }

            echo json_encode(['success' => true, 'id' => $tid]);
            exit;
        } catch (Exception $e) {
            $conexion->rollBack();
            echo json_encode(['success' => false, 'message' => 'Error en transferencia: ' . $e->getMessage()]);
            exit;
        }
    }

    echo json_encode(['success' => false, 'message' => 'Acción no válida']);
    exit;
}

// CONSULTAS PARA LA VISTA
$productos = $conexion->query("SELECT id, nombre FROM productos ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
$almacenes = $conexion->query("SELECT * FROM almacenes WHERE activo = 1 ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🏪 Múltiples Almacenes y Transferencias</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Mensaje de estado dinámico -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <div class="grid-2" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap:20px;">
        <!-- CREAR ALMACÉN -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0;">➕ Nuevo Almacén</h3>
            <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px">
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Nombre del Almacén:</label>
                    <input id="a-nombre" class="form-control" placeholder="Ej: Depósito Central" style="width:100%; box-sizing:border-box;">
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Ubicación:</label>
                    <input id="a-ubicacion" class="form-control" placeholder="Ej: Pasillo 3, Nivel 2" style="width:100%; box-sizing:border-box;">
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Responsable:</label>
                    <input id="a-responsable" class="form-control" placeholder="Ej: Juan Pérez" style="width:100%; box-sizing:border-box;">
                </div>
                <button onclick="crearAlmacen()" class="btn btn-green" style="padding:10px; margin-top:5px;">💾 Guardar Almacén</button>
            </div>
        </div>

        <!-- TRANSFERENCIA ENTRE ALMACENES -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0;">📦 Transferencia entre Almacenes</h3>
            <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px">
                <div style="display:flex; gap:10px; align-items:center;">
                    <div style="flex:1;">
                        <label style="display:block; font-size:11px; font-weight:bold; margin-bottom:2px;">Origen:</label>
                        <select id="t-origen" class="form-control" style="width:100%;">
                            <?php foreach($almacenes as $a): ?>
                                <option value="<?=$a['id']?>"><?=htmlspecialchars($a['nombre'])?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <span style="font-size:20px; font-weight:bold; color:#64748b; margin-top:14px;">→</span>
                    <div style="flex:1;">
                        <label style="display:block; font-size:11px; font-weight:bold; margin-bottom:2px;">Destino:</label>
                        <select id="t-destino" class="form-control" style="width:100%;">
                            <?php foreach($almacenes as $a): ?>
                                <option value="<?=$a['id']?>"><?=htmlspecialchars($a['nombre'])?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Seleccionar Producto:</label>
                    <select id="t-prod" class="form-control" style="width:100%;">
                        <?php foreach($productos as $p): ?>
                            <option value="<?=$p['id']?>"><?=htmlspecialchars($p['nombre'])?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display:flex; gap:10px; align-items:flex-end;">
                    <div style="flex:1;">
                        <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Cantidad:</label>
                        <input id="t-cant" type="number" class="form-control" placeholder="Cantidad" step="0.01" value="1" style="width:100%; box-sizing:border-box;">
                    </div>
                    <button onclick="agregarItem()" class="btn btn-blue" style="padding:10px 16px;">➕ Agregar</button>
                </div>

                <div id="t-items" style="margin:10px 0; max-height:150px; overflow-y:auto; border:1px solid #e2e8f0; border-radius:6px; padding:6px; background:#f8fafc;">
                    <span style="font-size:12px; color:#94a3b8; display:block; text-align:center; padding:10px;">No hay items agregados</span>
                </div>

                <button onclick="transferir()" class="btn btn-green" style="padding:10px; width:100%;">🚚 Registrar Transferencia</button>
            </div>
        </div>
    </div>

    <!-- LISTA DE ALMACENES -->
    <div class="stat-card" style="margin-top:20px; padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px;">📋 Almacenes Registrados</h3>
        <div class="table-wrap" style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr style="border-bottom:2px solid #e2e8f0; text-align:left; font-size:13px;">
                        <th style="padding:10px;">Nombre</th>
                        <th style="padding:10px;">Ubicación</th>
                        <th style="padding:10px;">Responsable</th>
                        <th style="padding:10px;">Existencias Total</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach($almacenes as $a):
                    $stmtCnt = $conexion->prepare("SELECT COUNT(*) as c, COALESCE(SUM(stock),0) as t FROM inventario_almacen WHERE almacen_id = :id");
                    $stmtCnt->execute([':id' => $a['id']]);
                    $cnt = $stmtCnt->fetch(PDO::FETCH_ASSOC);
                ?>
                    <tr style="border-bottom:1px solid #f1f5f9; font-size:14px;">
                        <td style="padding:10px;"><b><?=htmlspecialchars($a['nombre'])?></b></td>
                        <td style="padding:10px; color:#64748b;"><?=htmlspecialchars($a['ubicacion'] ?: 'N/A')?></td>
                        <td style="padding:10px; color:#64748b;"><?=htmlspecialchars($a['responsable'] ?: 'N/A')?></td>
                        <td style="padding:10px;"><span style="color:#16a34a; font-weight:bold;"><?=$cnt['c']?></span> productos | <span style="color:#0284c7; font-weight:bold;"><?=$cnt['t']?></span> unidades</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
var items = [];

function showMsg(text, type) {
    var msgDiv = document.getElementById('status-msg');
    msgDiv.textContent = text;
    msgDiv.style.display = 'block';
    msgDiv.style.background = (type === 'success') ? '#f0fdf4' : '#fef2f2';
    msgDiv.style.color = (type === 'success') ? '#15803d' : '#b91c1c';
    msgDiv.style.border = '1px solid ' + ((type === 'success') ? '#bbf7d0' : '#fecaca');
    window.scrollTo({ top: 0, behavior: 'smooth' });
    setTimeout(function() { msgDiv.style.display = 'none'; }, 4000);
}

function crearAlmacen() {
    var nombre = document.getElementById('a-nombre').value.trim();
    if (!nombre) {
        showMsg('⚠️ Ingresa el nombre del almacén', 'error');
        return;
    }
    
    var fd = new FormData();
    fd.append('accion', 'crear_almacen');
    fd.append('nombre', nombre);
    fd.append('ubicacion', document.getElementById('a-ubicacion').value);
    fd.append('responsable', document.getElementById('a-responsable').value);

    fetch('almacenes.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                location.reload();
            } else {
                showMsg('❌ ' + (d.message || 'Error al crear almacén'), 'error');
            }
        })
        .catch(() => showMsg('❌ Error de comunicación con el servidor.', 'error'));
}

function agregarItem() {
    var sel = document.getElementById('t-prod');
    if (!sel.value) return;
    
    var pid = sel.value;
    var prod = sel.selectedOptions[0].text;
    var cant = parseFloat(document.getElementById('t-cant').value) || 0;

    if (cant <= 0) {
        showMsg('⚠️ Ingresa una cantidad mayor a 0', 'error');
        return;
    }

    var ex = items.find(i => i.producto_id == pid);
    if (ex) {
        ex.cantidad += cant;
    } else {
        items.push({ producto_id: pid, cantidad: cant, nombre: prod });
    }
    renderTItems();
}

function renderTItems() {
    var container = document.getElementById('t-items');
    if (!items.length) {
        container.innerHTML = '<span style="font-size:12px; color:#94a3b8; display:block; text-align:center; padding:10px;">No hay items agregados</span>';
        return;
    }

    var h = '';
    items.forEach((i, idx) => {
        h += '<div style="display:flex; justify-content:space-between; align-items:center; padding:6px 10px; background:#fff; border:1px solid #e2e8f0; border-radius:4px; margin-bottom:4px; font-size:13px;">' +
             '<span><b>' + i.nombre + '</b> (x' + i.cantidad + ')</span>' +
             '<button class="btn btn-red" style="padding:2px 6px; font-size:11px;" onclick="items.splice(' + idx + ',1); renderTItems();">✕</button>' +
             '</div>';
    });
    container.innerHTML = h;
}

function transferir() {
    var origen = document.getElementById('t-origen').value;
    var destino = document.getElementById('t-destino').value;

    if (origen === destino) {
        showMsg('⚠️ El almacén de origen y destino deben ser distintos.', 'error');
        return;
    }

    if (!items.length) {
        showMsg('⚠️ Agrega al menos un producto para la transferencia.', 'error');
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'transferir');
    fd.append('origen_id', origen);
    fd.append('destino_id', destino);
    fd.append('items', JSON.stringify(items));

    fetch('almacenes.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                location.reload();
            } else {
                showMsg('❌ ' + (d.message || 'Error al procesar transferencia'), 'error');
            }
        })
        .catch(() => showMsg('❌ Error de comunicación con el servidor.', 'error'));
}
</script>

<?php include __DIR__ . '/footer.php'; ?>