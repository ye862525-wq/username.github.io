<?php
/**
 * Ventrix v7.2 — Gestión de Clientes
 */
$page_title = '👥 Clientes · Ventrix';
error_reporting(E_ALL); 
ini_set('display_errors', 0);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

if (!isset($_SESSION['uid']) && !isset($_SESSION['usuario_id'])) {
    header('Location: index.php');
    exit;
}
$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.00;

// Procesar actualización vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_upd'])) {
    header('Content-Type: application/json; charset=utf-8');
validarCSRFRequerido();
try {
    $id = intval($_POST['id'] ?? 0);
    $nom = trim($_POST['nombre'] ?? '');
        
    if (empty($nom)) throw new Exception("El nombre del cliente es requerido.");
    $email = trim($_POST['email'] ?? '');
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception("Email inválido.");
    $cumple = trim($_POST['cumpleanos'] ?? '');

    $stmt = $conexion->prepare(
        "UPDATE clientes 
         SET nombre = :n, cedula = :c, telefono = :t, direccion = :d, email = :em, cumpleanos = NULLIF(:cu,''), limite_credito_bs = :lc 
         WHERE id = :i AND tenant_id = :tenant"
    );
    $stmt->execute([
        ':n'  => $nom,
        ':c'  => trim($_POST['cedula'] ?? ''),
        ':t'  => trim($_POST['telefono'] ?? ''),
        ':d'  => trim($_POST['direccion'] ?? ''),
        ':em' => $email, ':cu' => $cumple, ':lc' => floatval($_POST['limite_credito_bs'] ?? 0),
        ':i'  => $id, ':tenant' => tenantActual()
    ]);

    if (function_exists('registrarBitacora')) {
        registrarBitacora('Editar Cliente', 'clientes', "Cliente #{$id} ({$nom})");
    }

    echo json_encode(["success" => true]);
    exit;
} catch (Exception $e) { 
    echo json_encode(["success" => false, "message" => $e->getMessage()]); 
    exit; 
}
}

// Obtención de la lista de clientes con deuda acumulada
$clientes = $conexion->query(
    "SELECT c.*, 
        (SELECT COALESCE(SUM(monto_bs - abonado_bs), 0) 
         FROM creditos 
         WHERE LOWER(cliente) = LOWER(c.nombre) AND tenant_id = c.tenant_id
           AND estado IN('pendiente','parcial')
        ) as deuda 
    FROM clientes c WHERE c.tenant_id = " . (int) tenantActual() . "
     ORDER BY c.nombre"
)->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">👥 Gestión de Clientes</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Banner dinámico de estado -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <div class="grid-2" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap:20px;">
        
        <!-- REGISTRO NUEVO CLIENTE -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0;">➕ Registrar Nuevo Cliente</h3>
            
            <form id="fc" style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Nombre Completo (*):</label>
                    <input type="text" id="cn" class="form-control" placeholder="Ej: Maria Perez" required style="width:100%; box-sizing:border-box;">
                </div>
                
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Cédula / RIF:</label>
                    <input type="text" id="cc" class="form-control" placeholder="V-12345678" style="width:100%; box-sizing:border-box;">
                </div>
                
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Teléfono:</label>
                    <input type="text" id="ct" class="form-control" placeholder="04121234567" style="width:100%; box-sizing:border-box;">
                </div>
                
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Dirección:</label>
                    <input type="text" id="cd" class="form-control" placeholder="Urb. / Sector..." style="width:100%; box-sizing:border-box;">
                </div>
                
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">💰 Límite de Crédito (Bs.):</label>
                    <input type="number" id="clim" step="0.01" class="form-control" value="0" style="width:100%; box-sizing:border-box;">
                </div>
                
                <button type="submit" class="btn btn-green" style="padding:10px; font-size:15px; margin-top:5px;">💾 Guardar Cliente</button>
            </form>
        </div>

        <!-- LISTADO DE CLIENTES -->
        <div class="stat-card" style="padding:20px;">
            <div class="flex-between mb-10" style="display:flex; justify-content:space-between; align-items:center;">
                <h3 style="margin:0;">📋 Directorio</h3>
                <input type="text" id="cb" class="form-control" placeholder="🔍 Buscar cliente..." style="width:180px;">
            </div>

            <div class="table-wrap" style="overflow-x:auto; margin-top:15px;">
                <table style="width:100%; border-collapse:collapse;">
                    <thead>
                        <tr style="border-bottom:2px solid #e2e8f0; text-align:left; font-size:12px; color:#475569;">
                            <th style="padding:8px;">#</th>
                            <th style="padding:8px;">Nombre</th>
                            <th style="padding:8px;">Teléfono</th>
                            <th style="padding:8px;">Límite</th>
                            <th style="padding:8px;">Deuda</th>
                            <th style="padding:8px;">Puntos</th>
                            <th style="padding:8px; text-align:center;">Acción</th>
                        </tr>
                    </thead>
                    <tbody id="ctb">
                    <?php if (count($clientes) == 0): ?>
                        <tr><td colspan="7" style="text-align:center; padding:30px; color:#94a3b8;">👥 No hay clientes registrados.</td></tr>
                    <?php else: foreach ($clientes as $c): ?>
                        <tr style="border-bottom:1px solid #f1f5f9; font-size:13px;">
                            <td style="padding:8px;"><b>#<?php echo $c['id']; ?></b></td>
                            <td style="padding:8px;">
                                <b><?php echo htmlspecialchars($c['nombre']); ?></b>
                                <?php if (!empty($c['cedula'])): ?>
                                    <br><small style="color:#64748b;"><?php echo htmlspecialchars($c['cedula']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td style="padding:8px; color:#475569;"><?php echo htmlspecialchars($c['telefono'] ?? '—'); ?></td>
                            <td style="padding:8px; font-family:monospace;">
                                <?php echo floatval($c['limite_credito_bs']) > 0 ? 'Bs. ' . number_format($c['limite_credito_bs'], 2) : '<small style="color:#94a3b8">Sin límite</small>'; ?>
                            </td>
                            <td style="padding:8px; font-family:monospace; font-weight:bold;" class="<?php echo $c['deuda'] > 0 ? 'text-red' : ''; ?>">
                                Bs. <?php echo number_format($c['deuda'], 2); ?>
                            </td>
                            <td style="padding:8px; color:#a855f7; font-weight:bold;">
                                <?php echo intval($c['puntos'] ?? 0); ?> 🌟
                            </td>
                            <td style="padding:8px; text-align:center;">
                                <div style="display:flex; gap:4px; justify-content:center;">
                                    <button class="btn btn-blue" style="padding:4px 8px; font-size:11px;" onclick="edit(<?php echo $c['id']; ?>, <?php echo htmlspecialchars(json_encode($c), ENT_QUOTES); ?>)" title="Editar">✏️</button>
                                    <button class="btn btn-red" style="padding:4px 8px; font-size:11px;" onclick="eliminar(<?php echo $c['id']; ?>)" title="Eliminar">🗑</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- MODAL EDITAR CLIENTE -->
<div id="modal-edit" class="modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div class="stat-card" style="background:#fff; width:90%; max-width:480px; padding:20px; border-radius:8px; position:relative;">
        <button class="modal-close" style="position:absolute; right:15px; top:12px; background:none; border:none; font-size:20px; cursor:pointer;" onclick="closeModal()">&times;</button>
        <h3 style="margin-top:0;">✏️ Editar Cliente</h3>
        
        <div style="display:flex; flex-direction:column; gap:10px; margin-top:10px;">
            <div class="form-group">
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569;">Nombre:</label>
                <input type="text" id="e-nom" class="form-control" style="width:100%; box-sizing:border-box;">
            </div>
            <div class="form-group">
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569;">Cédula / RIF:</label>
                <input type="text" id="e-ced" class="form-control" style="width:100%; box-sizing:border-box;">
            </div>
            <div class="form-group">
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569;">Teléfono:</label>
                <input type="text" id="e-tel" class="form-control" style="width:100%; box-sizing:border-box;">
            </div>
            <div class="form-group">
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569;">Dirección:</label>
                <input type="text" id="e-dir" class="form-control" style="width:100%; box-sizing:border-box;">
            </div>
            <div class="form-group">
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569;">Límite Crédito (Bs.):</label>
                <input type="number" id="e-lim" step="0.01" class="form-control" style="width:100%; box-sizing:border-box;">
            </div>
            <button class="btn btn-green" style="padding:10px; font-size:14px; margin-top:10px;" onclick="guardarEdit()">💾 Guardar Cambios</button>
        </div>
    </div>
</div>

<script>
var editId = 0;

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

// Búsqueda en tiempo real
document.getElementById('cb').addEventListener('input', function() {
    var q = this.value.toLowerCase();
    document.querySelectorAll('#ctb tr').forEach(function(tr) {
        tr.style.display = tr.textContent.toLowerCase().indexOf(q) >= 0 ? '' : 'none';
    });
});

// Guardar nuevo cliente
document.getElementById('fc').addEventListener('submit', async function(e) {
    e.preventDefault();
    var fd = new FormData();
    fd.append('nombre', document.getElementById('cn').value.trim());
    fd.append('cedula', document.getElementById('cc').value.trim());
    fd.append('telefono', document.getElementById('ct').value.trim());
    fd.append('direccion', document.getElementById('cd').value.trim());
    fd.append('limite_credito_bs', document.getElementById('clim').value);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');

    try {
        var r = await fetch('guardar_cliente.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) {
            location.reload();
        } else {
            showMsg('❌ ' + (d.message || 'Error al crear el cliente'), 'error');
        }
    } catch(err) {
        showMsg('❌ Error de comunicación con el servidor', 'error');
    }
});

function edit(id, c) {
    editId = id;
    document.getElementById('e-nom').value = c.nombre || '';
    document.getElementById('e-ced').value = c.cedula || '';
    document.getElementById('e-tel').value = c.telefono || '';
    document.getElementById('e-dir').value = c.direccion || '';
    document.getElementById('e-lim').value = c.limite_credito_bs || 0;
    
    var modal = document.getElementById('modal-edit');
    modal.style.display = 'flex';
}

function closeModal() {
    document.getElementById('modal-edit').style.display = 'none';
}

async function guardarEdit() {
    var fd = new FormData();
    fd.append('accion_upd', '1');
    fd.append('id', editId);
    fd.append('nombre', document.getElementById('e-nom').value.trim());
    fd.append('cedula', document.getElementById('e-ced').value.trim());
    fd.append('telefono', document.getElementById('e-tel').value.trim());
    fd.append('direccion', document.getElementById('e-dir').value.trim());
    fd.append('limite_credito_bs', document.getElementById('e-lim').value);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');

    try {
        var r = await fetch('clientes.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) {
            closeModal();
            location.reload();
        } else {
            showMsg('❌ ' + (d.message || 'Error al actualizar el cliente'), 'error');
        }
    } catch(err) {
        showMsg('❌ Error al procesar la actualización', 'error');
    }
}

async function eliminar(id) {
    var fd = new FormData();
    fd.append('accion', 'eliminar');
    fd.append('id', id);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');

    try {
        var r = await fetch('editar_eliminar_cliente.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) {
            location.reload();
        } else {
            showMsg('❌ ' + (d.message || 'Error al eliminar cliente'), 'error');
        }
    } catch(err) {
        showMsg('❌ Error al conectar con el servidor', 'error');
    }
}
</script>

<div id="ficha-modal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,.7);z-index:9999;overflow:auto"><div style="background:var(--bg-card);max-width:700px;margin:40px auto;border-radius:12px;padding:24px"><div style="display:flex;justify-content:space-between;margin-bottom:16px"><h3 style="margin:0">Ficha del Cliente</h3><button onclick="document.getElementById('ficha-modal').style.display='none'" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted)">X</button></div><div style="display:grid;grid-template-columns:1fr 1fr;gap:12px"><div><b>Nombre:</b> <span id="fc-nombre">-</span></div><div><b>CI:</b> <span id="fc-ci">-</span></div><div><b>Tel:</b> <span id="fc-tel">-</span></div><div><b>Email:</b> <span id="fc-email">-</span></div><div><b>Saldo:</b> <span id="fc-saldo" style="color:#dc2626">-</span></div><div><b>Limite:</b> <span id="fc-limite">-</span></div><div style="grid-column:span 2"><b>Total Compras:</b> <span id="fc-total" style="font-size:18px;color:var(--accent)">-</span></div><div style="grid-column:span 2"><b>Ultima:</b> <span id="fc-ultima">-</span></div><div style="grid-column:span 2"><b>Cumple:</b> <span id="fc-bday">-</span></div><div style="grid-column:span 2"><b>Nivel:</b> <span id="fc-nivel">-</span></div><div style="grid-column:span 2"><b>Notas:</b> <span id="fc-notas">-</span></div></div><h4 style="margin-top:16px">Ultimas Compras</h4><div style="max-height:200px;overflow:auto" id="fc-compras">-</div><div style="margin-top:16px;display:flex;gap:8px"><button class="btn btn-purple btn-sm" onclick="window.open('estado_cuenta_pdf.php?cliente='+(document.getElementById('fc-ci')?.textContent||''),'_blank')">Estado Cuenta</button><button class="btn btn-sm" onclick="document.getElementById('ficha-modal').style.display='none'">Cerrar</button></div></div></div><script>function verFichaCliente(id){document.getElementById('ficha-modal').style.display='block';fetch('obtener_clientes.php?accion=ficha&id='+id).then(r=>r.json()).then(function(d){if(d.success){document.getElementById('fc-nombre').textContent=d.nombre||'-';document.getElementById('fc-ci').textContent=d.ci||'-';document.getElementById('fc-tel').textContent=d.telefono||'-';document.getElementById('fc-email').textContent=d.email||'-';document.getElementById('fc-saldo').textContent='Bs.'+parseFloat(d.saldo||0).toFixed(2);document.getElementById('fc-limite').textContent='Bs.'+parseFloat(d.limite_credito||0).toFixed(2);document.getElementById('fc-total').textContent='Bs.'+parseFloat(d.total_compras||0).toFixed(2);document.getElementById('fc-ultima').textContent=d.ultima_compra||'Nunca';document.getElementById('fc-bday').textContent=d.cumpleanos||'-';var niv=d.total_compras>=50000?'Platino':d.total_compras>=20000?'Oro':d.total_compras>=5000?'Plata':'Bronce';document.getElementById('fc-nivel').textContent=niv+' ('+parseInt(d.num_compras||0)+'c)';document.getElementById('fc-notas').textContent=d.notas||'-';var h='<table style=width:100%;font-size:12px><tr><th>Fecha</th><th>Total</th><th>Est</th></tr>';(d.compras||[]).forEach(function(v){h+='<tr><td>'+v.fecha+'</td><td>Bs.'+parseFloat(v.total).toFixed(2)+'</td><td>'+v.estado+'</td></tr>'});document.getElementById('fc-compras').innerHTML=h+'</table>'}})}document.querySelectorAll('table tbody tr').forEach(function(tr){var m=(tr.cells[0]?.textContent||'').trim().match(/^\\d+/);if(m){tr.style.cursor='pointer';tr.addEventListener('click',function(){verFichaCliente(m[0])})}})</script>
<?php include __DIR__ . '/footer.php'; ?>