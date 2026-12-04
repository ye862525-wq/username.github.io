<?php
$page_title = '🚚 Delivery y Envíos · Ventrix';
session_start(); 
require_once 'conexion.php';

if (!isset($_SESSION['uid'])) { 
    header('Location: index.php'); 
    exit; 
}

// Crear nuevo envío vía AJAX
if (isset($_POST['accion']) && $_POST['accion'] === 'crear') {
    header('Content-Type: application/json');
    $vid = intval($_POST['venta_id'] ?? 0); 
    $dir = trim($_POST['direccion'] ?? ''); 
    $zona = trim($_POST['zona'] ?? '');
    $costo = floatval($_POST['costo_envio'] ?? 0); 
    $repartidor = trim($_POST['repartidor'] ?? '');

    $stmt = $conexion->prepare("INSERT INTO delivery(venta_id, direccion_entrega, zona, costo_envio_bs, repartidor, estado) VALUES(:v, :d, :z, :c, :r, 'pendiente')");
    $stmt->execute([
        ':v' => $vid,
        ':d' => $dir,
        ':z' => $zona,
        ':c' => $costo,
        ':r' => $repartidor
    ]);

    echo json_encode(['success' => true, 'id' => $conexion->lastInsertId()]); 
    exit;
}

// Cambiar estado de delivery
if (isset($_POST['accion']) && $_POST['accion'] === 'cambiar_estado') {
    header('Content-Type: application/json');
    $stmt = $conexion->prepare("UPDATE delivery SET estado = :e WHERE id = :id");
    $stmt->execute([
        ':e' => $_POST['estado'],
        ':id' => intval($_POST['id'])
    ]);

    echo json_encode(['success' => true]); 
    exit;
}

// Carga de pedidos y zonas
$entregas = $conexion->query("SELECT d.*, v.cliente, v.total_bs FROM delivery d LEFT JOIN ventas v ON d.venta_id = v.id ORDER BY d.created_at DESC LIMIT 50")->fetchAll();
$zonas = ['centro' => 'Centro', 'norte' => 'Norte', 'sur' => 'Sur', 'este' => 'Este', 'oeste' => 'Oeste', 'otra' => 'Otra'];
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
/* Estilos para badges de estado */
.badge-del {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: bold;
    text-transform: uppercase;
}
.badge-pendiente { background: #fef3c7; color: #92400e; }
.badge-en_camino { background: #dbeafe; color: #1e40af; }
.badge-entregado { background: #d1fae5; color: #065f46; }
.badge-cancelado { background: #fee2e2; color: #991b1b; }

/* Timeline y tarjetas de envíos */
.delivery-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 16px;
    margin-bottom: 12px;
    transition: all 0.2s ease;
}

.delivery-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.05);
}
</style>

<div class="contenedor" style="max-width:100%">
    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🚚 Delivery y Control de Envíos</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Indicadores Principales -->
    <div class="stats-row mb-20" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px;">
        <div class="stat-card" style="padding:15px 20px;">
            <div class="stat-label" style="color:#64748b; font-size:13px;">⏳ Pendientes de Salida</div>
            <div class="stat-value" style="color:#f59e0b; font-size:24px; font-weight:bold; margin-top:5px;">
                <?= count(array_filter($entregas, fn($e) => $e['estado'] == 'pendiente')) ?>
            </div>
        </div>

        <div class="stat-card" style="padding:15px 20px;">
            <div class="stat-label" style="color:#64748b; font-size:13px;">🛵 En Camino</div>
            <div class="stat-value" style="color:#2563eb; font-size:24px; font-weight:bold; margin-top:5px;">
                <?= count(array_filter($entregas, fn($e) => $e['estado'] == 'en_camino')) ?>
            </div>
        </div>

        <div class="stat-card" style="padding:15px 20px;">
            <div class="stat-label" style="color:#64748b; font-size:13px;">✅ Entregados Hoy</div>
            <div class="stat-value" style="color:#16a34a; font-size:24px; font-weight:bold; margin-top:5px;">
                <?= count(array_filter($entregas, fn($e) => $e['estado'] == 'entregado' && date('Y-m-d', strtotime($e['created_at'])) == date('Y-m-d'))) ?>
            </div>
        </div>
    </div>

    <!-- Formulario para Nuevo Envío -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px; color:#1e293b;">➕ Registrar Nuevo Envío</h3>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap:12px; align-items:end;">
            <div>
                <label style="font-size:12px; font-weight:bold; color:#475569; display:block; margin-bottom:4px;"># Venta</label>
                <input id="d-venta" type="number" class="form-control" placeholder="Ej. 102" style="width:100%; padding:8px 10px;">
            </div>

            <div style="grid-column: span 2;">
                <label style="font-size:12px; font-weight:bold; color:#475569; display:block; margin-bottom:4px;">Dirección de Entrega</label>
                <input id="d-dir" class="form-control" placeholder="Av. Principal, Edif. A, Apto 4..." style="width:100%; padding:8px 10px;">
            </div>

            <div>
                <label style="font-size:12px; font-weight:bold; color:#475569; display:block; margin-bottom:4px;">Zona</label>
                <select id="d-zona" class="form-control" style="width:100%; padding:8px 10px;">
                    <?php foreach($zonas as $k => $v): ?>
                        <option value="<?=$k?>"><?=$v?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label style="font-size:12px; font-weight:bold; color:#475569; display:block; margin-bottom:4px;">Costo Envío (Bs.)</label>
                <input id="d-costo" type="number" step="0.01" class="form-control" placeholder="0.00" value="0" style="width:100%; padding:8px 10px;">
            </div>

            <div>
                <label style="font-size:12px; font-weight:bold; color:#475569; display:block; margin-bottom:4px;">Repartidor</label>
                <input id="d-rep" class="form-control" placeholder="Nombre repartidor" style="width:100%; padding:8px 10px;">
            </div>

            <div>
                <button onclick="crearEnvio()" class="btn btn-green" style="width:100%; padding:9px 15px;">
                    🚚 Guardar Envío
                </button>
            </div>
        </div>
    </div>

    <!-- Seguimiento de Entregas -->
    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px; border-bottom:1px solid #eee; padding-bottom:10px; color:#1e293b;">
            📋 Seguimiento de Entregas Recientes
        </h3>

        <?php if (count($entregas) > 0): ?>
            <?php foreach($entregas as $e): 
                $statusIcon = ['pendiente' => '⏳', 'en_camino' => '🛵', 'entregado' => '✅', 'cancelado' => '❌'];
                $borderColor = $e['estado'] == 'entregado' ? '#16a34a' : ($e['estado'] == 'en_camino' ? '#2563eb' : ($e['estado'] == 'cancelado' ? '#ef4444' : '#f59e0b'));
            ?>
            <div class="delivery-card" style="border-left: 4px solid <?=$borderColor?>;">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                    <div>
                        <strong style="font-size:15px; color:#1e293b;">#<?=$e['id']?></strong>
                        <span style="color:#64748b; font-size:13px;"> | Venta: #<?=$e['venta_id']?> — <?=htmlspecialchars($e['cliente'] ?? 'Cliente General')?></span>
                        <div style="font-size:13px; color:#334155; margin-top:4px;">
                            🏠 <b><?=htmlspecialchars($e['direccion_entrega'])?></b>
                        </div>
                    </div>

                    <div>
                        <span class="badge-del badge-<?=$e['estado']?>">
                            <?=$statusIcon[$e['estado']] ?? ''?> <?=str_replace('_', ' ', $e['estado'])?>
                        </span>
                    </div>
                </div>

               <div style="font-size:12px; color:#64748b; margin-top:8px; display:flex; gap:15px; flex-wrap:wrap;">
                    <span><b>Zona:</b> <?=htmlspecialchars(ucfirst($e['zona']))?></span>
                    <span><b>Flete:</b> Bs. <?=number_format($e['costo_envio_bs'], 2)?></span>
                    <span><b>Repartidor:</b> <?=htmlspecialchars($e['repartidor'] ?: 'Por asignar')?></span>
                    <span><b>Fecha:</b> <?=date('d/m/Y h:i A', strtotime($e['created_at']))?></span>
                </div>

                <!-- Botón de Link de Seguimiento -->
                <div style="margin-top: 10px;">
                    <?php 
                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
                        $seguimientoUrl = $protocol . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . '/seguir.php?id=' . $e['id'];
                    ?>
                    <button class="btn btn-sm" style="background:#f1f5f9; color:#334155; border:1px solid #cbd5e1;" onclick="copiarLink('<?=$seguimientoUrl?>')">
                        🔗 Copiar Link de Seguimiento
                    </button>
                </div>

                <?php if ($e['estado'] !== 'entregado' && $e['estado'] !== 'cancelado'): ?>
                    <div style="margin-top:12px; padding-top:10px; border-top:1px dashed #e2e8f0; display:flex; gap:8px;">
                        <?php if ($e['estado'] === 'pendiente'): ?>
                            <button class="btn btn-sm btn-blue" onclick="cambiarEstado(<?=$e['id']?>, 'en_camino')">
                                🛵 En Camino
                            </button>
                        <?php endif; ?>
                        
                        <button class="btn btn-sm btn-green" onclick="cambiarEstado(<?=$e['id']?>, 'entregado')">
                            ✅ Entregado
                        </button>
                        
                        <button class="btn btn-sm btn-red" onclick="cambiarEstado(<?=$e['id']?>, 'cancelado')">
                            ❌ Cancelar
                        </button>
                    </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="color:#64748b; text-align:center; padding:20px 0;">No se han registrado entregas en el sistema.</p>
        <?php endif; ?>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
function crearEnvio() {
    var ventaId = $('#d-venta').val();
    var dir = $('#d-dir').val();

    if (!dir) {
        alert("Por favor ingresa la dirección de entrega.");
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'crear');
    fd.append('venta_id', ventaId);
    fd.append('direccion', dir);
    fd.append('zona', $('#d-zona').val());
    fd.append('costo_envio', $('#d-costo').val());
    fd.append('repartidor', $('#d-rep').val());

    fetch('delivery.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            location.reload();
        } else {
            alert("Ocurrió un error al crear el envío.");
        }
    })
    .catch(() => alert("Error en la conexión al servidor."));
}

function cambiarEstado(id, estado) {
    var fd = new FormData();
    fd.append('accion', 'cambiar_estado');
    fd.append('id', id);
    fd.append('estado', estado);

    fetch('delivery.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            location.reload();
        } else {
            alert("No se pudo actualizar el estado del envío.");
        }
    })
    .catch(() => alert("Error en la conexión al servidor."));
}function copiarLink(url) {
    // Método alternativo compatible con todos los navegadores y HTTP/HTTPS
    var aux = document.createElement("input");
    aux.setAttribute("value", url);
    document.body.appendChild(aux);
    aux.select();
    
    try {
        var successful = document.execCommand('copy');
        if (successful) {
            alert("¡Link de seguimiento copiado al portapapeles! Ya puedes enviárselo al cliente por WhatsApp.");
        } else {
            alert("No se pudo copiar el enlace automáticamente. URL: " + url);
        }
    } catch (err) {
        alert("Error al intentar copiar el enlace. URL: " + url);
    }
    
    document.body.removeChild(aux);
}
</script>

<?php include __DIR__ . '/footer.php'; ?>