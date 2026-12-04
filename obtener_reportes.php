<?php
/**
 * obtener_reportes.php v5.1
 * Cambios v5.1:
 *   - Filtro por método se aplica ANTES de sumar al resumen.
 *   - Soporte de filtro "Mixto" (ventas con más de un método de pago).
 *   - Normalización de acentos para que "Móvil" haga match con "pagomovil".
 *   - numero_ventas refleja las ventas filtradas.
 *   - La tabla de productos también respeta el filtro por método.
 *   - Mejor manejo de errores (log en vez de silencio).
 */
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
header('Content-Type: application/json; charset=utf-8');

include 'conexion.php';
require_once __DIR__ . '/helpers.php';

if (!verificarAuth(false)) {
    http_response_code(401);
    exit;
}

$fecha  = $_GET['fecha']  ?? date('Y-m-d');
$metodo = trim($_GET['metodo'] ?? '');

/**
 * Quita acentos y pasa a minúsculas (para comparar métodos de pago).
 */
function normalizarMetodo(string $s): string {
    $s = strtolower($s);
    return str_replace(
        ['á','é','í','ó','ú','ü','ñ','à','è','ì','ò','ù'],
        ['a','e','i','o','u','u','n','a','e','i','o','u'],
        $s
    );
}

try {
    $tasa   = obtenerTasa();
    $tenant = tenantActual();

    // ── Ventas del día ────────────────────────────────────────────────
    $qV = $conexion->prepare(
        "SELECT v.* FROM ventas v
         WHERE DATE(v.created_at) = :f AND v.tenant_id = :tenant
         ORDER BY v.id DESC"
    );
    $qV->execute([':f' => $fecha, ':tenant' => $tenant]);
    $ventas = $qV->fetchAll();

    // Normalizar filtro entrante
    $metodoNorm    = $metodo !== '' ? normalizarMetodo($metodo) : '';
    $esFiltroMixto = ($metodoNorm === 'mixto');

    // ── Inicializar resumen ───────────────────────────────────────────
    $res = [
        'total_bs'                  => 0,
        'total_usd'                 => 0,
        'efectivo_bs'               => 0,
        'tarjeta_bs'                => 0,
        'pm_bs'                     => 0,
        'credito_bs'                => 0,
        'subtotal_sin_recargo_bs'   => 0,
        'numero_ventas'             => 0,
    ];

    $pagosList          = [];
    $ventasFiltradasIds = [];   // para filtrar la tabla de productos

    // ── Recorrer ventas ───────────────────────────────────────────────
    foreach ($ventas as $v) {

        // 1) Obtener los pagos de la venta (SIN sumar todavía)
        $qP = $conexion->prepare(
            "SELECT metodo, monto_bs, referencia
             FROM ventas_pagos WHERE venta_id = :v"
        );
        $qP->execute([':v' => $v['id']]);
        $pagosVenta = $qP->fetchAll();

        $metodosVenta = [];
        $refPm        = '';
        foreach ($pagosVenta as $pv) {
            $metodosVenta[] = $pv['metodo'];
            $mNorm = normalizarMetodo($pv['metodo']);
            if (strpos($mNorm, 'movil') !== false) {
                $refPm = $pv['referencia'] ?? '';
            }
        }

        // 2) Aplicar filtro ANTES de sumar al resumen
        if ($metodoNorm !== '') {
            if ($esFiltroMixto) {
                // "Mixto" = venta con más de un método de pago
                if (count($metodosVenta) < 2) {
                    continue;
                }
            } else {
                $coincide = false;
                foreach ($metodosVenta as $m) {
                    if (strpos(normalizarMetodo($m), $metodoNorm) !== false) {
                        $coincide = true;
                        break;
                    }
                }
                if (!$coincide) {
                    continue;
                }
            }
        }

        // 3) La venta pasa el filtro: acumular al resumen
        $tbs = floatval($v['total_bs']);
        $res['total_bs']                += $tbs;
        $res['subtotal_sin_recargo_bs'] += floatval($v['subtotal_sin_recargo_bs'] ?? 0);

        foreach ($pagosVenta as $pv) {
            $m   = floatval($pv['monto_bs']);
            $met = normalizarMetodo($pv['metodo']);

            if (strpos($met, 'efectivo') !== false) {
                $res['efectivo_bs'] += $m;
            } elseif (strpos($met, 'tarjeta') !== false) {
                $res['tarjeta_bs'] += $m;
            } elseif (strpos($met, 'movil') !== false) {
                $res['pm_bs'] += $m;
            } elseif (strpos($met, 'credito') !== false || strpos($met, 'fiado') !== false) {
                $res['credito_bs'] += $m;
            }
        }

        $ventasFiltradasIds[] = intval($v['id']);

        // 4) Registrar la venta para la tabla de transacciones
        $pagosList[] = [
            'id'              => $v['id'],
            'fecha'           => date('H:i', strtotime($v['created_at'])),
            'cliente'         => $v['cliente'],
            'metodo'          => implode(' + ', $metodosVenta),
            'total_bs'        => $tbs,
            'total_usd'       => $tasa > 0 ? $tbs / $tasa : $tbs,
            'tasa'            => floatval($v['tasa_bcv']),
            'referencia'      => $refPm,
            'metodos_detalle' => $metodosVenta,
        ];
    }

    $res['numero_ventas'] = count($pagosList);
    $res['total_usd']     = $tasa > 0 ? $res['total_bs'] / $tasa : $res['total_bs'];

    // ── Productos vendidos (respetando el filtro) ─────────────────────
    $sqlProd = "SELECT vi.producto_id,
                       vi.producto_nombre,
                       SUM(vi.cantidad) AS cantidad,
                       SUM(vi.total_bs) AS total_bs,
                       COALESCE(p.stock, 0) AS stock_actual
                FROM ventas_items vi
                INNER JOIN ventas v ON vi.venta_id = v.id
                LEFT JOIN productos p ON vi.producto_id = p.id AND p.tenant_id = :tenant_p
                WHERE DATE(v.created_at) = :f AND v.tenant_id = :tenant_v";

    $paramsProd = [':f' => $fecha, ':tenant_p' => $tenant, ':tenant_v' => $tenant];

    if ($metodoNorm !== '') {
        if (!empty($ventasFiltradasIds)) {
            // Solo sumar items de las ventas que pasaron el filtro
            $placeholders = [];
            foreach ($ventasFiltradasIds as $i => $vid) {
                $key = ":vid{$i}";
                $placeholders[] = $key;
                $paramsProd[$key] = $vid;
            }
            $sqlProd .= " AND v.id IN (" . implode(',', $placeholders) . ")";
        } else {
            // Filtro activo pero no hubo ventas → resultado vacío
            $sqlProd .= " AND 1=0";
        }
    }

    $sqlProd .= " GROUP BY vi.producto_id, vi.producto_nombre, p.stock
                  ORDER BY cantidad DESC";

    $qProd = $conexion->prepare($sqlProd);
    $qProd->execute($paramsProd);
    $productos = $qProd->fetchAll();

    // ── Compras del día ───────────────────────────────────────────────
    $qC = $conexion->prepare(
        "SELECT COALESCE(SUM(total_bs), 0) FROM compras
         WHERE DATE(created_at) = :f AND tenant_id = :tenant"
    );
    $qC->execute([':f' => $fecha, ':tenant' => $tenant]);
    $comprasBs = floatval($qC->fetchColumn());

    // ── Mermas del día ────────────────────────────────────────────────
    $qM = $conexion->prepare(
        "SELECT COALESCE(SUM(perdida_bs), 0) FROM mermas
         WHERE DATE(created_at) = :f AND tenant_id = :tenant"
    );
    $qM->execute([':f' => $fecha, ':tenant' => $tenant]);
    $mermasBs = floatval($qM->fetchColumn());

    // ── Costo de mercancía vendida (CMV) ──────────────────────────────
    $qCMV = $conexion->prepare(
        "SELECT COALESCE(SUM(vi.cantidad * COALESCE(p.costo_bs, 0)), 0)
         FROM ventas_items vi
         INNER JOIN ventas v ON vi.venta_id = v.id
         LEFT JOIN productos p ON vi.producto_id = p.id AND p.tenant_id = :tenant_p
         WHERE DATE(v.created_at) = :f AND v.tenant_id = :tenant_v
           AND vi.producto_id > 0"
    );
    $qCMV->execute([':f' => $fecha, ':tenant_p' => $tenant, ':tenant_v' => $tenant]);
    $cmvBs = floatval($qCMV->fetchColumn());

    // ── Ganancia bruta y neta ─────────────────────────────────────────
    $gananciaBrutaBs = $res['total_bs'] - $cmvBs;
    $gananciaNetaBs  = $res['subtotal_sin_recargo_bs'] - $cmvBs - $mermasBs;

    // ── Créditos pendientes globales ──────────────────────────────────
    $qCreditos = $conexion->prepare(
        "SELECT COALESCE(SUM(monto_bs - abonado_bs), 0) FROM creditos
         WHERE tenant_id = :tenant AND estado IN ('pendiente','parcial')"
    );
    $qCreditos->execute([':tenant' => $tenant]);
    $creditosPendientesBs = floatval($qCreditos->fetchColumn());

    $res['compras_bs']              = $comprasBs;
    $res['mermas_bs']               = $mermasBs;
    $res['cmv_bs']                  = $cmvBs;
    $res['ganancia_bruta_bs']       = $gananciaBrutaBs;
    $res['ganancia_neta_bs']        = $gananciaNetaBs;
    $res['creditos_pendientes_bs']  = $creditosPendientesBs;
    $res['creditos_pendientes_usd'] = $tasa > 0 ? $creditosPendientesBs / $tasa : 0;

    echo json_encode([
        'success'         => true,
        'resumen'         => $res,
        'pagos'           => $pagosList,
        'productos'       => $productos,
        'tasa'            => $tasa,
        'filtro_aplicado' => $metodo !== '' ? $metodo : null,
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log('[obtener_reportes] ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}