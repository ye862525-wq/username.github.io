<?php
/**
 * Ventrix v7.2 — Historial de Ventas y Gestión de Anulaciones
 */
session_start(); 
error_reporting(E_ALL); 
ini_set('display_errors', 0);
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificación de sesión de usuario
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
if (!verificarAuth(false)) { 
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 0; 
$esAdmin = ($_SESSION['urol'] ?? $_SESSION['rol'] ?? '') === 'admin';

// Manejo de petición AJAX para detalles de venta
if (isset($_GET['det'])) {
    header('Content-Type: application/json; charset=utf-8');
    $id = intval($_GET['det']);
    try { 
        $q = $conexion->prepare("SELECT vi.* FROM ventas_items vi INNER JOIN ventas v ON vi.venta_id = v.id WHERE vi.venta_id = :v AND v.tenant_id = :tenant"); 
        $q->execute([':v' => $id, ':tenant' => tenantActual()]); 
        echo json_encode(["success" => true, "items" => $q->fetchAll(PDO::FETCH_ASSOC)]); 
    } catch (Exception $e) { 
        echo json_encode(["success" => false, "message" => $e->getMessage()]); 
    }
    exit;
}

// Procesamiento de peticiones POST (Anulaciones)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'anular') {
            $vid = intval($_POST['venta_id'] ?? 0);
            $motivo = trim($_POST['motivo'] ?? 'Anulada');
            $pinAdmin = trim($_POST['pin_admin'] ?? '');
            
            if (!$esAdmin) {
                if (empty($pinAdmin)) throw new Exception("Requiere PIN de administrador");
                // Intento 1: búsqueda directa (método original)
                $qA = $conexion->prepare("SELECT id FROM usuarios WHERE pin = :p AND rol = 'admin' AND activo = 1 LIMIT 1");
                $qA->execute([':p' => $pinAdmin]);
                $adminFound = ($qA->fetch() !== false);
                // Intento 2: buscar entre admins con PIN hasheado
                if (!$adminFound) {
                    $allAdmins = $conexion->query("SELECT id, pin FROM usuarios WHERE rol = 'admin' AND activo = 1 AND LENGTH(pin) > 10");
                    while ($adm = $allAdmins->fetch()) {
                        if (password_verify($pinAdmin, $adm['pin'])) { $adminFound = true; break; }
                    }
                }
                if (!$adminFound) throw new Exception("PIN inválido");
            }
            
            $v = $conexion->prepare("SELECT * FROM ventas WHERE id = :i AND tenant_id = :tenant AND anulada = 0 LIMIT 1");
            $v->execute([':i' => $vid, ':tenant' => tenantActual()]); 
            $rv = $v->fetch();
            if (!$rv) throw new Exception("Venta no encontrada o ya anulada");
            
            $conexion->beginTransaction();
            
            // Reintegrar stock y registrar kardex
            $items = $conexion->prepare("SELECT * FROM ventas_items WHERE venta_id = :v"); 
            $items->execute([':v' => $vid]);
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $it) {
                $pid = intval($it['producto_id']); 
                $cant = floatval($it['cantidad']);
                if ($pid > 0) {
                    $qStock = $conexion->prepare("SELECT stock, nombre FROM productos WHERE id = :i AND tenant_id = :tenant"); 
                    $qStock->execute([':i' => $pid, ':tenant' => tenantActual()]);
                    $rP = $qStock->fetch(PDO::FETCH_ASSOC);
                    if ($rP) {
                        $sa = floatval($rP['stock']);
                        $conexion->prepare("UPDATE productos SET stock = stock + :c WHERE id = :i AND tenant_id = :tenant")->execute([':c' => $cant, ':i' => $pid, ':tenant' => tenantActual()]);
                        if (function_exists('registrarKardex')) {
                            registrarKardex($pid, $rP['nombre'], 'devolucion', $cant, $sa, $sa + $cant, $vid, 'anulacion_venta', 'Anulación venta #' . $vid);
                        }
                    }
                }
            }
            
            // Actualizar créditos y estado de la venta
            $conexion->prepare("UPDATE creditos SET estado = 'anulado' WHERE venta_id = :v")->execute([':v' => $vid]);
            $conexion->prepare("UPDATE ventas SET anulada = 1, motivo_anulacion = :m WHERE id = :i")->execute([':m' => $motivo, ':i' => $vid]);
            
            $conexion->commit();
            
            if (function_exists('registrarBitacora')) {
                registrarBitacora('Anulación Venta', 'ventas', "Venta #{$vid} · {$motivo}");
            }
            
            echo json_encode(["success" => true]); 
            exit;
        }
        throw new Exception("Acción no válida");
    } catch (Exception $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
        exit;
    }
}

$fDesde = $_GET['desde'] ?? date('Y-m-d');
$fHasta = $_GET['hasta'] ?? date('Y-m-d');

try {
    $ventasQuery = $conexion->prepare("SELECT v.*, (SELECT COUNT(*) FROM ventas_items WHERE venta_id = v.id) as items, (SELECT estado FROM creditos WHERE venta_id = v.id AND estado != 'anulado' LIMIT 1) as estado_credito FROM ventas v WHERE DATE(v.created_at) BETWEEN :d AND :h ORDER BY v.id DESC LIMIT 500");
    $ventasQuery->execute([':d' => $fDesde, ':h' => $fHasta]); 
    $ventas = $ventasQuery->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $ventas = [];
}

$totalActivas = 0; 
$totalAnul = 0;
foreach ($ventas as $vv) { 
    if ($vv['anulada']) {
        $totalAnul++; 
    } else {
        $totalActivas += floatval($vv['total_bs']); 
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>📜 Historial Ventas · Ventrix</title>
    <link rel="stylesheet" href="estilos.css">
    <?php if(file_exists('estilos_dinamico.css')):?>
        <link rel="stylesheet" href="estilos_dinamico.css">
    <?php endif;?>
</head>
<body>
<div class="contenedor" style="max-width:1200px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📜 Historial de Ventas</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <div class="tarjeta" style="margin-bottom:20px;">
        <form method="get" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
            <div class="form-group" style="margin:0;">
                <label style="font-weight:bold; font-size:12px;">Desde:</label>
                <input type="date" name="desde" value="<?php echo htmlspecialchars($fDesde);?>" class="form-control">
            </div>
            <div class="form-group" style="margin:0;">
                <label style="font-weight:bold; font-size:12px;">Hasta:</label>
                <input type="date" name="hasta" value="<?php echo htmlspecialchars($fHasta);?>" class="form-control">
            </div>
            <button type="submit" class="btn btn-blue">🔍 Filtrar Período</button>
        </form>
    </div>

    <div class="stats-row" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:15px;">
            <div class="stat-label" style="font-size:11px; color:#64748b; font-weight:bold;">Total Transacciones</div>
            <div class="stat-value" style="font-size:22px; font-weight:bold;"><?php echo count($ventas);?></div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div class="stat-label" style="font-size:11px; color:#64748b; font-weight:bold;">Total Recaudado (Activas)</div>
            <div class="stat-value text-green" style="font-size:22px; font-weight:bold; color:#16a34a;">Bs. <?php echo number_format($totalActivas, 2);?></div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div class="stat-label" style="font-size:11px; color:#64748b; font-weight:bold;">Ventas Anuladas</div>
            <div class="stat-value text-red" style="font-size:22px; font-weight:bold; color:#dc2626;"><?php echo $totalAnul;?></div>
        </div>
    </div>

    <div class="tarjeta">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📋 Listado de Ventas</h3>
        <div class="table-wrap">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="background:#f1f5f9; text-align:left;">
                        <th style="padding:10px;">#</th>
                        <th style="padding:10px;">Fecha</th>
                        <th style="padding:10px;">Cliente</th>
                        <th style="padding:10px;">Total Bs.</th>
                        <th style="padding:10px;">Estado</th>
                        <th style="padding:10px; text-align:center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($ventas) == 0):?>
                        <tr><td colspan="6" style="text-align:center; padding:25px; color:#94a3b8;">No se encontraron registros de ventas para el período seleccionado.</td></tr>
                    <?php else: foreach($ventas as $v):?>
                        <tr style="border-bottom:1px solid #f1f5f9; <?php echo $v['anulada'] ? 'opacity:0.55; text-decoration:line-through;' : '';?>">
                            <td style="padding:10px;"><b>#<?php echo $v['id'];?></b></td>
                            <td style="padding:10px;"><?php echo date('d/m/Y H:i', strtotime($v['created_at']));?></td>
                            <td style="padding:10px;"><?php echo htmlspecialchars($v['cliente']);?></td>
                            <td style="padding:10px; font-weight:bold;">Bs. <?php echo number_format($v['total_bs'], 2);?></td>
                            <td style="padding:10px;">
                                <?php if($v['anulada']):?>
                                    <span class="badge badge-red" style="background:#fee2e2; color:#dc2626; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold;">ANULADA</span><br>
                                    <small style="color:#64748b;"><?php echo htmlspecialchars($v['motivo_anulacion'] ?? '');?></small>
                                <?php else:?>
                                    <span class="badge badge-green" style="background:#dcfce7; color:#16a34a; padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold;">ACTIVA</span>
                                <?php endif;?>
                            </td>
                            <td style="padding:10px; text-align:center; white-space:nowrap;">
                                <button class="btn btn-sm" title="Ver Detalle" onclick="verDetalle(<?php echo $v['id'];?>)">👁️</button> 
                                <a href="generar_factura.php?id=<?php echo $v['id'];?>" target="_blank" class="btn btn-sm btn-blue" title="Imprimir Factura">🖨️</a>
                                <?php if(!$v['anulada']):?> 
                                    <button class="btn btn-sm btn-red" title="Anular Venta" onclick="anularVenta(<?php echo $v['id'];?>)">❌</button>
                                <?php endif;?>
                            </td>
                        </tr>
                    <?php endforeach; endif;?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="modal-det" class="modal">
    <div class="modal-box" style="max-width:600px; background:#fff; padding:20px; border-radius:8px; position:relative;">
        <button class="modal-close" style="position:absolute; top:15px; right:15px; background:none; border:none; font-size:20px; cursor:pointer;" onclick="document.getElementById('modal-det').classList.remove('on')">&times;</button>
        <h3 style="margin-top:0;">📄 Detalle de la Venta</h3>
        <div id="det-cont" style="margin-top:15px; max-height:400px; overflow-y:auto;"></div>
    </div>
</div>

<script>
var ES_ADMIN = <?php echo $esAdmin ? 'true' : 'false';?>;

function verDetalle(id) {
    fetch('ventas_historial.php?det=' + id)
        .then(r => r.json())
        .then(d => {
            var c = document.getElementById('det-cont');
            if (d.success && d.items.length > 0) {
                c.innerHTML = '<table style="width:100%; border-collapse:collapse; font-size:13px;">' +
                    '<tr style="background:#f1f5f9; text-align:left;"><th style="padding:8px;">Producto</th><th style="padding:8px; text-align:center;">Cant</th><th style="padding:8px; text-align:right;">P. Unit Bs.</th><th style="padding:8px; text-align:right;">Total Bs.</th></tr>' +
                    d.items.map(x => '<tr style="border-bottom:1px solid #f1f5f9;"><td style="padding:8px;">' + htmlspecialchars(x.producto_nombre) + '</td><td style="padding:8px; text-align:center;">' + parseFloat(x.cantidad).toFixed(3) + '</td><td style="padding:8px; text-align:right;">Bs. ' + parseFloat(x.precio_unitario_bs).toFixed(2) + '</td><td style="padding:8px; text-align:right; font-weight:bold;">Bs. ' + parseFloat(x.total_bs).toFixed(2) + '</td></tr>').join('') +
                    '</table>';
            } else {
                c.innerHTML = '<p style="text-align:center; color:#94a3b8; padding:20px;">Sin detalles disponibles</p>';
            }
            document.getElementById('modal-det').classList.add('on');
        }).catch(err => {
            alert('❌ Error al cargar los detalles');
        });
}

function anularVenta(id) {
    var motivo = prompt('Motivo de anulación:', 'Devolución del cliente');
    if (!motivo) return;
    
    var pinAdmin = '';
    if (!ES_ADMIN) {
        pinAdmin = prompt('PIN de administrador requerido:', '');
        if (!pinAdmin) return;
    }
    
    if (!confirm('¿Está seguro de anular la venta #' + id + '? Esta acción reintegrará el inventario.')) return;
    
    var fd = new FormData();
    fd.append('accion', 'anular');
    fd.append('venta_id', id);
    fd.append('motivo', motivo);
    fd.append('pin_admin', pinAdmin);
    
    fetch('ventas_historial.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('✅ Venta anulada exitosamente');
                location.reload();
            } else {
                alert('❌ ' + d.message);
            }
        }).catch(err => {
            alert('❌ Error de red al procesar la anulación');
        });
}

// Función auxiliar para escapar texto en JS
function htmlspecialchars(str) {
    if (!str) return '';
    return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}
</script>
</body>
</html>