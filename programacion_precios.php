<?php
/**
 * Ventrix v7.2 — Programación de Precios (Ofertas por temporada)
 * Activar/desactivar precios especiales con fecha inicio/fin automático.
 */
$page_title = '🏷️ Ofertas y Programación de Precios · Ventrix';
session_start(); 
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificación estricta de rol de administrador
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
$rol = $_SESSION['urol'] ?? $_SESSION['rol'] ?? '';

if (!verificarAdmin(false)) { 
    header('Location: index.php'); 
    exit; 
}

// Cargar productos para el selector
try {
    $productos = $conexion->query("SELECT id, codigo, nombre, precio_bs, precio_usd FROM productos ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $productos = [];
}

// Procesamiento de peticiones POST (Guardar o Eliminar oferta)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'] ?? '';
    
    try {
        if ($accion === 'guardar') {
            $id = intval($_POST['id'] ?? 0);
            $prodId = intval($_POST['producto_id'] ?? 0);
            $precioOferta = floatval($_POST['precio_oferta'] ?? 0);
            $fechaInicio = trim($_POST['fecha_inicio'] ?? '');
            $fechaFin = trim($_POST['fecha_fin'] ?? '');
            $activo = intval($_POST['activo'] ?? 1);
            
            if ($prodId <= 0 || $precioOferta <= 0 || empty($fechaInicio) || empty($fechaFin)) {
                throw new Exception("Todos los campos obligatorios de la oferta deben ser válidos.");
            }
            
            $data = [
                ':pid' => $prodId, 
                ':pr' => $precioOferta, 
                ':fi' => $fechaInicio, 
                ':ff' => $fechaFin, 
                ':act' => $activo
            ];
            
            if ($id > 0) {
                $sql = "UPDATE ofertas SET producto_id = :pid, precio_oferta_bs = :pr, fecha_inicio = :fi, fecha_fin = :ff, activo = :act WHERE id = :id";
                $data[':id'] = $id;
            } else {
                $sql = "INSERT INTO ofertas (producto_id, precio_oferta_bs, fecha_inicio, fecha_fin, activo) VALUES (:pid, :pr, :fi, :ff, :act)";
            }
            
            $conexion->prepare($sql)->execute($data);
            echo json_encode(['success' => true]); 
            exit;
        }
        
        if ($accion === 'eliminar') {
            $idOferta = intval($_POST['id'] ?? 0);
            if ($idOferta <= 0) {
                throw new Exception("ID de oferta no válido.");
            }
            
            $conexion->prepare("DELETE FROM ofertas WHERE id = :id")->execute([':id' => $idOferta]);
            echo json_encode(['success' => true]); 
            exit;
        }
        
        throw new Exception("Acción no válida.");
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Cargar listado de ofertas con datos del producto
try {
    $ofertas = $conexion->query("SELECT o.*, p.nombre as producto_nombre, p.precio_bs as precio_normal FROM ofertas o JOIN productos p ON o.producto_id = p.id ORDER BY o.fecha_inicio DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $ofertas = [];
}

$activas = array_filter($ofertas, function($o) {
    return $o['activo'] && strtotime($o['fecha_inicio']) <= time() && strtotime($o['fecha_fin']) >= time();
});

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🏷️ Programación de Precios y Ofertas</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Ofertas Activas Actualmente -->
    <?php if (count($activas) > 0): ?>
        <div class="stat-card mb-20" style="padding:20px; border-color:#16a34a; background:#f0fdf4;">
            <h3 style="margin-top:0; color:#16a34a; border-bottom:1px solid #bbf7d0; padding-bottom:8px;">🟢 Ofertas Vigentes Ahora Mismo</h3>
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:10px; margin-top:14px;">
                <?php foreach ($activas as $o): 
                    $precioNormal = floatval($o['precio_normal']);
                    $precioOferta = floatval($o['precio_oferta_bs']);
                    $desc = $precioNormal > 0 ? round((1 - ($precioOferta / $precioNormal)) * 100) : 0;
                ?>
                <div style="padding:12px; background:#fff; border:1px solid #bbf7d0; border-radius:6px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                    <div style="font-weight:bold; color:#1e293b;"><?=htmlspecialchars($o['producto_nombre'])?></div>[cite: 15]
                    <div style="margin-top:4px; font-size:14px;">
                        <span style="color:#16a34a; font-weight:bold;">Bs. <?=number_format($precioOferta, 2)?></span> 
                        <span style="color:#dc2626; text-decoration:line-through; font-size:12px; margin-left:6px;">Bs. <?=number_format($precioNormal, 2)?></span>
                        <span style="background:#dcfce7; color:#16a34a; padding:2px 6px; border-radius:4px; font-size:11px; font-weight:bold; margin-left:6px;">-<?=$desc?>%</span>
                    </div>
                    <div style="font-size:11px; color:#64748b; margin-top:4px;">Validez hasta: <?=date('d/m/Y', strtotime($o['fecha_fin']))?></div>[cite: 15]
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Formulario Programar Nueva Oferta -->
    <div class="tarjeta mb-20" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">➕ Programar Nueva Oferta</h3>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; margin-top:15px;">
            <div class="form-group" style="flex:2; min-width:220px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">Producto:</label>
                <select id="o-prod" class="form-control" style="width:100%;">
                    <?php foreach ($productos as $p): 
                        $precioEfectivo = function_exists('precioVentaEfectivo') ? precioVentaEfectivo($p) : $p['precio_bs'];
                    ?>
                        <option value="<?=$p['id']?>" data-normal="<?=$precioEfectivo?>">
                            <?=htmlspecialchars($p['nombre'])?> (Bs. <?=number_format($precioEfectivo, 2)?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="width:160px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">Precio Oferta Bs.:</label>
                <input id="o-precio" type="number" class="form-control" placeholder="0.00" step="0.01" style="width:100%;">
            </div>
            <div class="form-group" style="width:150px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">Fecha Inicio:</label>
                <input id="o-inicio" type="date" class="form-control" value="<?=date('Y-m-d')?>" style="width:100%;">
            </div>
            <div class="form-group" style="width:150px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">Fecha Fin:</label>
                <input id="o-fin" type="date" class="form-control" value="<?=date('Y-m-d', strtotime('+7 days'))?>" style="width:100%;">
            </div>
            <button onclick="guardar(0)" class="btn btn-green" style="height:38px;" title="Guardar Oferta">💾 Guardar</button>
        </div>
    </div>

    <!-- Listado de Ofertas Registradas -->
    <div class="tarjeta" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📋 Historial y Programación de Ofertas</h3>
        <div class="table-wrap" style="margin-top:15px;">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="background:#f1f5f9; text-align:left;">
                        <th style="padding:10px;">Producto</th>
                        <th style="padding:10px;">Precio Normal</th>
                        <th style="padding:10px;">Precio Oferta</th>
                        <th style="padding:10px;">Descuento</th>
                        <th style="padding:10px;">Inicio</th>
                        <th style="padding:10px;">Fin</th>
                        <th style="padding:10px; text-align:center;">Estado</th>
                        <th style="padding:10px; text-align:center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($ofertas)): ?>
                        <tr><td colspan="8" style="text-align:center; color:#94a3b8; padding:25px;">No hay ofertas programadas o registradas[cite: 15].</td></tr>
                    <?php else: foreach ($ofertas as $o): 
                        $ahora = time();
                        $ini = strtotime($o['fecha_inicio']);
                        $fin = strtotime($o['fecha_fin']);
                        $esActiva = $o['activo'] && $ahora >= $ini && $ahora <= $fin;
                        $esProg = $o['activo'] && $ahora < $ini;
                        
                        $cls = $esActiva ? 'background:#f0fdf4;' : ($esProg ? 'background:#fefce8;' : 'background:#f8fafc; opacity:0.6;');
                        $estado = $esActiva ? '<span style="background:#dcfce7; color:#16a34a; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold;">🟢 Activa</span>' : ($esProg ? '<span style="background:#fef9c3; color:#ca8a04; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold;">🟡 Programada</span>' : '<span style="background:#f1f5f9; color:#64748b; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold;">⚫ Expirada</span>');
                        
                        $pNorm = floatval($o['precio_normal']);
                        $pOfe = floatval($o['precio_oferta_bs']);
                        $desc = $pNorm > 0 ? round((1 - ($pOfe / $pNorm)) * 100) : 0;
                    ?>
                    <tr style="border-bottom:1px solid #e2e8f0; <?=$cls?>">
                        <td style="padding:10px; font-weight:bold;"><?=htmlspecialchars($o['producto_nombre'])?></td>[cite: 15]
                        <td style="padding:10px; color:#64748b;">Bs. <?=number_format($pNorm, 2)?></td>[cite: 15]
                        <td style="padding:10px; color:#16a34a; font-weight:bold;">Bs. <?=number_format($pOfe, 2)?></td>[cite: 15]
                        <td style="padding:10px; color:#16a34a; font-weight:bold;">-<?=$desc?>%</td>[cite: 15]
                        <td style="padding:10px;"><?=date('d/m/Y', $ini)?></td>[cite: 15]
                        <td style="padding:10px;"><?=date('d/m/Y', $fin)?></td>[cite: 15]
                        <td style="padding:10px; text-align:center;"><?=$estado?></td>[cite: 15]
                        <td style="padding:10px; text-align:center;">
                            <button class="btn btn-sm btn-red" onclick="eliminar(<?=$o['id']?>)" title="Eliminar Oferta">🗑️ Eliminar</button>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function guardar(id) {
    var prodId = document.getElementById('o-prod').value;
    var precio = document.getElementById('o-precio').value;
    var inicio = document.getElementById('o-inicio').value;
    var fin = document.getElementById('o-fin').value;
    
    if (!precio || parseFloat(precio) <= 0) {
        alert('❌ Por favor, ingrese un precio de oferta válido.');
        return;
    }
    
    var fd = new FormData();
    fd.append('accion', 'guardar');
    fd.append('id', id);
    fd.append('producto_id', prodId);
    fd.append('precio_oferta', precio);
    fd.append('fecha_inicio', inicio);
    fd.append('fecha_fin', fin);
    fd.append('activo', 1);
    
    fetch('programacion_precios.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                location.reload();
            } else {
                alert('❌ ' + (d.message || 'Error al guardar la oferta'));
            }
        }).catch(err => {
            alert('❌ Error de red al intentar guardar.');
        });
}

function eliminar(id) {
    if (!confirm('¿Está seguro de eliminar esta oferta?')) return;
    
    var fd = new FormData();
    fd.append('accion', 'eliminar');
    fd.append('id', id);
    
    fetch('programacion_precios.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                location.reload();
            } else {
                alert('❌ ' + (d.message || 'Error al eliminar'));
            }
        }).catch(err => {
            alert('❌ Error de red al intentar eliminar.');
        });
}
</script>

<?php if (file_exists(__DIR__ . '/footer.php')) { include __DIR__ . '/footer.php'; } ?>
```[cite: 15]