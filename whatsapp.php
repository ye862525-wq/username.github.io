<?php
$page_title = '💬 WhatsApp · Ventrix';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

if (!isset($_SESSION['uid'])) {
    header('Location: index.php');
    exit;
}

$cfgWhatsApp = $conexion->query("SELECT * FROM config LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$ventas = $conexion->query("SELECT v.* FROM ventas v WHERE v.anulada = 0 AND v.cliente != 'Publico General' ORDER BY v.created_at DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);

// Procesar envío de factura vía AJAX
if (isset($_POST['accion']) && $_POST['accion'] === 'enviar_factura') {
    header('Content-Type: application/json');
    validarCSRFRequerido();
    $vid = intval($_POST['venta_id'] ?? 0); 
    $telefono = preg_replace('/[^0-9]/', '', $_POST['telefono'] ?? '');

    if (strlen($telefono) < 10) {
        echo json_encode(['success' => false, 'message' => 'Ingresa un número de teléfono válido (Mínimo 10 dígitos).']);
        exit;
    }

    // Consulta de la venta
    $stmtVenta = $conexion->prepare("SELECT * FROM ventas WHERE id = :id");
    $stmtVenta->execute([':id' => $vid]);
    $v = $stmtVenta->fetch(PDO::FETCH_ASSOC);

    if (!$v) {
        echo json_encode(['success' => false, 'message' => 'La venta especificada no existe.']);
        exit;
    }

    // Consulta de los ítems de la venta
    $stmtItems = $conexion->prepare("SELECT * FROM ventas_items WHERE venta_id = :id");
    $stmtItems->execute([':id' => $vid]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    // Construcción del mensaje
    $msg = "🧾 *FACTURA #" . $vid . "*\n";
    $msg .= ($cfgWhatsApp['nombre_negocio'] ?? 'Ventrix') . "\n\n";
    $msg .= "📅 " . date('d/m/Y H:i', strtotime($v['created_at'])) . "\n";
    $msg .= "👤 Cliente: " . $v['cliente'] . "\n\n";
    
    foreach ($items as $i) {
        $msg .= "• " . $i['producto_nombre'] . " x" . $i['cantidad'] . " = Bs. " . number_format($i['total_bs'], 2) . "\n";
    }
    
    $msg .= "\n💰 *TOTAL: Bs. " . number_format($v['total_bs'], 2) . "*\n";
    if (!empty($v['tasa_bcv'])) {
        $msg .= "💵 Tasa BCV: " . $v['tasa_bcv'] . "\n";
    }

    $wa = urlencode($msg);
    $url = "https://wa.me/58{$telefono}?text={$wa}";

    if (function_exists('registrarBitacora')) {
        registrarBitacora('WhatsApp', 'ventas', "Factura #{$vid} enviada a {$telefono}");
    }

    echo json_encode(['success' => true, 'url' => $url, 'mensaje' => $msg]); 
    exit;
}

// Procesar compartir catálogo vía AJAX
if (isset($_POST['accion']) && $_POST['accion'] === 'enviar_catalogo') {
    header('Content-Type: application/json');
    validarCSRFRequerido();
    $telefono = preg_replace('/[^0-9]/', '', $_POST['telefono'] ?? '');
    
    $protocolo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $urlCatalogo = $protocolo . '://' . $_SERVER['HTTP_HOST'] . '/catalogo_digital.php';
    
    $msg = "🛍️ *Catálogo de Productos*\n";
    $msg .= ($cfgWhatsApp['nombre_negocio'] ?? 'Ventrix') . "\n\n";
    $msg .= "📱 Consulta nuestra disponibilidad y lista de productos actualizada aquí:\n{$urlCatalogo}";

    $wa = urlencode($msg);
    $urlWa = "https://wa.me/58{$telefono}?text={$wa}";

    echo json_encode(['success' => true, 'url' => $urlWa]); 
    exit;
}
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
/* Estilos para el módulo de WhatsApp */
.wa-btn {
    background-color: #25d366;
    color: #ffffff;
    font-weight: bold;
    border: none;
    border-radius: 8px;
    padding: 10px 18px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: background 0.2s ease;
}

.wa-btn:hover {
    background-color: #1ebc57;
}

.wa-preview-box {
    margin-top: 15px;
    background: #e5ddd5;
    color: #111b21;
    padding: 15px;
    border-radius: 10px;
    font-family: system-ui, sans-serif;
    font-size: 13px;
    line-height: 1.4;
    white-space: pre-wrap;
    border-left: 4px solid #25d366;
    box-shadow: 0 2px 5px rgba(0,0,0,0.05);
}
</style>

<div class="contenedor" style="max-width:100%">
    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">💬 Integración con WhatsApp Business</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Sección principal dividida en dos columnas -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap:20px;" class="mb-20">
        
        <!-- Enviar Factura -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; margin-bottom:15px; color:#1e293b;">📤 Enviar Factura Digital</h3>
            
            <div style="margin-bottom:12px;">
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Seleccionar Venta:</label>
                <select id="wa-venta" class="form-control" style="width:100%; padding:9px; border-radius:8px; border:1px solid #cbd5e1;">
                    <?php if (count($ventas) > 0): ?>
                        <?php foreach($ventas as $v): ?>
                            <option value="<?=$v['id']?>">
                                Factura #<?=$v['id']?> — <?=htmlspecialchars($v['cliente'])?> (Bs. <?=number_format($v['total_bs'], 2)?>)
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="0">No existen ventas recientes asociadas a clientes</option>
                    <?php endif; ?>
                </select>
            </div>

            <div style="margin-bottom:15px;">
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Número de Teléfono (WhatsApp):</label>
                <input id="wa-tel" class="form-control" placeholder="Ej. 4141234567" style="width:100%; padding:9px; border-radius:8px; border:1px solid #cbd5e1;">
            </div>

            <button onclick="enviarFactura()" class="wa-btn" style="width:100%; justify-content:center;">
                📤 Generar y Enviar Factura
            </button>

            <!-- Previsualización del mensaje -->
            <div id="wa-preview-container" style="display:none;">
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-top:15px;">Vista Previa del Mensaje:</label>
                <div id="wa-preview" class="wa-preview-box"></div>
            </div>
        </div>

        <!-- Compartir Catálogo -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; margin-bottom:15px; color:#1e293b;">🛍️ Compartir Catálogo Digital</h3>
            
            <div style="margin-bottom:15px;">
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Teléfono del Cliente:</label>
                <input id="wa-tel-cat" class="form-control" placeholder="Ej. 4129876543" style="width:100%; padding:9px; border-radius:8px; border:1px solid #cbd5e1;">
            </div>

            <button onclick="enviarCatalogo()" class="wa-btn" style="width:100%; justify-content:center;">
                📤 Enviar Enlace de Catálogo
            </button>

            <div style="margin-top:20px; padding:15px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px;">
                <small style="color:#166534; font-weight:bold; display:block; margin-bottom:4px;">Enlace Público Directo:</small>
                <code style="word-break:break-all; color:#15803d; font-size:12px;">
                    <?php $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http'; echo $proto . '://' . $_SERVER['HTTP_HOST'] . '/catalogo_digital.php'; ?>
                </code>
            </div>
        </div>
    </div>

    <!-- Panel Informativo de Configuración Meta -->
    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:8px; color:#1e293b;">⚙️ Configuración Avanzada — WhatsApp Business API</h3>
        <p style="color:#64748b; font-size:13px; margin:0; line-height:1.5;">
            Para habilitar el envío automatizado en segundo plano sin abrir ventanas del navegador mediante la API Cloud oficial de Meta, 
            configura las variables del entorno en tu archivo <code>.env</code>:<br>
            <strong style="color:#334155;">WHATSAPP_PHONE_ID</strong> y <strong style="color:#334155;">WHATSAPP_TOKEN</strong>.
        </p>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
function enviarFactura() {
    var ventaId = $('#wa-venta').val();
    var tel = $('#wa-tel').val();

    if (!ventaId || ventaId == "0") {
        alert("Selecciona una venta válida.");
        return;
    }

    if (!tel) {
        alert("Ingresa un número de teléfono de destino.");
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'enviar_factura');
    fd.append('venta_id', ventaId);
    fd.append('telefono', tel);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');

    fetch('whatsapp.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            $('#wa-preview-container').show();
            $('#wa-preview').text(d.mensaje);
            window.open(d.url, '_blank');
        } else {
            alert('❌ ' + d.message);
        }
    })
    .catch(() => alert("Error en la solicitud al servidor."));
}

function enviarCatalogo() {
    var tel = $('#wa-tel-cat').val();

    if (!tel) {
        alert("Ingresa un número de teléfono de destino.");
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'enviar_catalogo');
    fd.append('telefono', tel);
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');

    fetch('whatsapp.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            window.open(d.url, '_blank');
        } else {
            alert("Ocurrió un error al procesar el enlace.");
        }
    })
    .catch(() => alert("Error en la solicitud al servidor."));
}
</script>

<?php include __DIR__ . '/footer.php'; ?>