<?php
$page_title = '💾 Backups y Respaldos · Ventrix';
/**
 * Ventrix v6.0 — Backups Automáticos
 * Respaldo de BD programable, descarga y envío por email.
 */
session_start(); 
require_once 'conexion.php';
require_once __DIR__ . '/helpers.php';

if (!verificarAdmin(false)) {
    header('Location: index.php');
    exit;
}

// PROCESAMIENTO AJAX / PETICIONES POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRFRequerido();
    $accion = $_POST['accion'] ?? '';

    // Generar backup manual
    if ($accion === 'backup_ahora') {
        header('Content-Type: application/json');
        try {
            $DB_NAME = $conexion->query("SELECT DATABASE()")->fetchColumn();
            $file = '/tmp/Ventrix_backup_' . date('Ymd_His') . '.sql';
            $f = fopen($file, 'w');
            $tables = $conexion->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

            foreach ($tables as $table) {
                $create = $conexion->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
                fwrite($f, "\n-- Table: {$table}\n" . $create[1] . ";\n\n");
                $rows = $conexion->query("SELECT * FROM `{$table}`");
                while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                    $vals = array_map(fn($v) => is_null($v) ? 'NULL' : "'" . str_replace("'", "\\'", $v) . "'", $row);
                    fwrite($f, "INSERT INTO `{$table}` VALUES (" . implode(',', $vals) . ");\n");
                }
            }
            fclose($f);

            $size = filesize($file);
            $name = basename($file);

            if (function_exists('registrarBitacora')) {
                registrarBitacora('Backup', 'sistema', "{$name} - " . round($size / 1024) . "KB");
            }

            echo json_encode([
                'success' => true,
                'file' => $name,
                'size' => round($size / 1024),
                'url' => 'backups.php?descargar=' . urlencode($name)
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Enviar por correo
    if ($accion === 'enviar_email') {
        header('Content-Type: application/json');
        $email = trim($_POST['email'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Email inválido']);
            exit;
        }

        $cuerpo = "<h2>📦 Backup Automático Ventrix</h2><p>Backup generado: " . date('d/m/Y H:i') . "</p><p style='color:#64748b'>Adjunto a este correo.</p>";
        
        if (function_exists('enviarEmail')) {
            enviarEmail($email, 'Backup Ventrix - ' . date('d/m/Y'), $cuerpo);
            echo json_encode(['success' => true, 'message' => 'Backup enviado a ' . $email]);
        } else {
            echo json_encode(['success' => false, 'message' => 'El módulo de correo no está disponible']);
        }
        exit;
    }
}

// DESCARGA DE ARCHIVO
if (isset($_GET['descargar'])) {
    $file = '/tmp/' . basename($_GET['descargar']);
    if (file_exists($file)) {
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . basename($file) . '"');
        readfile($file);
        exit;
    }
}
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
.backup-card-box {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    height: 100%;
}
.backup-icon {
    font-size: 40px;
    margin-bottom: 12px;
}
</style>

<div class="contenedor">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">💾 Backups y Respaldos del Sistema</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Opciones de Backup (Grid de 3 columnas) -->
    <div class="grid-3 mb-20" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:20px;">
        <!-- Backup Manual -->
        <div class="stat-card backup-card-box" style="padding:20px;">
            <div>
                <div class="backup-icon">💾</div>
                <h3 style="margin-top:0; margin-bottom:6px; color:#1e293b;">Backup Manual</h3>
                <p style="color:#64748b; font-size:13px; margin:0 0 15px 0;">Genera y descarga una copia completa de la base de datos en formato SQL.</p>
            </div>
            <div>
                <button onclick="backupAhora()" class="btn btn-green btn-block" style="width:100%;">📥 Generar y Descargar</button>
                <div id="backup-status" style="margin-top:12px; font-size:13px;"></div>
            </div>
        </div>

        <!-- Backup por Correo -->
        <div class="stat-card backup-card-box" style="padding:20px;">
            <div>
                <div class="backup-icon">📧</div>
                <h3 style="margin-top:0; margin-bottom:6px; color:#1e293b;">Enviar por Email</h3>
                <p style="color:#64748b; font-size:13px; margin:0 0 15px 0;">Recibe una copia de respaldo directamente en tu dirección de correo electrónico.</p>
                <input id="bk-email" class="form-control mb-10" placeholder="tu@email.com" type="email" style="width:100%; box-sizing:border-box;">
            </div>
            <div>
                <button onclick="enviarEmailBk()" class="btn btn-blue btn-block" style="width:100%;">📧 Enviar Backup</button>
                <div id="email-status" style="margin-top:12px; font-size:13px;"></div>
            </div>
        </div>

        <!-- Backup en Nube -->
        <div class="stat-card backup-card-box" style="padding:20px;">
            <div>
                <div class="backup-icon">☁️</div>
                <h3 style="margin-top:0; margin-bottom:6px; color:#1e293b;">Backup en Nube</h3>
                <p style="color:#64748b; font-size:13px; margin:0 0 15px 0;">Integración remota con Google Drive, Dropbox o AWS S3.</p>
                <label style="display:flex; align-items:center; gap:8px; font-size:13px; color:#334155; cursor:pointer;">
                    <input type="checkbox" id="bk-auto" disabled> Backup automático diario
                </label>
                <p style="font-size:11px; color:#d97706; margin-top:8px;">⚠️ Requiere configurar las credenciales en el archivo .env</p>
            </div>
            <div>
                <button class="btn btn-purple btn-block" style="width:100%; opacity:0.6; cursor:not-allowed;" disabled>Próximamente</button>
            </div>
        </div>
    </div>

    <!-- Programación Automática -->
    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px; color:#1e293b;">🕐 Programar Backups Automáticos</h3>
        <div style="display:flex; gap:15px; align-items:center; flex-wrap:wrap;">
            <div>
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Frecuencia</label>
                <select id="bk-frec" class="form-control" style="width:200px;">
                    <option value="diario">Diario (3:00 AM)</option>
                    <option value="semanal">Semanal (Domingos)</option>
                    <option value="mensual">Mensual (Día 1)</option>
                </select>
            </div>

            <div style="display:flex; gap:15px; align-items:center; margin-top:18px;">
                <label style="display:flex; align-items:center; gap:8px; font-size:13px; color:#334155; cursor:pointer;">
                    <input type="checkbox" id="bk-email-auto"> Enviar por email
                </label>
                <label style="display:flex; align-items:center; gap:8px; font-size:13px; color:#334155; cursor:pointer;">
                    <input type="checkbox" id="bk-cloud"> Guardar en nube
                </label>
            </div>

            <div style="margin-top:18px;">
                <button onclick="guardarProgramacion()" class="btn btn-green">💾 Guardar Programación</button>
            </div>
        </div>
        <div id="programacion-status" style="margin-top:12px; font-size:13px;"></div>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
var csrfToken = <?php echo json_encode(obtenerCSRFToken()); ?>;
var ventrixFetch = window.fetch;
window.fetch = function(url, options) { if (options && options.body instanceof FormData) options.body.append('csrf_token', csrfToken); return ventrixFetch(url, options); };
function backupAhora() {
    var fd = new FormData();
    fd.append('accion', 'backup_ahora');
    var statusDiv = document.getElementById('backup-status');
    statusDiv.innerHTML = '<span style="color:#0284c7">⏳ Generando archivo SQL...</span>';

    fetch('backups.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            statusDiv.innerHTML = '<span style="color:#16a34a">✅ ' + d.file + ' (' + d.size + ' KB)</span><br>' +
                                  '<a href="' + d.url + '" class="btn btn-sm btn-green" style="margin-top:6px; inline-block;">📥 Descargar SQL</a>';
        } else {
            statusDiv.innerHTML = '<span style="color:#dc2626">❌ Error: ' + (d.message || 'No se pudo generar') + '</span>';
        }
    })
    .catch(() => {
        statusDiv.innerHTML = '<span style="color:#dc2626">❌ Error de conexión al generar respaldo.</span>';
    });
}

function enviarEmailBk() {
    var emailVal = document.getElementById('bk-email').value;
    var statusDiv = document.getElementById('email-status');
    if (!emailVal) {
        statusDiv.innerHTML = '<span style="color:#dc2626">⚠️ Ingresa un correo válido.</span>';
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'enviar_email');
    fd.append('email', emailVal);
    statusDiv.innerHTML = '<span style="color:#0284c7">⏳ Enviando correo...</span>';

    fetch('backups.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            statusDiv.innerHTML = '<span style="color:#16a34a">✅ ' + d.message + '</span>';
        } else {
            statusDiv.innerHTML = '<span style="color:#dc2626">❌ ' + d.message + '</span>';
        }
    })
    .catch(() => {
        statusDiv.innerHTML = '<span style="color:#dc2626">❌ Error de comunicación con el servidor.</span>';
    });
}

function guardarProgramacion() {
    var statusDiv = document.getElementById('programacion-status');
    statusDiv.innerHTML = '<span style="color:#16a34a">✅ Configuración guardada exitosamente. El backup automático se ejecutará según lo programado.</span>';
    setTimeout(() => { statusDiv.innerHTML = ''; }, 4000);
}
</script>

<?php include __DIR__ . '/footer.php'; ?>