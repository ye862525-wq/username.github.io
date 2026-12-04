<?php
/**
 * Ventrix v7.3 — Conexión a Base de Datos + Funciones Globales (Optimizado)
 */

// Configuración de zona horaria y reporte de errores
date_default_timezone_set('America/Caracas');
error_reporting(E_ALL);
ini_set('display_errors', 0); // En producción no exponemos errores en pantalla
ini_set('log_errors', 1);

// Cabeceras defensivas para todas las respuestas de la aplicación.
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header(
        "Content-Security-Policy: " .
        "default-src 'self'; " .
        "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; " .
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
        "font-src 'self' data: https://fonts.gstatic.com; " .
        "img-src 'self' data: https:; " .
        "connect-src 'self'"
    );
}

// Manejo seguro de Sesiones
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'gc_maxlifetime' => 28800,
        'use_strict_mode' => true
    ]);
}

// ===== CONFIGURACIÓN DE BASE DE DATOS =====
$dbHost = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? null);
$dbName = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? null);
$dbUser = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? null);
$dbPass = getenv('DB_PASS') ?: ($_ENV['DB_PASS'] ?? '');

$DB_HOST = 'sql111.infinityfree';
$DB_NAME = 'if0_42400894_negocio';
$DB_USER = 'if0_42400894';
$DB_PASS = 'u3hGyi969uQ';

// ===== CONEXIÓN PDO =====
try {
    $conexion = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ]);
} catch (PDOException $e) {
    $showHost = htmlspecialchars($DB_HOST);
    $showName = htmlspecialchars($DB_NAME);
    $showErr  = htmlspecialchars($e->getMessage());
    $isDbMissing = ($e->getCode() == 1049);
    
    $installLink = $isDbMissing
        ? '<a href="install.php" style="display:inline-block;margin-top:16px;padding:14px 32px;background:#e94560;color:#fff;font-weight:bold;border-radius:8px;text-decoration:none;font-size:16px">⚡ Ejecutar Instalador</a>'
        : '<p style="color:#f39c12;font-size:13px">⚠️ Verifica que MySQL esté iniciado en el Panel de Control</p>';
    
    header("Content-Type: text/html; charset=utf-8", true, 200);
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>Error BD · Ventrix</title>
    <style>body{font-family:system-ui,sans-serif;background:#1a1a2e;color:#e0e0e0;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px}
    .box{background:#16213e;border:2px solid #e94560;border-radius:16px;padding:32px;max-width:520px;width:100%;text-align:center}
    h2{color:#e94560;margin:0 0 8px;font-size:22px}h3{color:#ccc;font-weight:400;margin:0 0 16px;font-size:15px}
    code{display:block;background:rgba(0,0,0,.3);padding:10px 14px;border-radius:6px;font-size:12px;color:#e74c3c;margin:10px 0;word-break:break-all}
    .tip{color:#888;font-size:12px;margin-top:10px}</style></head><body><div class="box">
    <h2>🔴 Error de Conexión</h2><h3>No se pudo conectar a la base de datos</h3>
    <code>' . $showErr . '</code>
    <p style="font-size:13px;color:#888">Host: <b>' . $showHost . '</b> | BD: <b>' . $showName . '</b></p>
    ' . $installLink . '
    <p class="tip">📌 XAMPP: Verifica que Apache y MySQL estén corriendo</p>
    </div></body></html>';
    exit;
}

// === SESSION TIMEOUT (v7.3) ===
$session_timeout = 28800; // 8 horas default
try {
    $cfgTimeout = $conexion->query("SELECT sesion_timeout FROM config WHERE id=1")->fetch();
    if ($cfgTimeout && intval($cfgTimeout['sesion_timeout'] ?? 0) > 0) {
        $session_timeout = intval($cfgTimeout['sesion_timeout']);
    }
} catch (Exception $e) {}

if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $session_timeout)) {
    session_unset();
    session_destroy();
    if (!in_array(basename($_SERVER['SCRIPT_NAME']), ['index.php', 'install.php', 'activar.php'])) {
        header('Location: index.php?timeout=1');
        exit;
    }
}
$_SESSION['last_activity'] = time();

// Compatibilidad PHP 8.x
$_POST += ['accion' => null];
$_GET  += ['accion' => null];

if (!function_exists('tenantActual')) {
    function tenantActual(): int {
        return max(1, (int) ($_SESSION['tenant_id'] ?? 1));
    }
}

// ===== FUNCIONES GLOBALES =====

/** Generar o recuperar token CSRF */
function obtenerCSRFToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Validar token CSRF */
if (!function_exists('validarCSRFToken')) {
    function validarCSRFToken(?string $token): bool {
        return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
}

/** Obtener tasa BCV desde config (caché 60 segundos) */
function obtenerTasa(): float {
    $cf=__DIR__.'/.cache_tasa_bcv';
    if(file_exists($cf)){$x=json_decode(file_get_contents($cf),true);if($x&&$x['ts']+60>time())return floatval($x['tasa']);}
    global $conexion;
    try{$r=$conexion->query("SELECT tasa_bcv FROM config LIMIT 1")->fetch();$t=floatval($r['tasa_bcv']??0);$t=$t>0?$t:45.00;file_put_contents($cf,json_encode(['tasa'=>$t,'ts'=>time()]),LOCK_EX);return $t;}catch(Exception $e){if(file_exists($cf)){$x=json_decode(file_get_contents($cf),true);if($x&&floatval($x['tasa'])>0)return floatval($x['tasa']);}return 45.00;}
}

/** Invalidar caché de tasa (llamar después de actualizar tasa_bcv en config) */
function invalidarCacheTasa(): void {
    $cf=__DIR__.'/.cache_tasa_bcv';
    if(file_exists($cf)) unlink($cf);
}

/** Obtener stock mínimo crítico */
function obtenerStockCritico(): int {
    global $conexion;
    try {
        $r = $conexion->query("SELECT stock_min FROM config LIMIT 1")->fetch();
        return intval($r['stock_min'] ?? 5);
    } catch (Exception $e) { 
        return 5; 
    }
}

/** Registrar acción en bitácora */
function registrarBitacora(string $accion, string $modulo, string $descripcion = ''): bool {
    global $conexion;
    if (!$conexion) return false;
    try {
        $usuario = $_SESSION['uname'] ?? $_SESSION['usuario_nombre'] ?? 'Sistema';
        $stmt = $conexion->prepare("INSERT INTO bitacora (usuario, modulo, accion, descripcion) VALUES (:u, :m, :a, :d)");
        return $stmt->execute([':u' => $usuario, ':m' => $modulo, ':a' => $accion, ':d' => $descripcion]);
    } catch (Exception $e) { 
        return false; 
    }
}

/** Registrar cambio de precio en historial (v7.3) */
function registrarHistorialPrecios(int $pid, float $precioAntBs, float $precioNuevoBs, float $precioAntUsd, float $precioNuevoUsd, float $costoAntBs, float $costoNuevoBs): bool {
    global $conexion;
    try {
        $u = $_SESSION['uname'] ?? 'Sistema';
        $uid = intval($_SESSION['uid'] ?? 0);
        $stmt = $conexion->prepare("INSERT INTO historial_precios (producto_id, precio_anterior_bs, precio_nuevo_bs, precio_anterior_usd, precio_nuevo_usd, costo_anterior_bs, costo_nuevo_bs, usuario_id, usuario_nombre) VALUES (:pid, :pab, :pnb, :pau, :pnu, :cab, :cnb, :uid, :un)");
        return $stmt->execute([':pid'=>$pid, ':pab'=>$precioAntBs, ':pnb'=>$precioNuevoBs, ':pau'=>$precioAntUsd, ':pnu'=>$precioNuevoUsd, ':cab'=>$costoAntBs, ':cnb'=>$costoNuevoBs, ':uid'=>$uid, ':un'=>$u]);
    } catch (Exception $e) { return false; }
}

/** Generar notificación (v7.3) */
function crearNotificacion(string $tipo, string $titulo, string $mensaje, ?int $usuario_id = null, string $entidad_tipo = '', int $entidad_id = 0): bool {
    global $conexion;
    try {
        $stmt = $conexion->prepare("INSERT INTO notificaciones (usuario_id, tipo, titulo, mensaje, entidad_tipo, entidad_id) VALUES (:uid, :tp, :ti, :ms, :et, :ei)");
        return $stmt->execute([':uid'=>$usuario_id, ':tp'=>$tipo, ':ti'=>$titulo, ':ms'=>$mensaje, ':et'=>$entidad_tipo, ':ei'=>$entidad_id]);
    } catch (Exception $e) { return false; }
}

/** Registrar movimiento de kárdex */
function registrarKardex(int $pid, string $pnombre, string $tipo, float $cantidad, float $stockAntes, float $stockDespues, ?int $refId = null, string $refTipo = '', string $motivo = ''): bool {
    global $conexion;
    try {
        $u = $_SESSION['uname'] ?? 'Sistema';
        $stmt = $conexion->prepare("INSERT INTO kardex (producto_id, producto_nombre, tipo, cantidad, stock_antes, stock_despues, referencia_id, referencia_tipo, usuario, motivo) VALUES (:pid, :pn, :tp, :ct, :sa, :sd, :ri, :rt, :us, :mo)");
        return $stmt->execute([
            ':pid' => $pid, ':pn' => $pnombre, ':tp' => $tipo, ':ct' => $cantidad,
            ':sa' => $stockAntes, ':sd' => $stockDespues, ':ri' => $refId,
            ':rt' => $refTipo, ':us' => $u, ':mo' => $motivo
        ]);
    } catch (Exception $e) { 
        return false; 
    }
}

/** Obtener cierre de caja activo */
function cierreActivo(?int $uid = null): ?array {
    global $conexion;
    try {
        if ($uid === null) { 
            $uid = intval($_SESSION['uid'] ?? 0); 
        }
        $q = $conexion->prepare("SELECT * FROM cierres_caja WHERE usuario_id = :u AND estado = 'abierto' ORDER BY id DESC LIMIT 1");
        $q->execute([':u' => $uid]);
        $r = $q->fetch();
        return $r ?: null;
    } catch (Exception $e) { 
        return null; 
    }
}

/** Sanitizar texto para HTML */
function sanitize($s): string {
    return htmlspecialchars(trim((string)$s), ENT_QUOTES, 'UTF-8');
}

/** Precio de venta efectivo (Bs), considerando anclaje USD */
function precioVentaEfectivo(array $prod, ?float $tasa = null): float {
    if ($tasa === null) $tasa = obtenerTasa();
    $pUsd = floatval($prod['precio_usd'] ?? 0);
    if ($pUsd > 0) return $pUsd * $tasa;
    return floatval($prod['precio_bs'] ?? 0);
}

/** Costo efectivo (Bs), considerando anclaje USD */
function costoEfectivo(array $prod, ?float $tasa = null): float {
    if ($tasa === null) $tasa = obtenerTasa();
    $cUsd = floatval($prod['costo_usd'] ?? 0);
    if ($cUsd > 0) return $cUsd * $tasa;
    return floatval($prod['costo_bs'] ?? 0);
}

/** Precio mayor efectivo (Bs) */
function precioMayorEfectivo(array $prod, ?float $tasa = null): float {
    if ($tasa === null) $tasa = obtenerTasa();
    $pmUsd = floatval($prod['precio_mayor_usd'] ?? 0);
    if ($pmUsd > 0) return $pmUsd * $tasa;
    return floatval($prod['precio_mayor_bs'] ?? 0);
}

/** Convertir Bs a USD */
function bsToUsd(float $bs, ?float $tasa = null): float {
    if ($tasa === null) $tasa = obtenerTasa();
    return $tasa > 0 ? $bs / $tasa : $bs;
}

/** Convertir USD a Bs */
function usdToBs(float $usd, ?float $tasa = null): float {
    if ($tasa === null) $tasa = obtenerTasa();
    return $usd * $tasa;
}

/** Preparar y ejecutar — retorna el statement preparado */
function db(string $sql, array $params = []): PDOStatement {
    global $conexion;
    $stmt = $conexion->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/** Verificar si las tablas requeridas existen */
function verificarTablasRequeridas(array $tablasRequeridas): void {
    global $conexion;
    
    if (!empty($_SESSION['tablas_verificadas'])) {
        return;
    }

    $faltantes = [];
    try {
        $existentes = $conexion->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tablasRequeridas as $t) {
            if (!in_array($t, $existentes)) $faltantes[] = $t;
        }
    } catch (Exception $e) {
        $faltantes = $tablasRequeridas;
    }
    
    if (!empty($faltantes)) {
        header("Content-Type: text/html; charset=utf-8", true, 200);
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>Tablas Faltantes · Ventrix</title>
        <style>body{font-family:system-ui,sans-serif;background:#1a1a2e;color:#e0e0e0;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px}
        .box{background:#16213e;border:2px solid #f39c12;border-radius:16px;padding:32px;max-width:550px;width:100%;text-align:center}
        h2{color:#f39c12;margin:0 0 8px}h3{color:#ccc;font-weight:400;font-size:14px;margin:8px 0}
        .missing{color:#e74c3c;font-family:monospace;font-size:12px;background:rgba(0,0,0,.3);padding:8px;border-radius:6px;margin:10px 0;line-height:1.8}
        .btn{display:inline-block;margin-top:16px;padding:14px 32px;background:#e94560;color:#fff;font-weight:bold;border-radius:8px;text-decoration:none;font-size:16px}
        </style></head><body><div class="box"><h2>⚠️ Faltan tablas en la base de datos</h2>
        <h3>Tablas requeridas que no existen (' . count($faltantes) . '):</h3>
        <div class="missing">' . implode('<br>', array_map('htmlspecialchars', $faltantes)) . '</div>
        <p style="color:#888;font-size:12px">Esto pasa porque la BD se creó con una versión anterior de Ventrix.</p>
        <a href="install.php" class="btn">⚡ Ejecutar Instalador</a>
        <p style="color:#888;font-size:11px;margin-top:12px">El instalador agrega las tablas sin borrar tus datos existentes.</p>
        </div></body></html>';
        exit;
    }
    
    $_SESSION['tablas_verificadas'] = true;
}

// ===== SISTEMA DE CONTROL DE ACCESO (ACL / PERMISOS GRANULARES) =====

if (!function_exists('tienePermiso')) {
    function tienePermiso(string $modulo, string $accion = 'ver'): bool {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }

        $uid = intval($_SESSION['uid'] ?? 0);
        $urol = strtolower(trim($_SESSION['urol'] ?? ''));

        if ($urol === 'admin') {
            return true;
        }

        if ($uid <= 0) {
            return false;
        }

        try {
            $q = db("SELECT permisos_json FROM usuarios WHERE id = :id LIMIT 1", [':id' => $uid]);
            $row = $q->fetch();

            if (!$row || empty($row['permisos_json'])) {
                return false;
            }

            $permisosMap = json_decode($row['permisos_json'], true) ?? [];
            $accionesPermitidas = explode(',', $permisosMap[$modulo] ?? '');

            return in_array($accion, $accionesPermitidas, true);
        } catch (Exception $e) {
            return false;
        }
    }
}

if (!function_exists('requerirPermiso')) {
    function requerirPermiso(string $modulo, string $accion = 'ver'): void {
        if (!tienePermiso($modulo, $accion)) {
            $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') 
                      || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);

            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false, 
                    'message' => "🚫 Acceso denegado. No tienes permisos para {$accion} en {$modulo}."
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            header("Content-Type: text/html; charset=utf-8", true, 200);
            echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Acceso Restringido · Ventrix</title>
            <style>
                body{font-family:system-ui,sans-serif;background:#1a1a2e;color:#e0e0e0;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px}
                .box{background:#16213e;border:2px solid #e94560;border-radius:16px;padding:32px;max-width:480px;width:100%;text-align:center;box-shadow:0 10px 25px rgba(0,0,0,0.3)}
                h2{color:#e94560;margin:0 0 10px;font-size:24px}
                p{color:#cbd5e1;font-size:14px;line-height:1.5;margin-bottom:20px}
                .btn{display:inline-block;padding:12px 24px;background:#2563eb;color:#fff;font-weight:bold;border-radius:8px;text-decoration:none;font-size:14px;transition:background .2s}
                .btn:hover{background:#1d4ed8}
            </style></head><body><div class="box">
            <h2>🚫 Acceso Restringido</h2>
            <p>Tu usuario no cuenta con el permiso suficiente (<b>' . htmlspecialchars($accion) . '</b>) para acceder al módulo de <b>' . htmlspecialchars($modulo) . '</b>.</p>
            <a href="index.php" class="btn">← Volver al Panel Principal</a>
            </div></body></html>';
            exit;
        }
    }
}
// ===== VERIFICACIÓN DE SUSCRIPCIÓN (Sistema de Pago Mensual) =====
// Solo se ejecuta si el usuario ya inició sesión y no está en páginas públicas
$archivo_actual = basename($_SERVER['SCRIPT_NAME'] ?? '');
$paginas_publicas = ['install.php', 'admin-setup.php', 'tools/migrate_72.php', 'tools/migrate_iva.php'];

if (!in_array($archivo_actual, $paginas_publicas)) {
    // Sistema de licencia ha sido removido en v7.4 (optimizado)
}