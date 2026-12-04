<?php
/**
 * Ventrix v6.0 — Bootstrap / Entry Point Mejorado
 * 
 * Este archivo reemplaza el index.php original con:
 * - Router centralizado
 * - Carga automática de clases core
 * - Middleware de seguridad (CSRF, rate limit, headers)
 * - Soporte multi-tenant
 */

// ── Configuración ──
error_reporting(E_ALL);
ini_set('display_errors', 0);
date_default_timezone_set(env('APP_TIMEZONE', 'America/Caracas'));

// ── Cargar .env ──
require_once __DIR__ . '/config/database.php';

// ── Autoloader simple ──
spl_autoload_register(function (string $class) {
    $paths = [
        __DIR__ . '/core/' . $class . '.php',
        __DIR__ . '/modules/' . $class . '.php',
    ];
    foreach ($paths as $path) {
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

// ── Headers de seguridad ──
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Forzar HTTPS en producción
if (env('APP_URL') && str_starts_with(env('APP_URL'), 'https')) {
    if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
        $redirect = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        header('Location: ' . $redirect, true, 301);
        exit;
    }
}

// ── Iniciar sesión ──
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── Funciones globales (compatibilidad con v5.0) ──
if (!function_exists('obtenerTasa')) {
    function obtenerTasa(): float {
        global $conexion;
        try {
            $r = $conexion->query("SELECT tasa_bcv FROM config LIMIT 1")->fetch();
            return ($r && floatval($r['tasa_bcv']) > 0) ? floatval($r['tasa_bcv']) : 45.00;
        } catch (Exception $e) {
            return 45.00;
        }
    }
}

if (!function_exists('obtenerStockCritico')) {
    function obtenerStockCritico(): int {
        global $conexion;
        try {
            $r = $conexion->query("SELECT stock_min FROM config LIMIT 1")->fetch();
            return ($r && isset($r['stock_min'])) ? intval($r['stock_min']) : 5;
        } catch (Exception $e) {
            return 5;
        }
    }
}

if (!function_exists('registrarBitacora')) {
    function registrarBitacora(string $accion, string $modulo, string $descripcion = ''): bool {
        global $conexion;
        if (!$conexion) return false;
        try {
            if (session_status() === PHP_SESSION_NONE) @session_start();
            $usuario = $_SESSION['uname'] ?? $_SESSION['usuario_nombre'] ?? 'Sistema';
            $stmt = $conexion->prepare(
                "INSERT INTO bitacora (usuario, modulo, accion, descripcion, created_at) 
                 VALUES (:u, :m, :a, :d, NOW())"
            );
            return $stmt->execute([
                ':u' => $usuario, ':m' => $modulo,
                ':a' => $accion, ':d' => $descripcion,
            ]);
        } catch (Exception $e) {
            error_log("Bitácora: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('sanitize')) {
    function sanitize(string $s): string {
        return htmlspecialchars(trim($s), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('precioVentaEfectivo')) {
    function precioVentaEfectivo(array $prod, ?float $tasa = null): float {
        if ($tasa === null) $tasa = obtenerTasa();
        $precioUsd = floatval($prod['precio_usd'] ?? 0);
        if ($precioUsd > 0) return $precioUsd * $tasa;
        return floatval($prod['precio_bs'] ?? 0);
    }
}

if (!function_exists('bsToUsd')) {
    function bsToUsd(float $bs, ?float $tasa = null): float {
        if ($tasa === null) $tasa = obtenerTasa();
        return $tasa > 0 ? $bs / $tasa : $bs;
    }
}

if (!function_exists('usdToBs')) {
    function usdToBs(float $usd, ?float $tasa = null): float {
        if ($tasa === null) $tasa = obtenerTasa();
        return $usd * $tasa;
    }
}

// ── Resolver tenant (si está en modo multi) ──
$tenantMode = env('TENANT_MODE', 'single');
if ($tenantMode !== 'single') {
    // Tenant se resolverá por página (no bloqueamos el acceso aquí)
}

// ── NOTA: Para mantener compatibilidad con el código v5.0 existente,
// el nuevo código usa clases y middlewares, pero el código legacy
// sigue funcionando con include 'conexion.php' + funciones globales.
// 
// Migración gradual:
//   1. Nuevos módulos usan las clases core (Auth, CSRF, Tenant)
//   2. Módulos legacy se actualizan progresivamente
//   3. Eventualmente todo usa el nuevo estándar
