<?php
/**
 * Ventrix v7.2 — Permisos Granulares (ACL)
 * Matriz de permisos por rol: ver, crear, editar, eliminar por módulo.
 */
$page_title = '🔐 Permisos Granulares · Ventrix';
session_start(); 
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificación estricta de sesión y rol de administrador
$uidSession = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
$rolSession = $_SESSION['urol'] ?? $_SESSION['rol'] ?? '';

if (!verificarAdmin(false)) { 
    header('Location: index.php'); 
    exit; 
}

$modulos = [
    'caja' => '🛒 Caja', 
    'productos' => '📦 Productos', 
    'clientes' => '👥 Clientes', 
    'proveedores' => '🏭 Proveedores',
    'compras' => '📥 Compras', 
    'ventas_historial' => '📜 Historial', 
    'creditos' => '💳 Créditos', 
    'cotizaciones' => '📋 Cotizaciones',
    'devoluciones' => '🔄 Devoluciones', 
    'gastos' => '💸 Gastos', 
    'reportes' => '📊 Reportes', 
    'dashboard' => '📈 Dashboard',
    'cierre_caja' => '💵 Cierre Caja', 
    'kardex' => '📓 Kárdex', 
    'usuarios' => '🔐 Usuarios', 
    'ajustes' => '⚙️ Ajustes',
    'fidelizacion' => '⭐ Fidelización', 
    'gift_cards' => '🎁 Gift Cards', 
    'almacenes' => '🏪 Almacenes', 
    'ordenes_compra' => '📦 OC'
];

$acciones = [
    'ver' => '👁 Ver', 
    'crear' => '➕ Crear', 
    'editar' => '✏️ Editar', 
    'eliminar' => '🗑 Eliminar'
];

// Procesamiento de peticiones POST (Guardar permisos)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accionPost = $_POST['accion'] ?? '';
    
    try {
        if ($accionPost === 'guardar') {
            $userId = intval($_POST['usuario_id'] ?? 0);
            if ($userId <= 0) {
                throw new Exception("ID de usuario no válido.");
            }
            
            $permisos = [];
            foreach ($modulos as $k => $v) {
                $permisos[$k] = implode(',', $_POST['perm_' . $k] ?? []);
            }
            
            $stmt = $conexion->prepare("UPDATE usuarios SET permisos_json = :p WHERE id = :id");
            $stmt->execute([
                ':p' => json_encode($permisos), 
                ':id' => $userId
            ]);
            
            echo json_encode(['success' => true]); 
            exit;
        }
        
        throw new Exception("Acción no válida.");
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Cargar listado de usuarios
try {
    $usuarios = $conexion->query("SELECT id, nombre, rol, permisos_json FROM usuarios ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $usuarios = [];
}

$uidSel = intval($_GET['usuario_id'] ?? 0);
$permsActual = [];

if ($uidSel > 0) {
    try {
        $stmtPerms = $conexion->prepare("SELECT permisos_json FROM usuarios WHERE id = :id");
        $stmtPerms->execute([':id' => $uidSel]);
        $userData = $stmtPerms->fetch(PDO::FETCH_ASSOC);
        if ($userData && !empty($userData['permisos_json'])) {
            $permsActual = json_decode($userData['permisos_json'], true) ?: [];
        }
    } catch (Exception $e) {
        $permsActual = [];
    }
}

include __DIR__ . '/sidebar.php';
?>

<style>
.perm-grid {
    display: grid;
    grid-template-columns: 2fr repeat(4, 1fr);
    background: #e2e8f0;
    gap: 1px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    overflow: hidden;
    margin-top: 15px;
}
.perm-cell {
    background: #fff;
    padding: 10px 12px;
    font-size: 13px;
    display: flex;
    align-items: center;
}
.perm-cell.perm-header {
    background: #f1f5f9;
    font-weight: bold;
    color: #334155;
    text-align: center;
    justify-content: center;
}
.perm-cell.perm-modulo {
    font-weight: 600;
    color: #1e293b;
}
.perm-cell input[type="checkbox"] {
    width: 16px;
    height: 16px;
    cursor: pointer;
}
</style>

<div class="contenedor" style="max-width:1100px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🔐 Permisos Granulares por Usuario</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Selector de Usuario -->
    <div class="tarjeta mb-20" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">👤 Seleccionar Usuario a Configurar</h3>
        <form method="GET" action="permisos_granulares.php" style="margin-top:15px;">
            <div class="form-group" style="max-width:350px; margin:0;">
                <label style="font-size:12px; font-weight:bold;">Usuario del Sistema:</label>
                <select name="usuario_id" class="form-control" style="width:100%;" onchange="this.form.submit()">
                    <option value="">-- Seleccionar usuario --</option>
                    <?php foreach ($usuarios as $u): ?>
                        <option value="<?=$u['id']?>" <?=$u['id'] == $uidSel ? 'selected' : ''?>>
                            <?=htmlspecialchars($u['nombre'])?> (<?=ucfirst($u['rol'])?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <?php if ($uidSel > 0): ?>
        <form id="perm-form" class="tarjeta" style="padding:20px;">
            <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">⚙️ Matriz de Acceso por Módulo</h3>
            <div class="perm-grid">
                <div class="perm-cell perm-header" style="justify-content:flex-start;">Módulo / Sección</div>
                <?php foreach ($acciones as $ak => $av): ?>
                    <div class="perm-cell perm-header"><?=$av?></div>
                <?php endforeach; ?>

                <?php foreach ($modulos as $mk => $mv): 
                    $pactual = explode(',', $permsActual[$mk] ?? '');
                ?>
                    <div class="perm-cell perm-modulo"><?=$mv?></div>
                    <?php foreach ($acciones as $ak => $av): ?>
                        <div class="perm-cell" style="justify-content:center;">
                            <input type="checkbox" name="perm_<?=$mk?>[]" value="<?=$ak?>" <?=in_array($ak, $pactual) ? 'checked' : ''?>>
                        </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
            
            <div style="margin-top:20px; text-align:right;">
                <button type="button" onclick="guardar(<?=$uidSel?>)" class="btn btn-green btn-lg" style="padding:10px 25px;">💾 Guardar Permisos</button>
            </div>
        </form>
    <?php elseif (isset($_GET['usuario_id'])): ?>
        <div class="tarjeta" style="text-align:center; color:#dc2626; padding:25px; background:#fee2e2; border-radius:8px;">
            ⚠️ Por favor, seleccione un usuario válido de la lista desplegable[cite: 15].
        </div>
    <?php endif; ?>
</div>

<script>
function guardar(uid) {
    var fd = new FormData();
    fd.append('accion', 'guardar');
    fd.append('usuario_id', uid);
    
    document.querySelectorAll('#perm-form input[type=checkbox]').forEach(cb => {
        if (cb.checked) {
            fd.append(cb.name, cb.value);
        }
    });
    
    fetch('permisos_granulares.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('✅ Permisos guardados correctamente.');
                location.reload();
            } else {
                alert('❌ ' + (d.message || 'Error al guardar los permisos'));
            }
        }).catch(err => {
            alert('❌ Error de red al intentar guardar los permisos.');
        });
}
</script>

<?php if (file_exists(__DIR__ . '/footer.php')) { include __DIR__ . '/footer.php'; } ?>
```[cite: 15]