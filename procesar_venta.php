<?php
/**
 * procesar_venta.php v7.3 — BUG CORREGIDO
 * FIX: Crédito mixto — solo se registra como crédito la parte NO pagada
 * Antes: guardaba $totalBs como monto del crédito aunque el cliente pagara parte en efectivo
 * Ahora: guarda $totalCredito (suma solo de los pagos con método "Crédito")
 */
error_reporting(0); ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';
if (ob_get_length()) ob_clean();

function obtenerColumnasTabla(PDO $conexion, string $tabla): array {
    $tabla = trim($tabla);
    $cacheKey = 'tabla_' . $tabla;
    static $cache = [];
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $cache[$cacheKey] = [];
    try {
        $stmt = $conexion->query("SHOW COLUMNS FROM `{$tabla}`");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cache[$cacheKey][] = strtolower((string) $row['Field']);
        }
    } catch (Throwable $e) {
        $cache[$cacheKey] = [];
    }

    return $cache[$cacheKey];
}

function asegurarColumnaTabla(PDO $conexion, string $tabla, string $columna, string $definicion): void {
    $columnas = obtenerColumnasTabla($conexion, $tabla);
    if (in_array(strtolower($columna), $columnas, true)) {
        return;
    }

    try {
        $conexion->exec("ALTER TABLE `{$tabla}` ADD COLUMN `{$columna}` {$definicion}");
    } catch (Throwable $e) {
        // Ignoramos si la tabla ya no existe o la columna no puede crearse.
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
    exit;
}

if (!verificarAuth(false)) {
    echo json_encode(['success' => false, 'message' => 'Sesión expirada o no autenticado.']);
    exit;
}

validarCSRFRequerido();

$in = file_get_contents('php://input');
$d = json_decode($in, true);

if (!$d || empty($d['productos']) || empty($d['pagos'])) {
    echo json_encode(["success"=>false,"message"=>"Datos inválidos"]);
    exit;
}

$productos = $d['productos'];
$pagosInfo = $d['pagos']; // array de {metodo, monto_bs, referencia, banco, telefono}
$cliente = !empty($d['cliente']) ? trim($d['cliente']) : 'Publico General';
$guardarCliente = !empty($d['guardar_cliente']);
$tasa = floatval($d['tasa'] ?? obtenerTasa());
if ($tasa <= 0) $tasa = 45;

try {
    $uid = intval($_SESSION['uid'] ?? 0);
    $uname = $_SESSION['uname'] ?? 'Sistema';
    $cierre = cierreActivo($uid);
    $cierre_id = $cierre ? intval($cierre['id']) : null;

    // ── 1. INICIAR TRANSACCIÓN PRIMERO (evita race conditions) ──
    $conexion->beginTransaction();

    // ── 2. VALIDAR STOCK (dentro de transacción, con FOR UPDATE) ──
    // FOR UPDATE bloquea las filas hasta el commit/rollback
    // Esto garantiza atomicidad: si dos ventas concurrentes tocan el mismo producto,
    // la segunda espera a que la primera haga commit y ve el stock REAL actualizado
    $stockActual = [];
    $solicitadoPorProducto = [];
    foreach ($productos as $pr) {
        $pid = intval($pr['id'] ?? 0);
        $cant = floatval($pr['cantidad'] ?? 0);
        if ($cant <= 0 || $cant > 1000000) {
            throw new Exception('Cantidad de producto inválida.');
        }
        if (floatval($pr['precio_bs'] ?? 0) < 0) {
            throw new Exception('Precio de producto inválido.');
        }
        if ($pid > 0) {
            $solicitadoPorProducto[$pid] = ($solicitadoPorProducto[$pid] ?? 0) + $cant;
        }
    }
    foreach ($productos as $pr) {
        $pid = intval($pr['id'] ?? 0);
        $cant = floatval($pr['cantidad'] ?? 0);
        if ($pid < 0) continue; // producto manual

        // Verificar si es un producto compuesto
        $q = $conexion->prepare("SELECT nombre, stock, es_compuesto FROM productos WHERE id=:id AND tenant_id=:tenant FOR UPDATE");
        $q->execute([':id'=>$pid, ':tenant'=>tenantActual()]);
        $r = $q->fetch();
        if (!$r) {
            $conexion->rollBack();
            throw new Exception("Producto #{$pid} no existe");
        }

        if (intval($r['es_compuesto']) === 1) {
            // Es un combo, verificar stock de componentes
            $compStmt = $conexion->prepare("SELECT pc.cantidad, p.nombre, p.stock FROM productos_compuestos pc JOIN productos p ON pc.componente_id = p.id WHERE pc.combo_id = :id FOR UPDATE");
            $compStmt->execute([':id' => $pid]);
            foreach ($compStmt->fetchAll() as $comp) {
                if (floatval($comp['stock']) < ($comp['cantidad'] * $cant)) {
                    $conexion->rollBack();
                    throw new Exception("STOCK_CONFLICT|Componente '{$comp['nombre']}' del combo insuficiente.");
                }
            }
        } else if (floatval($r['stock']) < ($solicitadoPorProducto[$pid] ?? $cant)) {
            // Es un producto simple, verificar su propio stock
            $conexion->rollBack();
            throw new Exception("STOCK_CONFLICT|{$r['nombre']}|Pedido: " . ($solicitadoPorProducto[$pid] ?? $cant) . "|Disponible: {$r['stock']}");
        }
        $stockActual[$pid] = ['nombre'=>$r['nombre'], 'stock'=>floatval($r['stock']), 'es_compuesto'=>intval($r['es_compuesto'])];
    }

    // ── 2. CALCULAR TOTALES E IVA ──
    $totalBs = 0;
    $subtotalSinRecargoBs = 0;
    $ivaActivo = !empty($d['iva_activo']);
    $ivaPct = floatval($d['iva_pct'] ?? 16);
    $ivaMonto = 0;
    $subtotalSinIva = 0;
    
    $cfgRec = $conexion->query("SELECT recargo_activo, recargo_pct FROM config LIMIT 1")->fetch();
    foreach ($productos as $pr) {
        $cant = floatval($pr['cantidad']);
        $precioBs = floatval($pr['precio_bs']);
        $totalBs += $precioBs * $cant;
        $sinRecargo = $precioBs;
        if ($cfgRec && intval($cfgRec['recargo_activo']) && floatval($cfgRec['recargo_pct']) > 0) {
            $sinRecargo = $precioBs / (1 + floatval($cfgRec['recargo_pct']) / 100);
        }
        $subtotalSinRecargoBs += $sinRecargo * $cant;
    }

    // Calcular IVA (el precio ya incluye IVA)
    if ($ivaActivo && $ivaPct > 0) {
        $subtotalSinIva = $totalBs / (1 + $ivaPct / 100);
        $ivaMonto = $totalBs - $subtotalSinIva;
    } else {
        $subtotalSinIva = $totalBs;
    }

    // ── 3. VALIDAR PAGOS ──
    $totalPagado = 0;
    $totalCredito = 0; // ⬅️ NUEVO: acumula SOLO el monto del método "Crédito"
    $metodosPago = [];
    foreach ($pagosInfo as $pago) {
        $monto = floatval($pago['monto_bs']);
        if ($monto <= 0) continue;
        $totalPagado += $monto;
        $metodo = trim($pago['metodo']);
        $metodosPago[] = $metodo;

        // ⬅️ NUEVO: detectar y acumular solo el monto de crédito
        $metNormalizado = strtolower(str_replace(['á','é','í','ó','ú'], ['a','e','i','o','u'], $metodo));
        if (strpos($metNormalizado, 'credito') !== false) {
            $totalCredito += $monto;
        }

        // Validar referencia de pago móvil
        if (stripos($metodo, 'movil') !== false || stripos($metodo, 'móvil') !== false) {
            $ref = trim($pago['referencia'] ?? '');
            if (empty($ref)) throw new Exception("Referencia de Pago Móvil obligatoria");
        }
    }

    if ($totalPagado < ($totalBs - 0.01)) {
        throw new Exception("Monto insuficiente: Bs. " . number_format($totalBs, 2) . " | Pagado: Bs. " . number_format($totalPagado, 2));
    }

    // ── 4. VALIDAR CRÉDITO ──
    $esCredito = ($totalCredito > 0); // ⬅️ CAMBIADO: ahora usa $totalCredito en vez de iterar de nuevo
    if ($esCredito && $cliente === 'Publico General') {
        throw new Exception("Crédito requiere nombre real del cliente");
    }
    if ($esCredito) {
        // Verificar límite de crédito
        $qCli = $conexion->prepare("SELECT id, limite_credito_bs FROM clientes WHERE LOWER(nombre)=LOWER(:n) AND tenant_id=:tenant LIMIT 1");
        $qCli->execute([':n'=>$cliente, ':tenant'=>tenantActual()]);
        $cli = $qCli->fetch();
        if ($cli && floatval($cli['limite_credito_bs']) > 0) {
            $qDeuda = $conexion->prepare("SELECT COALESCE(SUM(monto_bs-abonado_bs),0) FROM creditos WHERE LOWER(cliente)=LOWER(:n) AND tenant_id=:tenant AND estado IN('pendiente','parcial')");
            $qDeuda->execute([':n'=>$cliente, ':tenant'=>tenantActual()]);
            $deudaActual = floatval($qDeuda->fetchColumn());
            $limite = floatval($cli['limite_credito_bs']);
            if (($deudaActual + $totalCredito) > $limite) { // ⬅️ CAMBIADO: $totalBs → $totalCredito
                $pinAut = trim($d['pin_autorizacion'] ?? '');
                if (empty($pinAut)) {
                    throw new Exception("LIMITE_EXCEDIDO|Deuda Bs." . number_format($deudaActual, 2) . " + este crédito Bs." . number_format($totalCredito, 2) . " excede límite Bs." . number_format($limite, 2) . ". Requiere PIN admin.");
                }
                // Intento 1: búsqueda directa (método original)
                $qAdm = $conexion->prepare("SELECT id FROM usuarios WHERE pin=:p AND rol='admin' AND activo=1 LIMIT 1");
                $qAdm->execute([':p'=>$pinAut]);
                $adminFound = ($qAdm->fetch() !== false);
                // Intento 2: buscar entre admins con PIN hasheado
                if (!$adminFound) {
                    $allAdmins = $conexion->query("SELECT id, pin FROM usuarios WHERE rol='admin' AND activo=1 AND LENGTH(pin) > 10");
                    while ($adm = $allAdmins->fetch()) {
                        if (password_verify($pinAut, $adm['pin'])) { $adminFound = true; break; }
                    }
                }
                if (!$adminFound) throw new Exception("PIN de administrador inválido");
            }
        }
    }

    // ── 5. INSERTAR VENTA (transacción ya iniciada en paso 1) ──

    // Insertar venta
    $metodoStr = implode(' + ', array_unique($metodosPago));
    $stmtV = $conexion->prepare("INSERT INTO ventas (total_bs, tasa_bcv, cliente, subtotal_sin_recargo_bs, subtotal_sin_iva, iva_pct, iva_monto, cierre_id, usuario_id, tenant_id) VALUES (:tb,:ta,:cl,:sr,:si,:ip,:im,:ci,:ui,:tenant)");
    $stmtV->execute([':tb'=>$totalBs, ':ta'=>$tasa, ':cl'=>$cliente, ':sr'=>$subtotalSinRecargoBs, ':si'=>$subtotalSinIva, ':ip'=>$ivaPct, ':im'=>$ivaMonto, ':ci'=>$cierre_id, ':ui'=>$uid, ':tenant'=>tenantActual()]);
    $ventaId = $conexion->lastInsertId();

    // Insertar pagos individuales (SOPORTE MIXTO)
    $stmtP = $conexion->prepare("INSERT INTO ventas_pagos (venta_id, metodo, monto_bs, referencia, banco, telefono) VALUES (:v,:met,:m,:ref,:bco,:tel)");
    foreach ($pagosInfo as $pago) {
        $monto = floatval($pago['monto_bs']);
        if ($monto <= 0) continue;
        $stmtP->execute([
            ':v'   => $ventaId,
            ':met' => trim($pago['metodo']),
            ':m'   => $monto,
            ':ref' => trim($pago['referencia'] ?? ''),
            ':bco' => trim($pago['banco'] ?? ''),
            ':tel' => trim($pago['telefono'] ?? '')
        ]);
    }

    // Insertar items y descontar stock
    asegurarColumnaTabla($conexion, 'ventas_items', 'nota', 'VARCHAR(255) NULL');
    $stmtI = $conexion->prepare("INSERT INTO ventas_items (venta_id, producto_id, producto_nombre, cantidad, precio_unitario_bs, total_bs, nota) VALUES (:v,:pid,:nm,:cant,:pu,:pt,:nota)");
    $stmtS = $conexion->prepare("UPDATE productos SET stock = stock - :cant WHERE id = :id");

    foreach ($productos as $pr) {
        $pid = intval($pr['id']);
        $cant = floatval($pr['cantidad']);
        $precioBs = floatval($pr['precio_bs']);
        $totalLinea = $precioBs * $cant;
        $nota = trim($pr['nota'] ?? '');

        if ($pid < 0) {
            $nm = !empty($pr['nombre']) ? trim($pr['nombre']) : 'Artículo';
        } else {
            $qP = $conexion->prepare("SELECT nombre FROM productos WHERE id=:id LIMIT 1");
            $qP->execute([':id'=>$pid]);
            $rP = $qP->fetch();
            $nm = $rP ? $rP['nombre'] : 'Producto #'.$pid;

            // Descontar stock
            if (isset($stockActual[$pid]) && intval($stockActual[$pid]['es_compuesto'] ?? 0) === 1) {
                // Descontar componentes del combo
                $compStmt = $conexion->prepare("SELECT componente_id, cantidad FROM productos_compuestos WHERE combo_id = :id");
                $compStmt->execute([':id' => $pid]);
                foreach ($compStmt->fetchAll() as $comp) {
                    $cantADescontar = $comp['cantidad'] * $cant;
                    $conexion->prepare("UPDATE productos SET stock = stock - :cant WHERE id = :cid")->execute([':cant' => $cantADescontar, ':cid' => $comp['componente_id']]);
                }
            } else {
                // Descontar stock del producto simple
                $stmtS->execute([':cant'=>$cant, ':id'=>$pid]);
                $sa = $stockActual[$pid]['stock'] ?? 0;
                registrarKardex($pid, $nm, 'venta', -$cant, $sa, $sa - $cant, $ventaId, 'venta', 'Venta #'.$ventaId);
            }
        }
        $stmtI->execute([
            ':v'   => $ventaId,
            ':pid' => $pid,
            ':nm'  => $nm,
            ':cant'=> $cant,
            ':pu'  => $precioBs,
            ':pt'  => $totalLinea,
            ':nota'=> $nota,
        ]);
    }

    // ⬅️ CORREGIDO: Crédito se guarda SOLO con $totalCredito, no con $totalBs
    if ($esCredito) {
        $montoUsdCredito = 0;
        // Calcular monto en USD del crédito con la tasa del momento
        foreach ($pagosInfo as $pago) {
            $metNorm = strtolower(str_replace(['á','é','í','ó','ú'], ['a','e','i','o','u'], trim($pago['metodo'])));
            if (strpos($metNorm, 'credito') !== false) {
                $montoBsCred = floatval($pago['monto_bs']);
                $montoUsdCredito = $tasa > 0 ? round($montoBsCred / $tasa, 2) : 0;
                break;
            }
        }
        $stmtC = $conexion->prepare("INSERT INTO creditos (venta_id, cliente, monto_bs, monto_usd, tasa_bcv, estado, tenant_id) VALUES (:v,:cl,:mb,:mu,:tasa,'pendiente',:tenant)");
        $stmtC->execute([':v'=>$ventaId, ':cl'=>$cliente, ':mb'=>$totalCredito, ':mu'=>$montoUsdCredito, ':tasa'=>$tasa, ':tenant'=>tenantActual()]);
    }

    // Guardar cliente nuevo
    $clienteGuardado = false;
    if ($guardarCliente && $cliente !== 'Publico General') {
        $qCk = $conexion->prepare("SELECT id FROM clientes WHERE LOWER(nombre)=LOWER(:n) LIMIT 1");
        $qCk->execute([':n'=>$cliente]);
        if ($qCk->rowCount() === 0) {
            $ced = 'CLI-' . strtoupper(substr(md5($cliente . time()), 0, 10));
            $stmtCl = $conexion->prepare("INSERT INTO clientes (cedula, nombre, telefono) VALUES (:c,:n,'')");
            $stmtCl->execute([':c'=>$ced, ':n'=>$cliente]);
            $clienteGuardado = true;
        }
    }

    // Puntos
    $puntosGanados = 0;
    try {
        $cfgP = $conexion->query("SELECT puntos_activo, puntos_por_bs, puntos_valor_bs FROM config LIMIT 1")->fetch();
        if ($cfgP && intval($cfgP['puntos_activo']) === 1 && $cliente !== 'Publico General') {
            $qClP = $conexion->prepare("SELECT id, puntos FROM clientes WHERE LOWER(nombre)=LOWER(:n) LIMIT 1");
            $qClP->execute([':n'=>$cliente]);
            $rcp = $qClP->fetch();
            if ($rcp) {
                $ppb = floatval($cfgP['puntos_por_bs']);
                $puntosGanados = intval(floor($totalBs * $ppb));
                $puntosUsados = intval($d['puntos_usados'] ?? 0);
                $nuevos = intval($rcp['puntos']) + $puntosGanados - $puntosUsados;
                if ($nuevos < 0) $nuevos = 0;
                $conexion->prepare("UPDATE clientes SET puntos=:p WHERE id=:id")->execute([':p'=>$nuevos, ':id'=>$rcp['id']]);
                if ($puntosGanados > 0) {
                    $conexion->prepare("INSERT INTO puntos_historial (cliente_id, venta_id, puntos, tipo, notas) VALUES (:c,:v,:p,'gana',:n)")->execute([':c'=>$rcp['id'], ':v'=>$ventaId, ':p'=>$puntosGanados, ':n'=>"Venta #{$ventaId}"]);
                }
                if ($puntosUsados > 0) {
                    $conexion->prepare("INSERT INTO puntos_historial (cliente_id, venta_id, puntos, tipo, notas) VALUES (:c,:v,:p,'usa',:n)")->execute([':c'=>$rcp['id'], ':v'=>$ventaId, ':p'=>$puntosUsados, ':n'=>"Canje #{$ventaId}"]);
                }
            }
        }
    } catch (Exception $e) {}

    $conexion->commit();

    registrarBitacora('Venta', 'ventas', "Venta #{$ventaId} · Bs." . number_format($totalBs, 2) . " · {$metodoStr} · {$cliente}");

    echo json_encode([
        "success"          => true,
        "id"               => $ventaId,
        "metodo"           => $metodoStr,
        "total_bs"         => round($totalBs, 2),
        "iva_monto"        => round($ivaMonto, 2),
        "subtotal_sin_iva" => round($subtotalSinIva, 2),
        "cliente_guardado" => $clienteGuardado,
        "puntos_ganados"   => $puntosGanados
    ]);

} catch (Exception $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(["success"=>false, "message"=>$e->getMessage()]);
}
