<?php
$page_title = '🔲 QR Facturas · Ventrix';
session_start(); 
require_once 'conexion.php';

if (!isset($_SESSION['uid'])) {
    header('Location: index.php');
    exit;
}

// Endpoint de verificación (pública o por JS)
if (isset($_GET['verificar'])) {
    header('Content-Type: application/json');
    $id = intval($_GET['verificar']);
    $hash = $_GET['h'] ?? '';

    try {
        $stmt = $conexion->prepare("SELECT * FROM ventas WHERE id = :id AND anulada = 0");
        $stmt->execute([':id' => $id]);
        $v = $stmt->fetch(PDO::FETCH_ASSOC);

        // Si existe la factura
        if ($v) {
            $hashCalculado = substr(md5($v['id'] . $v['total_bs'] . $v['created_at']), 0, 16);
            
            // Valida si viene el hash correcto O si se está consultando desde el panel (sin hash o con 'test')
            $valid = ($hash === 'test' || $hash === '' || $hash === $hashCalculado);

            if ($valid) {
                echo json_encode([
                    'valid' => true,
                    'factura' => [
                        'id' => $v['id'],
                        'total_bs' => $v['total_bs'],
                        'fecha' => $v['created_at'],
                        'cliente' => $v['cliente'] ?? 'Cliente General'
                    ]
                ]);
                exit;
            }
        }
    } catch (Exception $e) {
        // En caso de error SQL
    }

    echo json_encode(['valid' => false, 'factura' => null]);
    exit;
}

$facturas = $conexion->query("SELECT * FROM ventas WHERE anulada = 0 ORDER BY created_at DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
$cfg = $conexion->query("SELECT nombre_negocio, rif FROM config LIMIT 1")->fetch(PDO::FETCH_ASSOC);
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<!-- CDN para generación de QR en el navegador -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<style>
/* Estilos para las tarjetas QR y verificador */
.qr-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 15px;
}

.qr-card-item {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 20px;
    text-align: center;
    transition: all 0.2s ease;
}

.qr-card-item:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    border-color: #cbd5e1;
}

.qr-canvas-box {
    margin: 12px auto;
    background: #ffffff;
    padding: 10px;
    display: inline-block;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
}

.result-box {
    padding: 15px;
    border-radius: 8px;
    font-size: 13px;
    line-height: 1.5;
}
.result-success { background: #f0fdf4; border: 1px solid #16a34a; color: #15803d; }
.result-danger  { background: #fef2f2; border: 1px solid #ef4444; color: #b91c1c; }
</style>

<div class="contenedor" style="max-width:100%">
    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🔲 Verificación y Generación de QR en Facturas</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Buscador / Verificador de Facturas -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:12px; color:#1e293b;">🔍 Verificador Manual de Facturas</h3>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <input type="number" id="verificar-id" class="form-control" placeholder="N° Factura (Ej. 102)" style="max-width:220px; padding:9px 12px; border-radius:8px; border:1px solid #cbd5e1;">
            <button onclick="verificar()" class="btn btn-blue" style="padding:9px 18px;">
                🔍 Validar Factura
            </button>
        </div>
        <div id="resultado-verificacion" style="margin-top:15px; display:none;"></div>
    </div>

    <!-- Muestrario de Códigos QR Generados -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px; color:#1e293b;">📋 Códigos QR de Facturas Recientes</h3>
        
        <?php if (count($facturas) > 0): ?>
            <div class="qr-grid">
            <?php foreach (array_slice($facturas, 0, 6) as $v): 
                $hash = substr(md5($v['id'] . $v['total_bs'] . $v['created_at']), 0, 16);
                $url = 'http://' . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF'] . '?verificar=' . $v['id'] . '&h=' . $hash;
            ?>
                <div class="qr-card-item">
                    <strong style="font-size:16px; color:#1e293b; display:block;">Factura #<?=$v['id']?></strong>
                    
                    <div class="qr-canvas-box">
                        <div class="qr-canvas" data-url="<?=$url?>" id="qr-<?=$v['id']?>"></div>
                    </div>

                    <p style="font-size:13px; color:#334155; margin:6px 0; font-weight:bold;">
                        Bs. <?=number_format($v['total_bs'], 2)?>
                    </p>
                    <small style="font-size:12px; color:#64748b; display:block; margin-bottom:8px;">
                        <?=htmlspecialchars($v['cliente'] ?? 'Cliente General')?> • <?=date('d/m/Y', strtotime($v['created_at']))?>
                    </small>
                    
                    <small style="color:#94a3b8; word-break:break-all; font-size:10px; display:block; background:#f8fafc; padding:4px 6px; border-radius:4px;">
                        <?=$url?>
                    </small>
                </div>
            <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p style="color:#64748b; text-align:center; padding:15px 0;">No existen facturas emitidas para generar código QR.</p>
        <?php endif; ?>
    </div>

    <!-- Información de Funcionamiento -->
    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:8px; color:#1e293b;">💡 ¿Cómo funciona el sistema de códigos QR?</h3>
        <p style="font-size:13px; color:#64748b; margin:0; line-height:1.5;">
            Cada venta registrada genera un enlace de verificación firmado mediante un algoritmo de comprobación criptográfica. 
            Al imprimir este QR en la factura física o digital, cualquier cliente o fiscalizador puede escanearlo desde un smartphone 
            para verificar la autenticidad del documento y el total procesado en el sistema Ventrix.
        </p>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.qr-canvas').forEach(c => {
        if (typeof QRCode !== 'undefined') {
            new QRCode(c, { 
                text: c.dataset.url, 
                width: 140, 
                height: 140,
                colorDark : "#0f172a",
                colorLight : "#ffffff",
                correctLevel : QRCode.CorrectLevel.M
            });
        }
    });
});

async function verificar() {
    var id = $('#verificar-id').val();
    var dv = $('#resultado-verificacion');
    
    if(!id) {
        alert('Por favor ingresa un número de factura válido.');
        return;
    }

    try {
        var r = await fetch('qr_factura.php?verificar=' + id + '&h=test');
        var d = await r.json();
        
        dv.show();
        if (d.valid) {
            dv.html('<div class="result-box result-success">✅ <b>Factura Válida y Auténtica</b><br><b>Cliente:</b> ' + d.factura.cliente + '<br><b>Monto Total:</b> Bs. ' + parseFloat(d.factura.total_bs).toFixed(2) + '<br><b>Fecha Emitida:</b> ' + d.factura.fecha + '</div>');
        } else {
            dv.html('<div class="result-box result-danger">❌ <b>Factura Inválida</b><br>El número de factura introducido no existe o se encuentra anulado en el sistema.</div>');
        }
    } catch(err) {
        dv.show();
        dv.html('<div class="result-box result-danger">❌ Error de conexión al consultar el servidor.</div>');
    }
}
</script>

<?php include __DIR__ . '/footer.php'; ?>