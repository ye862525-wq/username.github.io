<?php
/**
 * Ventrix v7.4 — Obtener Ajustes (con normalización de nombres IVA)
 */
header("Content-Type: application/json; charset=utf-8");
include "conexion.php";
require_once __DIR__ . '/helpers.php';
if (!verificarAuth(false)) { http_response_code(401); exit; }

$accion = $_GET['accion'] ?? '';

if ($accion === 'exportar_config') {
    $r = $conexion->query("SELECT * FROM config LIMIT 1")->fetch();
    // Normalizar nombres para consistencia
    $r['cobrar_iva'] = $r['cobrar_iva'] ?? $r['iva_activo'] ?? 0;
    $r['impuesto_iva'] = $r['impuesto_iva'] ?? $r['iva_pct'] ?? 16;
    $r['impuesto_igtf'] = $r['impuesto_igtf'] ?? $r['igtf_pct'] ?? 3;
    $r['recargo_activo'] = $r['recargo_activo'] ?? 0;
    $r['recargo_pct'] = $r['recargo_pct'] ?? 0;
    $r['stock_critico'] = $r['stock_critico'] ?? $r['stock_min'] ?? 5;
    $r['tasa_cambio'] = $r['tasa_cambio'] ?? $r['tasa_bcv'] ?? 45;
    $r['moneda_defecto'] = $r['moneda_defecto'] ?? 'VES';
    $r['nombre_negocio'] = $r['nombre_negocio'] ?? 'Mi Negocio';
    $r['rif_negocio'] = $r['rif_negocio'] ?? $r['rif'] ?? '';
    $r['telefono_negocio'] = $r['telefono_negocio'] ?? $r['telefono'] ?? '';
    $r['pago_movil_banco'] = $r['pago_movil_banco'] ?? '';
    $r['pago_movil_cedula'] = $r['pago_movil_cedula'] ?? '';
    $r['pago_movil_telefono'] = $r['pago_movil_telefono'] ?? '';
    $r['pie_factura'] = $r['pie_factura'] ?? '';
    $r['mensaje_whatsapp'] = $r['mensaje_whatsapp'] ?? $r['msg_whatsapp'] ?? '';
    $r['color_fondo'] = $r['color_fondo'] ?? '#1a1a2e';
    $r['color_texto'] = $r['color_texto'] ?? '#e0e0e0';
    $r['imagen_fondo'] = $r['imagen_fondo'] ?? '';
    $r['puntos_activo'] = $r['puntos_activo'] ?? 0;
    $r['puntos_por_dolar'] = $r['puntos_por_dolar'] ?? $r['puntos_por_bs'] ?? 1;
    $r['puntos_valor_bs'] = $r['puntos_valor_bs'] ?? 1;
    $r['tema_impresora'] = $r['tema_impresora'] ?? '80mm';
    
    echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

$r = $conexion->query("SELECT * FROM config LIMIT 1")->fetch();

// Normalizar nombres de campos para que coincidan con lo que espera el frontend
$r['cobrar_iva'] = $r['cobrar_iva'] ?? $r['iva_activo'] ?? 0;
$r['impuesto_iva'] = $r['impuesto_iva'] ?? $r['iva_pct'] ?? 16;
$r['impuesto_igtf'] = $r['impuesto_igtf'] ?? $r['igtf_pct'] ?? 3;
$r['recargo_activo'] = $r['recargo_activo'] ?? 0;
$r['recargo_pct'] = $r['recargo_pct'] ?? 0;
$r['stock_critico'] = $r['stock_critico'] ?? $r['stock_min'] ?? 5;
$r['tasa_cambio'] = $r['tasa_cambio'] ?? $r['tasa_bcv'] ?? 45;
$r['moneda_defecto'] = $r['moneda_defecto'] ?? 'VES';
$r['nombre_negocio'] = $r['nombre_negocio'] ?? 'Mi Negocio';
$r['rif_negocio'] = $r['rif_negocio'] ?? $r['rif'] ?? '';
$r['telefono_negocio'] = $r['telefono_negocio'] ?? $r['telefono'] ?? '';
$r['pago_movil_banco'] = $r['pago_movil_banco'] ?? '';
$r['pago_movil_cedula'] = $r['pago_movil_cedula'] ?? '';
$r['pago_movil_telefono'] = $r['pago_movil_telefono'] ?? '';
$r['pie_factura'] = $r['pie_factura'] ?? '';
$r['mensaje_whatsapp'] = $r['mensaje_whatsapp'] ?? $r['msg_whatsapp'] ?? '';
$r['color_fondo'] = $r['color_fondo'] ?? '#1a1a2e';
$r['color_texto'] = $r['color_texto'] ?? '#e0e0e0';
$r['imagen_fondo'] = $r['imagen_fondo'] ?? '';
$r['puntos_activo'] = $r['puntos_activo'] ?? 0;
$r['puntos_por_dolar'] = $r['puntos_por_dolar'] ?? $r['puntos_por_bs'] ?? 1;
$r['puntos_valor_bs'] = $r['puntos_valor_bs'] ?? 1;
$r['tema_impresora'] = $r['tema_impresora'] ?? '80mm';

echo json_encode(["success" => true, "ajustes" => $r], JSON_UNESCAPED_UNICODE);
