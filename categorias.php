<?php
session_start(); error_reporting(E_ALL); ini_set('display_errors', 0);
include 'conexion.php'; include 'helpers.php';
if (!verificarAuth(false)) { header('Location: index.php'); exit; }
if ($_SERVER['REQUEST_METHOD']==='POST') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'crear') {
            $nom=trim($_POST['nombre']??''); if(!$nom) throw new Exception("Nombre requerido");
            $conexion->prepare("INSERT INTO categorias (nombre,icono,color) VALUES (:n,:i,:c)")->execute([':n'=>$nom,':i'=>trim($_POST['icono']??'📦'),':c'=>trim($_POST['color']??'#6db8de')]);
            registrarBitacora('Nueva Categoría','categorias',$nom);
            echo json_encode(["success"=>true]); exit;
        }
        if ($accion === 'actualizar') {
            $id=intval($_POST['id']);
            $conexion->prepare("UPDATE categorias SET nombre=:n,icono=:i,color=:c WHERE id=:id")->execute([':n'=>trim($_POST['nombre']),':i'=>trim($_POST['icono']),':c'=>trim($_POST['color']),':id'=>$id]);
            echo json_encode(["success"=>true]); exit;
        }
        if ($accion === 'eliminar') {
            $id=intval($_POST['id']);
            if($id==1) throw new Exception("La categoría 'Sin categoría' no se puede eliminar");
            $conexion->prepare("UPDATE productos SET categoria_id=1 WHERE categoria_id=:id")->execute([':id'=>$id]);
            $conexion->prepare("DELETE FROM categorias WHERE id=:id")->execute([':id'=>$id]);
            echo json_encode(["success"=>true]); exit;
        }
    } catch (Exception $e) { echo json_encode(["success"=>false,"message"=>$e->getMessage()]); exit; }
}
$cats = $conexion->query("SELECT c.*, (SELECT COUNT(*) FROM productos WHERE categoria_id=c.id) as prods FROM categorias c ORDER BY nombre")->fetchAll();
?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>🏷️ Categorías</title><link rel="stylesheet" href="estilos.css">
<?php if(file_exists('estilos_dinamico.css')): ?><link rel="stylesheet" href="estilos_dinamico.css"><?php endif; ?></head><body>
<div class="contenedor">
<div class="flex-between mb-20"><h2 style="border-bottom:3px solid #ddd;padding-bottom:8px">🏷️ Categorías de Productos</h2><a href="index.php" class="btn">← Volver</a></div>
<div class="grid-2">
<div class="tarjeta"><h3>➕ Nueva Categoría</h3>
<div class="form-group"><label>Nombre:</label><input type="text" id="nom" class="form-control form-control-lg" placeholder="Ej: Bebidas"></div>
<div class="form-group"><label>Ícono (emoji):</label><input type="text" id="ico" class="form-control form-control-lg" value="📦" maxlength="3"></div>
<div class="form-group"><label>Color:</label><input type="color" id="col" class="form-control" value="#6db8de" style="height:44px"></div>
<button class="btn btn-green btn-block btn-lg" onclick="crear()">💾 Guardar</button>
</div>
<div class="tarjeta"><h3>📋 Categorías Existentes</h3>
<div class="table-wrap"><table><thead><tr><th>Ícono</th><th>Nombre</th><th>Prods</th><th>Color</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($cats as $c): ?>
<tr>
<td style="font-size:22px" id="ic-<?php echo $c['id']; ?>"><?php echo $c['icono']; ?></td>
<td><input type="text" id="nm-<?php echo $c['id']; ?>" value="<?php echo htmlspecialchars($c['nombre']); ?>" class="form-control"></td>
<td style="text-align:center"><b><?php echo $c['prods']; ?></b></td>
<td><input type="color" id="cl-<?php echo $c['id']; ?>" value="<?php echo $c['color']; ?>" style="width:60px;height:30px"></td>
<td><button class="btn btn-sm btn-green" onclick="actualizar(<?php echo $c['id']; ?>)">💾</button> <?php if ($c['id']!=1): ?><button class="btn btn-sm btn-red" onclick="eliminar(<?php echo $c['id']; ?>)">🗑</button><?php endif; ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
</div></div>
<script>
var csrfToken = <?php echo json_encode(obtenerCSRFToken()); ?>;
var ventrixFetch = window.fetch;
window.fetch = function(url, options) { if (options && options.body instanceof FormData) options.body.append('csrf_token', csrfToken); return ventrixFetch(url, options); };
function crear(){var fd=new FormData();fd.append('accion','crear');fd.append('nombre',document.getElementById('nom').value);fd.append('icono',document.getElementById('ico').value);fd.append('color',document.getElementById('col').value);fetch('categorias.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)location.reload();else alert(d.message);});}
function actualizar(id){var fd=new FormData();fd.append('accion','actualizar');fd.append('id',id);fd.append('nombre',document.getElementById('nm-'+id).value);fd.append('icono',document.getElementById('ic-'+id).textContent);fd.append('color',document.getElementById('cl-'+id).value);fetch('categorias.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)alert('✅ Actualizada');else alert(d.message);});}
function eliminar(id){if(!confirm('¿Eliminar? Los productos se moverán a "Sin categoría"'))return;var fd=new FormData();fd.append('accion','eliminar');fd.append('id',id);fetch('categorias.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)location.reload();else alert(d.message);});}
</script></body></html>
