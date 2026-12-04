<?php
/**
 * Ventrix v7.2 — Variantes de Producto (Talla, Color, etc.)
 */
session_start(); 
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificación de sesión
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
if (!verificarAuth(false)) { 
    header('Location: index.php'); 
    exit; 
}

try {
    $productos = $conexion->query("SELECT id, nombre FROM productos ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $productos = [];
}

// Manejo de peticiones POST (Guardar o Eliminar variante)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'] ?? '';
    
    try {
        if ($accion === 'guardar') {
            $pid = intval($_POST['producto_id'] ?? 0);
            $nombre = trim($_POST['nombre'] ?? '');
            $sku = trim($_POST['sku'] ?? '');
            $precioAd = floatval($_POST['precio_adicional'] ?? 0);
            $stock = floatval($_POST['stock'] ?? 0);
            
            if ($pid <= 0 || empty($nombre)) {
                throw new Exception("El producto y el nombre de la variante son obligatorios.");
            }
            
            $stmt = $conexion->prepare("INSERT INTO variantes (producto_id, nombre, sku, precio_adicional_bs, stock) VALUES (:p, :n, :s, :pa, :st)");
            $stmt->execute([
                ':p' => $pid, 
                ':n' => $nombre, 
                ':s' => $sku, 
                ':pa' => $precioAd, 
                ':st' => $stock
            ]);
            
            echo json_encode(['success' => true]); 
            exit;
        }
        
        if ($accion === 'eliminar') {
            $idVar = intval($_POST['id'] ?? 0);
            if ($idVar <= 0) {
                throw new Exception("ID de variante no válido.");
            }
            
            $stmtDel = $conexion->prepare("DELETE FROM variantes WHERE id = :id");
            $stmtDel->execute([':id' => $idVar]);
            
            echo json_encode(['success' => true]); 
            exit;
        }
        
        throw new Exception("Acción no válida.");
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

try {
    $variantes = $conexion->query("SELECT v.*, p.nombre as producto_nombre FROM variantes v JOIN productos p ON v.producto_id = p.id ORDER BY p.nombre, v.nombre")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $variantes = [];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>📐 Variantes de Productos · Ventrix</title>
    <link rel="stylesheet" href="estilos.css">
    <?php if(file_exists('estilos_dinamico.css')):?>
        <link rel="stylesheet" href="estilos_dinamico.css">
    <?php endif;?>
</head>
<body>
<div class="contenedor" style="max-width:1200px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📐 Variantes de Productos</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Formulario Nueva Variante -->
    <div class="card tarjeta mb-20" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">➕ Registrar Nueva Variante</h3>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; margin-top:15px;">
            <div class="form-group" style="flex:1; min-width:200px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">Producto Base:</label>
                <select id="v-prod" class="form-control" style="width:100%;">
                    <?php foreach($productos as $p): ?>
                        <option value="<?=$p['id']?>"><?=htmlspecialchars($p['nombre'])?></option>
                    <?php endforeach;?>
                </select>
            </div>
            <div class="form-group" style="flex:2; min-width:200px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">Nombre Variante:</label>
                <input id="v-nombre" class="form-control" placeholder="Ej: Talla M, Color Rojo" style="width:100%;">
            </div>
            <div class="form-group" style="flex:1; min-width:130px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">SKU (Opcional):</label>
                <input id="v-sku" class="form-control" placeholder="SKU" style="width:100%;">
            </div>
            <div class="form-group" style="width:130px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">+Bs. Adicional:</label>
                <input id="v-precio" type="number" class="form-control" placeholder="0.00" step="0.01" value="0" style="width:100%;">
            </div>
            <div class="form-group" style="width:100px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">Stock:</label>
                <input id="v-stock" type="number" class="form-control" placeholder="0" value="0" style="width:100%;">
            </div>
            <button onclick="guardar()" class="btn btn-green" style="height:38px;" title="Guardar Variante">💾 Guardar</button>
        </div>
    </div>

    <!-- Listado de Variantes -->
    <div class="tarjeta" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📋 Listado de Variantes Registradas</h3>
        <div class="table-wrap" style="margin-top:15px;">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="background:#f1f5f9; text-align:left;">
                        <th style="padding:10px;">Producto Base</th>
                        <th style="padding:10px;">Variante</th>
                        <th style="padding:10px;">SKU</th>
                        <th style="padding:10px;">Precio Adicional</th>
                        <th style="padding:10px; text-align:center;">Stock</th>
                        <th style="padding:10px; text-align:center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($variantes)): ?>
                        <tr><td colspan="6" style="text-align:center; color:#94a3b8; padding:25px;">No se encontraron variantes registradas[cite: 15].</td></tr>
                    <?php else: foreach($variantes as $v): ?>
                        <tr style="border-bottom:1px solid #f1f5f9;">
                            <td style="padding:10px;"><?=htmlspecialchars($v['producto_nombre'])?>[cite: 15]</td>
                            <td style="padding:10px; font-weight:bold;"><?=htmlspecialchars($v['nombre'])?>[cite: 15]</td>
                            <td style="padding:10px; color:#64748b;"><?=htmlspecialchars($v['sku'] ?: 'N/A')?>[cite: 15]</td>
                            <td style="padding:10px; color:#16a34a; font-weight:bold;">+Bs. <?=number_format($v['precio_adicional_bs'], 2)?>[cite: 15]</td>
                            <td style="padding:10px; text-align:center; font-weight:bold;"><?=$v['stock']?>[cite: 15]</td>
                            <td style="padding:10px; text-align:center;">
                                <button class="btn btn-sm btn-red" onclick="eliminar(<?=$v['id']?>)" title="Eliminar Variante">🗑️ Eliminar</button>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function guardar() {
    var prodId = document.getElementById('v-prod').value;
    var nombre = document.getElementById('v-nombre').value.trim();
    var sku = document.getElementById('v-sku').value.trim();
    var precio = document.getElementById('v-precio').value;
    var stock = document.getElementById('v-stock').value;
    
    if (!nombre) {
        alert('❌ Por favor, ingrese el nombre de la variante.');
        return;
    }
    
    var fd = new FormData();
    fd.append('accion', 'guardar');
    fd.append('producto_id', prodId);
    fd.append('nombre', nombre);
    fd.append('sku', sku);
    fd.append('precio_adicional', precio);
    fd.append('stock', stock);
    
    fetch('variantes.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                location.reload();
            } else {
                alert('❌ ' + (d.message || 'Error al guardar la variante'));
            }
        }).catch(err => {
            alert('❌ Error de red al intentar guardar.');
        });
}

function eliminar(id) {
    if (!confirm('¿Está seguro de eliminar esta variante?')) return;
    
    var fd = new FormData();
    fd.append('accion', 'eliminar');
    fd.append('id', id);
    
    fetch('variantes.php', { method: 'POST', body: fd })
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
</body>
</html>