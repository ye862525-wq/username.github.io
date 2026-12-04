<?php
/**
 * Ventrix v7.2 — Autenticación 2FA (TOTP — Google Authenticator / Authy)
 */
$page_title = '🔐 Autenticación 2FA · Ventrix';
session_start();

// Sincronización de Zona Horaria
date_default_timezone_set('America/Caracas');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

if (!verificarAuth(false)) {
    header('Location: index.php'); 
    exit; 
}

$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'];

// Obtener datos del usuario mediante PDO
$stmt = $conexion->prepare("SELECT * FROM usuarios WHERE id = :id");
$stmt->execute([':id' => $uid]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) { 
    header('Location: index.php'); 
    exit; 
}

// ---------------------------------------------------------------------
// FUNCIONES NATIVAS TOTP Y BASE32
// ---------------------------------------------------------------------

/**
 * Genera una clave secreta compatible con Base32 (A-Z, 2-7)
 */
function generarSecretBase32($length = 16) {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = '';
    for ($i = 0; $i < $length; $i++) {
        $secret .= $chars[random_int(0, 31)];
    }
    return $secret;
}

/**
 * Decodifica una cadena Base32 a formato binario
 */
function base32Decode($secret) {
    $base32chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = strtoupper(trim($secret));
    $binaryString = '';
    
    for ($i = 0; $i < strlen($secret); $i++) {
        $position = strpos($base32chars, $secret[$i]);
        if ($position === false) continue;
        $binaryString .= sprintf('%05b', $position);
    }

    $bytes = array();
    for ($i = 0; $i < strlen($binaryString); $i += 8) {
        if ($i + 8 <= strlen($binaryString)) {
            $bytes[] = chr(bindec(substr($binaryString, $i, 8)));
        }
    }
    return implode('', $bytes);
}

/**
 * Valida el código TOTP evaluando una ventana amplia para absorción de desfase de hora del servidor.
 */
function verificarTotpCodigo($secret, $code) {
    $code = trim($code);
    if (strlen($code) !== 6 || !ctype_digit($code)) return false;

    $secretBin = base32Decode($secret);
    $timeStep = 30;
    $currentTime = floor(time() / $timeStep);

    // TOTP tolera como máximo una pequeña desviación de reloj.
    for ($i = -1; $i <= 1; $i++) {
        $time = pack('N*', 0) . pack('N*', $currentTime + $i);
        $hash = hash_hmac('sha1', $time, $secretBin, true);
        $offset = ord($hash[19]) & 0xf;
        $otp = (
            ((ord($hash[$offset + 0]) & 0x7f) << 24) |
            ((ord($hash[$offset + 1]) & 0xff) << 16) |
            ((ord($hash[$offset + 2]) & 0xff) << 8) |
            (ord($hash[$offset + 3]) & 0xff)
        ) % 1000000;

        $calculatedCode = str_pad($otp, 6, '0', STR_PAD_LEFT);
        if (hash_equals($calculatedCode, $code)) {
            return true;
        }
    }
    return false;
}

// ---------------------------------------------------------------------
// PROCESAMIENTO DE PETICIONES AJAX
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    header('Content-Type: application/json; charset=utf-8');
    validarCSRFRequerido();
    
    if ($_POST['accion'] === 'habilitar') {
        $secret = generarSecretBase32(16);
        
        $stmtHabilitar = $conexion->prepare("UPDATE usuarios SET totp_secret = :s, totp_enabled = 0 WHERE id = :id");
        $stmtHabilitar->execute([':s' => $secret, ':id' => $uid]);
        
        if (function_exists('registrarBitacora')) {
            registrarBitacora('2FA Generado', 'seguridad', $user['nombre'] ?? '');
        }
        
        echo json_encode(['success' => true, 'secret' => $secret]);
        exit;
    }
    
    if ($_POST['accion'] === 'verificar') {
        $intentos2fa = (int) ($_SESSION['2fa_attempts'] ?? 0);
        if ($intentos2fa >= 5) {
            echo json_encode(['success' => false, 'message' => 'Demasiados intentos. Ingresa tu PIN nuevamente.']);
            unset($_SESSION['2fa_pending_uid'], $_SESSION['2fa_pending_ts'], $_SESSION['2fa_attempts']);
            exit;
        }
        $code = trim($_POST['codigo'] ?? '');
        $secret = $user['totp_secret'] ?? '';
        
        if (!$secret) {
            echo json_encode(['success' => false, 'message' => 'Primero genera un código secreto.']);
            exit;
        }

        $valid = verificarTotpCodigo($secret, $code);

        if ($valid) {
            unset($_SESSION['2fa_attempts']);
            $stmtActivar = $conexion->prepare("UPDATE usuarios SET totp_enabled = 1 WHERE id = :id");
            $stmtActivar->execute([':id' => $uid]);
            
            if (function_exists('registrarBitacora')) {
                registrarBitacora('2FA Activado', 'seguridad', $user['nombre'] ?? '');
            }
            echo json_encode(['success' => true]);
        } else {
            $_SESSION['2fa_attempts'] = $intentos2fa + 1;
            $horaServidor = date('H:i:s');
            echo json_encode([
                'success' => false, 
                'message' => "Código inválido. Hora servidor: {$horaServidor}. Revisa la hora de tu móvil."
            ]);
        }
        exit;
    }
    
    if ($_POST['accion'] === 'deshabilitar') {
        $stmtDes = $conexion->prepare("UPDATE usuarios SET totp_secret = NULL, totp_enabled = 0 WHERE id = :id");
        $stmtDes->execute([':id' => $uid]);
        
        if (function_exists('registrarBitacora')) {
            registrarBitacora('2FA Deshabilitado', 'seguridad', $user['nombre'] ?? '');
        }
        echo json_encode(['success' => true]);
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Acción no válida']);
    exit;
}

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🔐 Autenticación en Dos Pasos (2FA)</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Mensaje de estado dinámico -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <div style="max-width: 600px; margin: 0 auto;">
        <?php if (empty($user['totp_enabled'])): ?>
        <div class="stat-card" style="padding: 25px; text-align: center;">
            <h3 style="margin-top:0; color:#1e293b;">🔒 Activar Doble Factor de Autenticación</h3>
            <p style="color:#64748b; font-size:14px; margin-bottom:20px">
                Escanea el código QR con <strong>Google Authenticator</strong> o <strong>Authy</strong> para vincular tu cuenta con Ventrix.
            </p>
            
            <?php if (empty($user['totp_secret'])): ?>
                <div style="padding: 20px 0;">
                    <button onclick="habilitar()" class="btn btn-green btn-lg" style="font-size:16px; padding:12px 24px;">⚡ Generar Clave Secreta</button>
                </div>
            <?php else: ?>
                <div style="text-align:center; margin:20px 0">
                    <div id="qr-container" style="display:inline-block; padding:16px; background:#fff; border:2px solid #e2e8f0; border-radius:12px; margin-bottom:14px">
                        <canvas id="qr-canvas"></canvas>
                    </div>
                    <code style="font-size:18px; letter-spacing:4px; color:#16a34a; display:block; margin:12px 0; font-family:monospace; background:#f1f5f9; padding:12px 20px; border-radius:8px; word-break:break-all; border:1px dashed #cbd5e1;">
                        <?php echo chunk_split($user['totp_secret'], 4, ' '); ?>
                    </code>
                    <p style="color:#64748b; font-size:12px">Copia esta clave de respaldo o escanea el QR</p>
                </div>
                
                <div style="max-width:320px; margin:20px auto 0 auto; text-align:left;">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:6px; text-align:center;">
                        Código de verificación (6 dígitos):
                    </label>
                    <input type="text" id="2fa-code" class="form-control" maxlength="6" placeholder="000000" 
                        style="font-size:26px; letter-spacing:8px; text-align:center; font-family:monospace; width:100%; box-sizing:border-box; margin-bottom:12px;" autocomplete="off">
                    <button onclick="verificar()" class="btn btn-green btn-block" style="width:100%; padding:10px;">✅ Verificar y Activar 2FA</button>
                </div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="stat-card" style="text-align:center; padding: 30px;">
            <h3 style="margin-top:0; color:#1e293b;">🟢 Estado de Seguridad: Protegido</h3>
            <div style="font-size:56px; margin:16px 0;">🛡️</div>
            <p style="color:#16a34a; font-size:15px; font-weight:600; margin-bottom:20px;">
                Tu cuenta está completamente protegida mediante autenticación de doble factor.
            </p>
            <button onclick="deshabilitar()" class="btn btn-red" style="padding:10px 20px;">⚠️ Deshabilitar Autenticación 2FA</button>
        </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.1/build/qrcode.min.js"></script>
<script>
var csrfToken = <?php echo json_encode(obtenerCSRFToken()); ?>;
var ventrixFetch = window.fetch;
window.fetch = function(url, options) { if (options && options.body instanceof FormData) options.body.append('csrf_token', csrfToken); return ventrixFetch(url, options); };
function showMsg(text, type) {
    var msgDiv = document.getElementById('status-msg');
    msgDiv.textContent = text;
    msgDiv.style.display = 'block';
    msgDiv.style.background = (type === 'success') ? '#f0fdf4' : '#fef2f2';
    msgDiv.style.color = (type === 'success') ? '#15803d' : '#b91c1c';
    msgDiv.style.border = '1px solid ' + ((type === 'success') ? '#bbf7d0' : '#fecaca');
    setTimeout(function() { msgDiv.style.display = 'none'; }, 4000);
}

async function habilitar() {
    try {
        var r = await fetch(window.location.pathname, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'accion=habilitar'
        });
        var d = await r.json();
        if (d.success) {
            location.reload();
        } else {
            showMsg('❌ ' + (d.message || 'Error al generar clave'), 'error');
        }
    } catch(e) {
        showMsg('❌ Error de conexión al servidor.', 'error');
    }
}

async function verificar() {
    var code = document.getElementById('2fa-code').value.trim();
    if (code.length < 6) {
        showMsg('⚠️ Ingresa el código de 6 dígitos completo', 'error');
        return;
    }
    try {
        var r = await fetch(window.location.pathname, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'accion=verificar&codigo=' + encodeURIComponent(code)
        });
        var d = await r.json();
        if (d.success) {
            location.reload();
        } else {
            showMsg('❌ ' + (d.message || 'Código de seguridad inválido'), 'error');
            document.getElementById('2fa-code').value = '';
            document.getElementById('2fa-code').focus();
        }
    } catch(e) {
        showMsg('❌ Error de conexión con el servidor.', 'error');
    }
}

async function deshabilitar() {
    if (!confirm('⚠️ ¿Estás seguro de que deseas deshabilitar la autenticación 2FA? Tu cuenta será menos segura.')) return;
    try {
        var r = await fetch(window.location.pathname, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'accion=deshabilitar'
        });
        var d = await r.json();
        if (d.success) {
            location.reload();
        } else {
            showMsg('❌ Error al deshabilitar el servicio 2FA', 'error');
        }
    } catch(e) {
        showMsg('❌ Error de comunicación con el servidor.', 'error');
    }
}

<?php if (!empty($user['totp_secret']) && empty($user['totp_enabled'])): ?>
document.addEventListener('DOMContentLoaded', function() {
    var secret = <?php echo json_encode($user['totp_secret']); ?>;
    var userEmail = <?php echo json_encode($user['nombre'] ?? $user['usuario'] ?? 'usuario'); ?>;
    
    var qrUrl = 'otpauth://totp/Ventrix:' + encodeURIComponent(userEmail) + '?secret=' + secret + '&issuer=Ventrix';
    
    var canvas = document.getElementById('qr-canvas');
    if (canvas && typeof QRCode !== 'undefined' && QRCode.toCanvas) {
        QRCode.toCanvas(canvas, qrUrl, { width: 180, margin: 1 }, function (error) {
            if (error) console.error(error);
        });
    }
});
<?php endif; ?>
</script>

<?php include __DIR__ . '/footer.php'; ?>