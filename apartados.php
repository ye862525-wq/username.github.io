<?php
/**
 * Ventrix v7.2 — Apartados / Reservaciones (con sidebar)
 */
$page_title = '📌 Apartados y Reservaciones · Ventrix';
session_start();
error_reporting(E_ALL); ini_set('display_errors', 0);

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

if (!verificarAuth(false)) { 
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.00;

// Auto-vencer apartados vencidos
$conexion->exec("UPDATE apartados SET estado='vencido' WHERE estado='activo' AND fecha_limite < CURDATE()");

// Procesar acciones AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'crear') {
            $cli = trim($_POST['cliente'] ?? '');
            $tel = trim($_POST['telefono'] ?? '');
            $prods = json_decode($_POST['productos'] ?? '[]', true);
            $ab = floatval($_POST['abonado'] ?? 0);
            $lim = $_POST['fecha_limite'] ?? date('Y-m-d', strtotime('+30 days'));
            $notas = trim($_POST['notas'] ?? '');
            
            if (empty($cli)) throw new Exception("El nombre del cliente es obligatorio.");
            if (empty($prods)) throw new Exception("Agregue al menos un producto al apartado.");
            
            $tbs = 0;
            foreach ($prods as $p) {
                if (intval($p['producto_id']) <= 0) continue;
                $tbs += floatval($p['precio_bs']) * floatval($p['cantidad']);
            }

            if ($tbs <= 0) throw new Exception("Seleccione productos válidos.");
            
            $stmt = $conexion->prepare(
                "INSERT INTO apartados (cliente, telefono, productos_json, total_bs, abonado_bs, fecha_limite, notas, estado) 
                 VALUES (:c, :t, :pj, :tb, :ab, :fl, :no, 'activo')"
            );
            $stmt->execute([
                ':c' => $cli, ':t' => $tel, ':pj' => json_encode($prods),
                ':tb' => $tbs, ':ab' => $ab, ':fl' => $lim, ':no' => $notas
            ]);
            
            $idNuevo = $conexion->lastInsertId();

            if (function_exists('registrarBitacora')) {
                registrarBitacora('Nuevo Apartado', 'apartados', "$cli — Bs. " . number_format($tbs, 2));
            }

            echo json_encode(["success" => true, "id" => $idNuevo]);
            exit;
        }
        
        if ($accion === 'abonar') {
            $id = intval($_POST['id'] ?? 0);
            $m = floatval($_POST['monto'] ?? 0);
            if ($m <= 0) throw new Exception("El monto ingresado debe ser mayor a 0");
            
            $conexion->prepare("UPDATE apartados SET abonado_bs = abonado_bs + :m WHERE id = :i")
                ->execute([':m' => $m, ':i' => $id]);

            if (function_exists('registrarBitacora')) {
                registrarBitacora('Abono a Apartado', 'apartados', "#$id — Bs. $m");
            }

            echo json_encode(["success" => true]);
            exit;
        }
        
        if ($accion === 'retirar') {
            $id = intval($_POST['id'] ?? 0);
            $conexion->prepare("UPDATE apartados SET estado = 'retirado' WHERE id = :i")
                ->execute([':i' => $id]);

            if (function_exists('registrarBitacora')) {
                registrarBitacora('Apartado Retirado', 'apartados', "#$id");
            }

            echo json_encode(["success" => true]);
            exit;
        }
        
        if ($accion === 'cancelar') {
            $id = intval($_POST['id'] ?? 0);
            $conexion->prepare("UPDATE apartados SET estado = 'cancelado' WHERE id = :i")
                ->execute([':i' => $id]);

            if (function_exists('registrarBitacora')) {
                registrarBitacora('Apartado Cancelado', 'apartados', "#$id");
            }

            echo json_encode(["success" => true]);
            exit;
        }
        
        echo json_encode(["success" => false, "message" => "Acción no válida"]);
    } catch (Exception $e) {
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
    exit;
}

// Datos para la vista
$aps = $conexion->query(
    "SELECT * FROM apartados ORDER BY FIELD(estado, 'activo', 'vencido', 'retirado', 'cancelado'), fecha_limite ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$prods = $conexion->query(
    "SELECT id, codigo, nombre, precio_bs, precio_usd, stock FROM productos WHERE stock > 0 ORDER BY nombre"
)->fetchAll(PDO::FETCH_ASSOC);

$statA = $conexion->query(
    "SELECT COUNT(*) as t, COALESCE(SUM(total_bs),0) as tb, COALESCE(SUM(abonado_bs),0) as ab 
     FROM apartados WHERE estado = 'activo'"
)->fetch(PDO::FETCH_ASSOC);

include __DIR__ . '/sidebar.php';
?>
            <style>
input{
    color: white;
}select{
   color: white; 
}option{
    background-color: #1a1a2e;
}
</style>
<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📌 Apartados / Reservaciones</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Banner de estado de mensajes -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <!-- Tarjetas Estadísticas -->
    <div class="stats-row" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:15px;">
            <div class="stat-label" style="font-size:12px; font-weight:bold;">📌 Activos</div>
            <div class="stat-value" style="font-size:22px; font-weight:bold;"><?php echo $statA['t']; ?></div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div class="stat-label" style="font-size:12px; font-weight:bold;">💰 Total Apartado</div>
            <div class="stat-value text-blue" style="font-size:22px; font-weight:bold; color:#0284c7;">Bs. <?php echo number_format($statA['tb'], 2); ?></div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div class="stat-label" style="font-size:12px; font-weight:bold;">💵 Abonado Total</div>
            <div class="stat-value text-green" style="font-size:22px; font-weight:bold; color:#16a34a;">Bs. <?php echo number_format($statA['ab'], 2); ?></div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div class="stat-label" style="font-size:12px; font-weight:bold;">⏳ Saldo Pendiente</div>
            <div class="stat-value" style="font-size:22px; font-weight:bold; color:#eab308;">Bs. <?php echo number_format($statA['tb'] - $statA['ab'], 2); ?></div>
        </div>
    </div>

    <div class="grid-2" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(450px, 1fr)); gap:20px;">
        <!-- FORMULARIO CREAR APARTADO -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0;">➕ Nuevo Apartado</h3>
            
            <div class="form-group" style="margin-bottom:12px;">
                <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Cliente (*):</label>
                <input type="text" id="cli" class="form-control" placeholder="Nombre completo del cliente" style="width:100%; box-sizing:border-box;">
            </div>
            
            <div class="form-group" style="margin-bottom:12px;">
                <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Teléfono:</label>
                <input type="text" id="tel" class="form-control" placeholder="04121234567" style="width:100%; box-sizing:border-box;">
            </div>
            
            <div class="form-group" style="margin-bottom:12px;">
                <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Productos a Reservar:</label>
                <div id="lineas" style="border:1px dashed #cbd5e1; padding:10px; border-radius:8px; min-height:60px;color: black;"></div>
                <button class="btn btn-blue" onclick="aL()" style="padding:6px 12px; font-size:12px; margin-top:8px;">➕ Agregar producto</button>
            </div>
            
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px; margin-bottom:12px;">
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Abono Inicial (Bs.):</label>
                    <input type="number" id="ab" class="form-control" step="0.01" value="0" min="0" style="width:100%; box-sizing:border-box;">
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Fecha Límite:</label>
                    <input type="date" id="fl" class="form-control" value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>" style="width:100%; box-sizing:border-box;">
                </div>
            </div>
            
            <div class="form-group" style="margin-bottom:12px;">
                <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px;">Notas o Detalle Adicional:</label>
                <textarea id="not" class="form-control" rows="2" placeholder="Opcional..." style="width:100%; box-sizing:border-box;"></textarea>
            </div>
            
            <div style="padding:12px; border:1px solid #e2e8f0; border-radius:8px; font-weight:bold; text-align:right; font-size:15px; margin-top:10px;">
                Monto Total: <span id="tot" style="color:#0284c7; font-size:20px; font-family:monospace;">Bs. 0.00</span>
            </div>
            
            <button class="btn btn-green" style="width:100%; padding:12px; margin-top:12px; font-size:15px;" onclick="crear()">📌 Guardar y Crear Apartado</button>
        </div>
        
        <!-- LISTADO DE APARTADOS -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; margin-bottom:14px;">📋 Registro de Apartados</h3>
            <div class="table-wrap" style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse;">
                    <thead>
                        <tr style="border-bottom:2px solid #e2e8f0; text-align:left; font-size:12px;">
                            <th style="padding:8px;">#</th>
                            <th style="padding:8px;">Cliente</th>
                            <th style="padding:8px;">Total</th>
                            <th style="padding:8px;">Abonado</th>
                            <th style="padding:8px;">Falta</th>
                            <th style="padding:8px;">Vence</th>
                            <th style="padding:8px;">Estado</th>
                            <th style="padding:8px; text-align:center;">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($aps) == 0): ?>
                        <tr><td colspan="8" style="text-align:center; padding:30px; color:#94a3b8;">📌 No hay apartados registrados en el sistema.</td></tr>
                    <?php else: foreach ($aps as $a):
                        $falta = floatval($a['total_bs']) - floatval($a['abonado_bs']);
                        $badgeStyle = 'background:#e2e8f0;';
                        if ($a['estado'] === 'activo') $badgeStyle = 'background:#dcfce7; color:#166534;';
                        if ($a['estado'] === 'vencido') $badgeStyle = 'background:#fee2e2; color:#991b1b;';
                        if ($a['estado'] === 'retirado') $badgeStyle = 'background:#e0f2fe; color:#075985;';
                        if ($a['estado'] === 'cancelado') $badgeStyle = 'background:#fef3c7; color:#92400e;';
                    ?>
                    <tr style="border-bottom:1px solid #f1f5f9; font-size:13px;">
                        <td style="padding:8px;"><b>#<?php echo $a['id']; ?></b></td>
                        <td style="padding:8px;">
                            <b><?php echo htmlspecialchars($a['cliente']); ?></b>
                            <?php if($a['telefono']): ?><br><small style="color:#64748b;">📱 <?php echo htmlspecialchars($a['telefono']); ?></small><?php endif; ?>
                        </td>
                        <td style="padding:8px; font-family:monospace;">Bs. <?php echo number_format($a['total_bs'], 2); ?></td>
                        <td style="padding:8px; font-family:monospace; color:#16a34a;">Bs. <?php echo number_format($a['abonado_bs'], 2); ?></td>
                        <td style="padding:8px; font-family:monospace; font-weight:bold; color:<?php echo $falta > 0 ? '#dc2626' : '#16a34a'; ?>;">
                            Bs. <?php echo number_format($falta, 2); ?>
                        </td>
                        <td style="padding:8px;"><small style="color:#64748b;"><?php echo date('d/m/Y', strtotime($a['fecha_limite'])); ?></small></td>
                        <td style="padding:8px;">
                            <span style="padding:3px 8px; border-radius:12px; font-size:10px; font-weight:bold; <?php echo $badgeStyle; ?>">
                                <?php echo strtoupper($a['estado']); ?>
                            </span>
                        </td>
                        <td style="padding:8px; text-align:center;">
                            <div style="display:flex; gap:4px; justify-content:center;">
                                <?php if ($a['estado'] === 'activo' || $a['estado'] === 'vencido'): ?>
                                    <button class="btn btn-green" style="padding:4px 8px; font-size:11px;" onclick="promptAbono(<?php echo $a['id']; ?>, <?php echo $falta; ?>)" title="Registrar Abono">💵</button>
                                    <?php if ($falta <= 0): ?>
                                        <button class="btn btn-blue" style="padding:4px 8px; font-size:11px;" onclick="retirar(<?php echo $a['id']; ?>)" title="Marcar como Retirado">📦</button>
                                    <?php endif; ?>
                                    <button class="btn btn-red" style="padding:4px 8px; font-size:11px;" onclick="cancelar(<?php echo $a['id']; ?>)" title="Cancelar Apartado">✕</button>
                                <?php endif; ?>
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

<script>
var PROD_LIST = <?php echo json_encode($prods); ?>;
var TASA = <?php echo $tasa; ?>;
var L = [];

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

function aL() {
    L.push({producto_id: 0, nombre: '', cantidad: 1, precio_bs: 0});
    render();
}

function qL(i) { 
    L.splice(i, 1); 
    render(); 
}

function uL(i, k, v) {
    L[i][k] = (k === 'cantidad' || k === 'precio_bs') ? (parseFloat(v) || 0) : v;
    if (k === 'producto_id') {
        var p = PROD_LIST.find(function(x) { return x.id == v; });
        if (p) {
            L[i].nombre = p.nombre;
            var precioUsd = parseFloat(p.precio_usd) || 0;
            L[i].precio_bs = precioUsd > 0 ? (precioUsd * TASA) : (parseFloat(p.precio_bs) || 0);
        }
    }
    render();
}

function render() {
    var c = document.getElementById('lineas'), t = 0;
    if (L.length === 0) {
        c.innerHTML = '<span style="font-size:12px; color:#94a3b8; display:block; text-align:center; padding:8px;">Sin productos añadidos al apartado.</span>';
        document.getElementById('tot').textContent = 'Bs. 0.00';
        return;
    }

    c.innerHTML = L.map(function(l, i) {
        var s = l.cantidad * l.precio_bs;
        t += s;
        return '<div style="display:flex; gap:6px; margin-bottom:6px; flex-wrap:wrap; align-items:center;">' +
            '<select onchange="uL(' + i + ',\'producto_id\',this.value)" class="form-control" style="flex:2; min-width:140px;">' +
            '<option value="0">— Seleccione producto —</option>' +
            PROD_LIST.map(function(p) {
                return '<option value="' + p.id + '" ' + (l.producto_id == p.id ? 'selected' : '') + '>' + 
                       (p.codigo ? '#' + p.codigo + ' ' : '') + p.nombre + ' (Stock: ' + p.stock + ')</option>';
            }).join('') +
            '</select>' +
            '<input type="number" value="' + l.cantidad + '" step="0.01" min="0.01" oninput="uL(' + i + ',\'cantidad\',this.value)" class="form-control" style="width:70px;" placeholder="Cant.">' +
            '<input type="number" value="' + l.precio_bs + '" step="0.01" oninput="uL(' + i + ',\'precio_bs\',this.value)" class="form-control" style="width:100px;" placeholder="Bs.">' +
            '<button class="btn btn-red" onclick="qL(' + i + ')" style="padding:4px 8px;">✕</button>' +
            '</div>';
    }).join('');
    document.getElementById('tot').textContent = 'Bs. ' + t.toFixed(2);
}

async function crear() {
    if (L.length === 0) { 
        showMsg('⚠️ Agregue productos al apartado', 'error'); 
        return; 
    }
    var cli = document.getElementById('cli').value.trim();
    if (!cli) { 
        showMsg('⚠️ Ingrese el nombre del cliente', 'error'); 
        return; 
    }
    
    var fd = new FormData();
    fd.append('accion', 'crear');
    fd.append('cliente', cli);
    fd.append('telefono', document.getElementById('tel').value.trim());
    fd.append('productos', JSON.stringify(L));
    fd.append('abonado', document.getElementById('ab').value);
    fd.append('fecha_limite', document.getElementById('fl').value);
    fd.append('notas', document.getElementById('not').value.trim());
    
    try {
        var r = await fetch('apartados.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) {
            location.reload();
        } else {
            showMsg('❌ ' + (d.message || 'Error al guardar apartado'), 'error');
        }
    } catch(e) {
        showMsg('❌ Error de comunicación con el servidor', 'error');
    }
}

function promptAbono(id, falta) {
    var m = prompt('💰 Ingrese el monto a abonar en Bolívares (Bs.):', falta.toFixed(2));
    if (!m || parseFloat(m) <= 0) return;
    ejecutarAbono(id, parseFloat(m));
}

async function ejecutarAbono(id, monto) {
    var fd = new FormData();
    fd.append('accion', 'abonar');
    fd.append('id', id);
    fd.append('monto', monto);
    
    try {
        var r = await fetch('apartados.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) {
            location.reload();
        } else {
            showMsg('❌ ' + (d.message || 'Error al procesar el abono'), 'error');
        }
    } catch(e) {
        showMsg('❌ Error de conexión al abonar', 'error');
    }
}

async function retirar(id) {
    var fd = new FormData();
    fd.append('accion', 'retirar');
    fd.append('id', id);
    try {
        var r = await fetch('apartados.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) location.reload();
    } catch(e) {
        showMsg('❌ Error al actualizar estado del apartado', 'error');
    }
}

async function cancelar(id) {
    var fd = new FormData();
    fd.append('accion', 'cancelar');
    fd.append('id', id);
    try {
        var r = await fetch('apartados.php', { method: 'POST', body: fd });
        var d = await r.json();
        if (d.success) location.reload();
    } catch(e) {
        showMsg('❌ Error al cancelar apartado', 'error');
    }
}

// Iniciar con una línea vacía al cargar
aL();
</script>

<?php include __DIR__ . '/footer.php'; ?>