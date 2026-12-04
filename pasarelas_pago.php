<?php
/**
 * Ventrix v7.5 — Módulo de Generación y Cobro por Pago Móvil QR
 */
$page_title = '📱 Pago Móvil QR · Ventrix';
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/conexion.php';

$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
if (!$uid) { 
    header('Location: index.php'); 
    exit; 
}

$cfgStmt = $conexion->query("SELECT pago_movil_banco, pago_movil_cedula, pago_movil_telefono, nombre_negocio FROM config LIMIT 1");
$cfg = $cfgStmt ? $cfgStmt->fetch(PDO::FETCH_ASSOC) : [];

$banco    = $cfg['pago_movil_banco'] ?? '';
$cedula   = $cfg['pago_movil_cedula'] ?? '';
$telefono = $cfg['pago_movil_telefono'] ?? '';
$negocio  = $cfg['nombre_negocio'] ?? 'Ventrix POS';

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📱 Módulo de Cobro por Pago Móvil QR</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <?php if (empty($banco) || empty($telefono) || empty($cedula)): ?>
        <div class="stat-card" style="border-left:5px solid #dc2626; padding:20px;">
            <h3 style="margin-top:0; color:#dc2626;">⚠️ Configuración de Pago Móvil Incompleta</h3>
            <p style="color:#64748b; font-size:14px;">Por favor ingresa los datos correspondientes al banco, número de cédula/RIF y número telefónico en el apartado de ajustes del sistema para habilitar la generación de códigos QR de cobro.</p>
            <a href="ajustes.php" class="btn btn-green mt-10" style="display:inline-block; margin-top:10px;">⚙️ Ir a Configuración de Ajustes</a>
        </div>
    <?php else: ?>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap:20px;">
            <div class="stat-card" style="padding:20px;">
                <h3 style="margin-top:0; color:#1e293b; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📱 Generar QR de Cobro</h3>
                <div class="form-group mb-10" style="margin-bottom:14px;">
                    <label style="font-size:12px; color:#64748b; display:block; margin-bottom:4px;">Monto a cobrar (Bs.):</label>
                    <input type="number" id="qr-monto" class="form-control" value="0" step="0.01" min="0" oninput="actualizarQR()" style="font-size:20px; text-align:center; font-weight:bold; height:48px;">
                </div>
                <div class="form-group mb-10" style="margin-bottom:14px;">
                    <label style="font-size:12px; color:#64748b; display:block; margin-bottom:4px;">Concepto de Pago:</label>
                    <input type="text" id="qr-concepto" class="form-control" value="Pago <?= htmlspecialchars($negocio) ?>" oninput="actualizarQR()" style="width:100%;">
                </div>
                <div class="qr-img" id="qr-box" style="text-align:center; padding:15px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; margin-top:14px;">
                    <img id="qr-img" src="" alt="QR Pago Móvil" width="240" height="240" style="display:none; margin:0 auto;">
                    <p style="color:#94a3b8; font-size:13px; margin:20px 0;" id="qr-placeholder">ℹ️ Ingrese un monto superior a 0 para generar el código QR</p>
                </div>
                <p style="font-size:11px; color:#64748b; margin-top:10px; text-align:center;">📷 El cliente escanea el código directamente con su aplicación bancaria</p>
            </div>

            <div class="stat-card" style="padding:20px;">
                <h3 style="margin-top:0; color:#1e293b; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">🏦 Datos Bancarios Afiliados</h3>
                <div style="display:flex; flex-direction:column; gap:12px; font-size:14px; margin-top:16px;">
                    <div class="flex-between"><span style="color:#64748b;">Banco:</span> <strong style="color:#1e293b;"><?= htmlspecialchars($banco) ?></strong></div>
                    <div class="flex-between"><span style="color:#64748b;">Cédula / RIF:</span> <strong style="color:#1e293b;"><?= htmlspecialchars($cedula) ?></strong></div>
                    <div class="flex-between"><span style="color:#64748b;">Teléfono:</span> <strong style="color:#0284c7;"><?= htmlspecialchars($telefono) ?></strong></div>
                    <div class="flex-between"><span style="color:#64748b;">Negocio:</span> <strong style="color:#1e293b;"><?= htmlspecialchars($negocio) ?></strong></div>
                </div>
                <hr style="border:0; border-top:1px solid #e2e8f0; margin:20px 0;">
                <div style="background:#f1f5f9; padding:15px; border-radius:6px;">
                    <p style="font-size:12px; color:#334155; line-height:1.6; margin:0;">
                        💡 <b>Instrucciones de Uso:</b><br>
                        1. Digite el monto total de la venta en bolívares.<br>
                        2. Pida al cliente escanear el código QR con la app de su banco preferido.<br>
                        3. Confirme la recepción de los fondos antes de entregar la mercancía o finalizar la factura.
                    </p>
                </div>
            </div>
        </div>

        <script>
        var montoIni = parseFloat(<?= floatval($_GET['monto'] ?? 0) ?>);
        if (montoIni > 0) {
            window.addEventListener('DOMContentLoaded', function() {
                document.getElementById('qr-monto').value = montoIni;
                actualizarQR();
            });
        }

        function actualizarQR() {
            var monto = parseFloat(document.getElementById('qr-monto').value) || 0;
            var concepto = document.getElementById('qr-concepto').value.trim() || 'Pago';
            var img = document.getElementById('qr-img');
            var ph = document.getElementById('qr-placeholder');

            if (monto <= 0) {
                img.style.display = 'none';
                ph.style.display = 'block';
                return;
            }

            var d = 'PagoMovil|Banco:' + '<?= addslashes($banco) ?>' + '|CI:' + '<?= addslashes($cedula) ?>' + '|Tlf:' + '<?= addslashes($telefono) ?>' + '|Monto:' + monto.toFixed(2) + '|Concepto:' + encodeURIComponent(concepto);
            
            img.src = 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=' + encodeURIComponent(d);
            img.style.display = 'block';
            ph.style.display = 'none';
        }
        </script>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/footer.php'; ?>
