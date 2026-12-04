<?php
include __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';
if (!verificarAdmin(false)) { http_response_code(403); exit('Diagnóstico restringido.'); }

$checks = [];
$failures = 0;

function addCheck($name, $ok, $detail = '') {
    global $checks, $failures;
    $checks[] = ['name' => $name, 'ok' => (bool)$ok, 'detail' => $detail];
    if (!$ok) $failures++;
}

function renderBadge($ok) {
    return '<span style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;letter-spacing:.03em;' . ($ok ? 'background:rgba(34,197,94,.15);color:#4ade80;border:1px solid rgba(34,197,94,.35)' : 'background:rgba(239,68,68,.12);color:#f87171;border:1px solid rgba(239,68,68,.35)') . '">' . ($ok ? 'OK' : 'FALLO') . '</span>';
}

addCheck('Carga de conexión', isset($conexion) && $conexion instanceof PDO, $conexion instanceof PDO ? 'PDO activo y listo para consultas' : 'No se pudo inicializar PDO');

if (isset($conexion) && $conexion instanceof PDO) {
    $requiredTables = ['config','usuarios','productos','clientes','ventas','ventas_items','compras','creditos','cierres_caja','bitacora'];
    $existingTables = $conexion->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($requiredTables as $table) {
        $exists = in_array($table, $existingTables, true);
        addCheck('Tabla: ' . $table, $exists, $exists ? 'Disponible' : 'No encontrada');
    }
}

addCheck('Sesión PHP', session_status() === PHP_SESSION_ACTIVE, 'Estado: ' . (session_status() === PHP_SESSION_ACTIVE ? 'activa' : 'inactiva'));
$_SESSION['test_marker'] = 'ok';
addCheck('Persistencia de sesión', !empty($_SESSION['test_marker']) && $_SESSION['test_marker'] === 'ok', 'Sesión escribiéndose correctamente');

$csrf = obtenerCSRFToken();
addCheck('CSRF token', !empty($csrf) && is_string($csrf), 'Generado: ' . substr($csrf, 0, 12) . '...');
addCheck('Validación CSRF', validarCSRFToken($csrf), 'Token actual validado correctamente');

if (function_exists('obtenerTasa')) {
    $tasa = obtenerTasa();
    addCheck('Función obtenerTasa()', is_numeric($tasa) && (float)$tasa > 0, 'Valor devuelto: ' . number_format((float)$tasa, 2, ',', '.') . '');
}

if (function_exists('obtenerStockCritico')) {
    $stockCritico = obtenerStockCritico();
    addCheck('Función obtenerStockCritico()', is_int($stockCritico) || is_numeric($stockCritico), 'Valor devuelto: ' . (int)$stockCritico);
}

if (function_exists('tienePermiso')) {
    $permAnon = tienePermiso('ventas', 'ver');
    addCheck('Permisos: usuario visitante', !$permAnon, 'Acceso anónimo rechazado correctamente');
}

if (function_exists('registrarBitacora')) {
    $bitacoraOk = registrarBitacora('Prueba de sistema', 'diagnostico', 'Validación del sistema Ventrix');
    addCheck('Función registrarBitacora()', $bitacoraOk, $bitacoraOk ? 'Se registró la prueba en bitácora' : 'No se pudo registrar');
}

if (function_exists('crearNotificacion')) {
    $notifOk = crearNotificacion('info', 'Prueba del sistema', 'Validación funcional de Ventrix', intval($_SESSION['uid'] ?? 0) ?: 0, 'sistema', 0);
    addCheck('Función crearNotificacion()', $notifOk, $notifOk ? 'Se creó la notificación de prueba' : 'No se pudo crear');
}

if (isset($conexion) && $conexion instanceof PDO) {
    $schemaResult = $conexion->query("SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = DATABASE() ")->fetch();
    addCheck('Base de datos accesible', !empty($schemaResult['total']) && (int)$schemaResult['total'] > 0, 'Tablas detectadas en la BD: ' . (int)($schemaResult['total'] ?? 0));
}

$summaryOk = $failures === 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test del Sistema · Ventrix</title>
    <style>
        :root {
            --bg: #0f172a;
            --panel: rgba(15, 23, 42, 0.82);
            --panel-2: rgba(17, 24, 39, 0.9);
            --border: rgba(148, 163, 184, 0.2);
            --text: #e2e8f0;
            --muted: #94a3b8;
            --ok: #22c55e;
            --bad: #ef4444;
            --warn: #f59e0b;
            --accent: #8b5cf6;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: Inter, Arial, sans-serif;
            background: radial-gradient(circle at top, rgba(139,92,246,0.18), transparent 30%), linear-gradient(180deg, #020817 0%, #0f172a 100%);
            color: var(--text);
            min-height: 100vh;
            padding: 32px 18px;
        }
        .wrap {
            max-width: 1100px;
            margin: 0 auto;
            background: rgba(15, 23, 42, 0.8);
            border: 1px solid var(--border);
            border-radius: 20px;
            box-shadow: 0 25px 80px rgba(0,0,0,0.35);
            overflow: hidden;
        }
        .header {
            background: linear-gradient(135deg, rgba(139,92,246,0.25), rgba(34,197,94,0.12));
            border-bottom: 1px solid var(--border);
            padding: 24px 28px;
        }
        .header h1 {
            margin: 0;
            font-size: clamp(24px, 2vw, 32px);
            letter-spacing: -0.03em;
        }
        .sub {
            margin-top: 8px;
            color: var(--muted);
            font-size: 14px;
        }
        .status-bar {
            padding: 18px 28px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            border-radius: 999px;
            font-weight: 700;
            border: 1px solid var(--border);
            background: rgba(255,255,255,0.03);
        }
        .status-pill .dot {
            width: 10px; height: 10px; border-radius: 50%;
            background: var(--ok);
            box-shadow: 0 0 18px rgba(34,197,94,0.75);
        }
        .status-pill.fail .dot { background: var(--bad); box-shadow: 0 0 18px rgba(239,68,68,0.8); }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 18px;
            padding: 24px 28px 12px;
        }
        .card {
            background: rgba(15, 23, 42, 0.78);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 18px;
        }
        .card h3 {
            margin: 0 0 12px;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: var(--muted);
        }
        .stat {
            display: flex; justify-content: space-between; align-items: center;
            gap: 12px;
            padding: 10px 0;
            border-top: 1px solid rgba(148,163,184,.12);
        }
        .stat:first-child { border-top: 0; }
        .label { font-weight: 600; }
        .list { padding: 0 28px 28px; }
        table {
            width: 100%;
            border-collapse: collapse;
            background: rgba(15, 23, 42, 0.7);
            border: 1px solid var(--border);
            border-radius: 14px;
            overflow: hidden;
        }
        th, td {
            text-align: left;
            padding: 12px 14px;
            border-bottom: 1px solid rgba(148,163,184,.12);
            vertical-align: top;
        }
        th {
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: var(--muted);
            background: rgba(148,163,184,.04);
        }
        td:nth-child(2) { width: 120px; }
        .ok { color: var(--ok); font-weight: 700; }
        .bad { color: var(--bad); font-weight: 700; }
        .muted { color: var(--muted); }
        .actions {
            padding: 0 28px 28px;
            display: flex; gap: 10px; flex-wrap: wrap;
        }
        .button {
            display: inline-block;
            padding: 12px 18px;
            border-radius: 12px;
            text-decoration: none;
            color: #fff;
            font-weight: 700;
            border: 1px solid rgba(255,255,255,0.08);
        }
        .primary { background: linear-gradient(135deg, #8b5cf6, #6466f1); }
        .secondary { background: rgba(255,255,255,0.04); }
        .warning { background: linear-gradient(135deg, #f59e0b, #ef4444); }
        .footer-note {
            padding: 0 28px 28px;
            color: var(--muted);
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="header">
            <h1>🧪 Test del Sistema · Ventrix</h1>
            <div class="sub">Diagnóstico funcional para validar conexión, sesión, permisos, tablas, tasa, bitácora y notificaciones.</div>
        </div>

        <div class="status-bar">
            <div class="status-pill <?php echo $summaryOk ? '' : 'fail'; ?>">
                <span class="dot"></span>
                <span><?php echo $summaryOk ? 'Sistema funcional y estable' : 'Se detectaron fallas'; ?></span>
            </div>
            <div class="muted">Resumen: <?php echo count($checks); ?> comprobaciones · <?php echo $failures; ?> fallas</div>
        </div>

        <div class="grid">
            <div class="card">
                <h3>Estado general</h3>
                <div class="stat"><span class="label">Conexión</span><span><?php echo renderBadge(isset($conexion) && $conexion instanceof PDO); ?></span></div>
                <div class="stat"><span class="label">Sesión</span><span><?php echo renderBadge(session_status() === PHP_SESSION_ACTIVE); ?></span></div>
                <div class="stat"><span class="label">CSRF</span><span><?php echo renderBadge(!empty($csrf)); ?></span></div>
                <div class="stat"><span class="label">Tasa</span><span><?php echo renderBadge(function_exists('obtenerTasa') && is_numeric($tasa ?? null) && (float)($tasa ?? 0) > 0); ?></span></div>
            </div>

            <div class="card">
                <h3>Base de datos</h3>
                <div class="stat"><span class="label">Tablas requeridas</span><span><?php echo renderBadge($failures === 0); ?></span></div>
                <div class="stat"><span class="label">Bitácora</span><span><?php echo renderBadge(function_exists('registrarBitacora') ? true : false); ?></span></div>
                <div class="stat"><span class="label">Notificaciones</span><span><?php echo renderBadge(function_exists('crearNotificacion') ? true : false); ?></span></div>
                <div class="stat"><span class="label">Permisos</span><span><?php echo renderBadge(function_exists('tienePermiso')); ?></span></div>
            </div>

            <div class="card">
                <h3>Detalle</h3>
                <div class="stat"><span class="label">Usuario</span><span><?php echo htmlspecialchars($_SESSION['uname'] ?? 'Visitante'); ?></span></div>
                <div class="stat"><span class="label">Rol</span><span><?php echo htmlspecialchars($_SESSION['urol'] ?? 'sin sesión'); ?></span></div>
                <div class="stat"><span class="label">BD</span><span><?php echo htmlspecialchars($DB_NAME ?? 'desconocida'); ?></span></div>
                <div class="stat"><span class="label">Host</span><span><?php echo htmlspecialchars($DB_HOST ?? 'desconocido'); ?></span></div>
            </div>
        </div>

        <div class="list">
            <table>
                <thead>
                    <tr>
                        <th>Comprobación</th>
                        <th>Estado</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($checks as $check): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($check['name']); ?></td>
                            <td class="<?php echo $check['ok'] ? 'ok' : 'bad'; ?>"><?php echo $check['ok'] ? 'OK' : 'FALLO'; ?></td>
                            <td class="muted"><?php echo htmlspecialchars($check['detail']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="actions">
            <a class="button primary" href="index.php">Volver al sistema</a>
            <a class="button secondary" href="test.php">Reejecutar pruebas</a>
            <a class="button warning" href="install.php">Instalador</a>
        </div>

        <div class="footer-note">
            Este test está pensado para comprobar la salud general de Ventrix sin afectar los datos del negocio. Si aparece una comprobación con fallo, revisa la base de datos, la sesión o los permisos del usuario actual.
        </div>
    </div>
</body>
</html>
