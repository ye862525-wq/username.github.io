<?php
session_start(); error_reporting(E_ALL); ini_set('display_errors', 0);
include 'conexion.php'; include 'helpers.php';
if (!verificarAdmin(false)) { header('Location: index.php'); exit; }
if ($_SERVER['REQUEST_METHOD']==='POST') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion==='crear') {
            $nom=trim($_POST['nombre']); $pin=trim($_POST['pin']); $rol=$_POST['rol']??'cajero';
            $perms=trim($_POST['permisos']??'');
            if (!$nom||!$pin) throw new Exception("Nombre y PIN requeridos");
            $pinHash = password_hash($pin, PASSWORD_BCRYPT, ['cost' => 12]);
            $conexion->prepare("INSERT INTO usuarios (nombre,pin,rol,permisos,activo,tenant_id) VALUES (:n,:p,:r,:pe,1,:tenant)")->execute([':n'=>$nom,':p'=>$pinHash,':r'=>$rol,':pe'=>$perms,':tenant'=>tenantActual()]);
            registrarBitacora('Nuevo Usuario','usuarios',"$nom · $rol");
            echo json_encode(["success"=>true]); exit;
        }
        if ($accion==='actualizar') {
            $id = intval($_POST['id']);
            $nom = trim($_POST['nombre']);
            $rol = $_POST['rol'];
            $perms = trim($_POST['permisos'] ?? '');
            $activo = intval($_POST['activo'] ?? 1);
            $pinRaw = trim($_POST['pin'] ?? '');

            // Verificar si se mandó un PIN nuevo o si se mantiene el hash existente
            // Si el texto ingresado no parece un hash bcrypt ya existente, lo ciframos
            if (!empty($pinRaw)) {
                // Comprobamos si ya está hasheado o es texto plano nuevo
                $info = password_get_info($pinRaw);
                if ($info['algo'] === 0) {
                    $pinHash = password_hash($pinRaw, PASSWORD_BCRYPT, ['cost' => 12]);
                } else {
                    $pinHash = $pinRaw; // Ya era un hash (por ejemplo, el que mandó el input value)
                }
                
                $conexion->prepare("UPDATE usuarios SET nombre=:n, pin=:p, rol=:r, permisos=:pe, activo=:a WHERE id=:i")
                         ->execute([':n'=>$nom, ':p'=>$pinHash, ':r'=>$rol, ':pe'=>$perms, ':a'=>$activo, ':i'=>$id]);
            } else {
                // Si por alguna razón el pin viene vacío, actualizamos sin modificar el PIN
                $conexion->prepare("UPDATE usuarios SET nombre=:n, rol=:r, permisos=:pe, activo=:a WHERE id=:i")
                         ->execute([':n'=>$nom, ':r'=>$rol, ':pe'=>$perms, ':a'=>$activo, ':i'=>$id]);
            }

            registrarBitacora('Actualizar Usuario','usuarios',"Usuario #$id");
            echo json_encode(["success"=>true]); exit;
        }
        if ($accion==='eliminar') {
            $id=intval($_POST['id']);
            if ($id==$_SESSION['uid']) throw new Exception("No puedes eliminarte a ti mismo");
            $conexion->prepare("DELETE FROM usuarios WHERE id=:i")->execute([':i'=>$id]);
            echo json_encode(["success"=>true]); exit;
        }
    } catch (Exception $e) { echo json_encode(["success"=>false,"message"=>$e->getMessage()]); exit; }
}
$users = $conexion->query("SELECT * FROM usuarios ORDER BY id")->fetchAll();
$MODULOS = ['caja'=>'Caja','ventas'=>'Historial Ventas','productos'=>'Productos','inventario'=>'Inventario','compras'=>'Compras','mermas'=>'Mermas','clientes'=>'Clientes','proveedores'=>'Proveedores','creditos'=>'Créditos','apartados'=>'Apartados','reportes'=>'Reportes','dashboard'=>'Dashboard','cierre'=>'Cierre Caja','kardex'=>'Kárdex','ajustes'=>'Ajustes','usuarios'=>'Usuarios','bitacora'=>'Bitácora','ver_costos'=>'Ver Costos','ver_ganancias'=>'Ver Ganancias'];
?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>🔐 Usuarios</title><link rel="stylesheet" href="estilos.css">
<?php if(file_exists('estilos_dinamico.css')): ?><link rel="stylesheet" href="estilos_dinamico.css"><?php endif; ?></head><body>
<div class="contenedor" style="max-width:1200px">
<div class="flex-between mb-20"><h2 style="border-bottom:3px solid #ddd;padding-bottom:8px">🔐 Usuarios y Permisos</h2><a href="index.php" class="btn">← Volver</a></div>
<div class="grid-2">
<div class="tarjeta"><h3>➕ Nuevo Usuario</h3>
<div class="form-group"><label>Nombre:</label><input type="text" id="nom" class="form-control form-control-lg"></div>
<div class="form-group"><label>PIN (4 dígitos):</label><input type="text" id="pin" class="form-control form-control-lg" maxlength="6"></div>
<div class="form-group"><label>Rol:</label><select id="rol" class="form-control form-control-lg" onchange="togglePerm()"><option value="cajero">Cajero (limitado)</option><option value="admin">Admin (acceso total)</option></select></div>
<div class="form-group" id="permBox"><label>Permisos:</label>
<div style="max-height:200px;overflow-y:auto;border:1px dashed #ccc;padding:8px;border-radius:4px">
<?php foreach ($MODULOS as $k=>$v): ?>
<label style="display:block;padding:2px 0;font-size:12px"><input type="checkbox" class="perm-chk" value="<?php echo $k; ?>"> <?php echo $v; ?></label>
<?php endforeach; ?>
</div>
<small style="color:#888">Admins tienen todos los permisos.</small></div>
<button class="btn btn-green btn-block btn-lg" onclick="crear()">💾 Guardar</button>
</div>
<div class="tarjeta"><h3>📋 Usuarios</h3>
<div class="table-wrap"><table><thead><tr><th>#</th><th>Nombre</th><th>PIN</th><th>Rol</th><th>Permisos</th><th>Activo</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): ?>
<tr><td><b>#<?php echo $u['id']; ?></b></td>
<td><input type="text" id="un-<?php echo $u['id']; ?>" value="<?php echo htmlspecialchars($u['nombre']); ?>" class="form-control"></td>
<td><input type="text" id="up-<?php echo $u['id']; ?>" value="<?php echo htmlspecialchars($u['pin']); ?>" class="form-control" style="width:70px"></td>
<td><select id="ur-<?php echo $u['id']; ?>" class="form-control"><option value="cajero" <?php echo $u['rol']=='cajero'?'selected':''; ?>>Cajero</option><option value="admin" <?php echo $u['rol']=='admin'?'selected':''; ?>>Admin</option></select></td>
<td><input type="text" id="ue-<?php echo $u['id']; ?>" value="<?php echo htmlspecialchars($u['permisos']??''); ?>" class="form-control" style="font-size:11px"></td>
<td><input type="checkbox" id="ua-<?php echo $u['id']; ?>" <?php echo $u['activo']?'checked':''; ?>></td>
<td><button class="btn btn-sm btn-green" onclick="actualizar(<?php echo $u['id']; ?>)">💾</button> <?php if($u['id']!=$_SESSION['uid']): ?><button class="btn btn-sm btn-red" onclick="eliminar(<?php echo $u['id']; ?>)">🗑</button><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
</div></div>
<script>
var csrfToken = <?php echo json_encode(obtenerCSRFToken()); ?>;
var ventrixFetch = window.fetch;
window.fetch = function(url, options) { if (options && options.body instanceof FormData) options.body.append('csrf_token', csrfToken); return ventrixFetch(url, options); };
function togglePerm(){document.getElementById('permBox').style.display=document.getElementById('rol').value==='admin'?'none':'block';}
function crear(){var perms=Array.from(document.querySelectorAll('.perm-chk:checked')).map(c=>c.value).join(',');var fd=new FormData();fd.append('accion','crear');fd.append('nombre',document.getElementById('nom').value);fd.append('pin',document.getElementById('pin').value);fd.append('rol',document.getElementById('rol').value);fd.append('permisos',perms);fetch('usuarios.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)location.reload();else alert(d.message);});}
function actualizar(id){var fd=new FormData();fd.append('accion','actualizar');fd.append('id',id);fd.append('nombre',document.getElementById('un-'+id).value);fd.append('pin',document.getElementById('up-'+id).value);fd.append('rol',document.getElementById('ur-'+id).value);fd.append('permisos',document.getElementById('ue-'+id).value);fd.append('activo',document.getElementById('ua-'+id).checked?1:0);fetch('usuarios.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)alert('✅ Actualizado');else alert(d.message);});}
function eliminar(id){if(!confirm('¿Eliminar?'))return;var fd=new FormData();fd.append('accion','eliminar');fd.append('id',id);fetch('usuarios.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.success)location.reload();else alert(d.message);});}
togglePerm();
</script><script>window.perfilesPredefinidos={cajero_basico:{ventas:1,productos:1,clientes:1,creditos:1,cotizaciones:1,devoluciones:1,cierre_caja:1},cajero_senior:{ventas:1,productos:1,clientes:1,creditos:1,cotizaciones:1,devoluciones:1,cierre_caja:1,compras:1,proveedores:1,apartados:1},supervisor:{ventas:1,productos:1,clientes:1,creditos:1,cotizaciones:1,devoluciones:1,cierre_caja:1,compras:1,proveedores:1,apartados:1,reportes:1,dashboard:1,gastos:1,mermas:1},admin:{ventas:1,productos:1,clientes:1,creditos:1,cotizaciones:1,devoluciones:1,cierre_caja:1,compras:1,proveedores:1,apartados:1,reportes:1,dashboard:1,gastos:1,mermas:1,usuarios:1,ajustes:1,backups:1,bitacora:1}};(function(){var T=300000,t;function r(){clearTimeout(t);t=setTimeout(b,T)}function b(){if(confirm("Sesion inactiva. Continuar?")){var p=prompt("PIN:");if(p)fetch("index.php",{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"accion=verificar_pin&pin="+encodeURIComponent(p)+"&csrf_token="+(document.querySelector("meta[name=csrf-token]")?.content||"")}).then(r=>r.json()).then(function(d){if(d.success)r();else{alert("PIN incorrecto");location="?logout=1"}});else location="?logout=1"}else location="?logout=1"}document.addEventListener("mousemove",r);document.addEventListener("keydown",r);document.addEventListener("click",r);r()})()</script>
<div class="stat-card" style="margin-top:20px"><h3>Atajos de Teclado</h3><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;margin-top:10px"><?php $atajos=[["F1","Buscar"],["F2","Cobrar"],["F3","Cliente"],["F4","Anular"],["F5","Nueva Venta"],["F6","Creditos"],["F7","Cierre"],["F8","Dashboard"],["F9","Descuento"],["F10","Catalogo"]];foreach($atajos as $a):?><div style="background:var(--bg-surface);padding:8px;border-radius:6px;display:flex;justify-content:space-between"><span><kbd style="background:var(--accent);color:#fff;padding:2px 6px;border-radius:4px;font-size:11px"><?=$a[0]?></kbd> <?=$a[1]?></span></div><?php endforeach;?></div></div>
</body></html>