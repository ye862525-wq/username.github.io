<?php
/**
 * Ventrix — Editar / Eliminar Producto
 * Seguridad, validación y consistencia con el flujo de ventas/inventario.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (!verificarAuth(true)) {
    exit;
}

validarCSRFRequerido();

function normalizarFloat(mixed $valor, float $predeterminado = 0.0): float {
    if (is_numeric($valor)) {
        return round((float) $valor, 2);
    }
    return $predeterminado;
}

function procesarImagenProducto(array $archivo): ?string {
    if (empty($archivo['tmp_name']) || !is_uploaded_file($archivo['tmp_name'])) {
        return null;
    }

    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }

    $extension = strtolower(pathinfo($archivo['name'] ?? '', PATHINFO_EXTENSION));
    $permitidas = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($extension, $permitidas, true)) {
        return null;
    }

    if (($archivo['size'] ?? 0) > 2 * 1024 * 1024) {
        return null;
    }

    $directorio = __DIR__ . '/uploads/';
    if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
        return null;
    }

    $nombreArchivo = 'prod_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
    $rutaDestino = $directorio . $nombreArchivo;

    if (move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
        return 'uploads/' . $nombreArchivo;
    }

    return null;
}

$accion = strtolower(trim((string) ($_POST['accion'] ?? '')));
$id = intval($_POST['id'] ?? 0);
$tasa = function_exists('obtenerTasa') ? (float) obtenerTasa() : 1.0;

if ($id <= 0 && $accion !== 'actualizar_id') {
    jsonResponse(false, null, 'ID inválido o ausente.', 400);
}

try {
    if ($accion === 'eliminar') {
        $stmt = $conexion->prepare('DELETE FROM productos WHERE id = :id AND tenant_id = :tenant LIMIT 1');
        $stmt->execute([':id' => $id, ':tenant' => tenantActual()]);

        if (function_exists('registrarBitacora')) {
            registrarBitacora('Eliminar Producto', 'productos', "Producto #{$id}");
        }

        jsonResponse(true, ['id' => $id], 'Producto eliminado.');
    }

    if (!in_array($accion, ['actualizar', 'actualizar_id'], true)) {
        jsonResponse(false, null, 'Acción no válida.', 400);
    }

    $nuevoId = intval($_POST['nuevo_id'] ?? $id);
    $codigo = trim((string) ($_POST['codigo'] ?? ''));
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $costoBs = normalizarFloat($_POST['costo_bs'] ?? 0);
    $costoUsd = normalizarFloat($_POST['costo_usd'] ?? 0);
    $precioBs = normalizarFloat($_POST['precio_bs'] ?? 0);
    $precioUsd = normalizarFloat($_POST['precio_usd'] ?? 0);
    $precioMayorBs = normalizarFloat($_POST['precio_mayor_bs'] ?? 0);
    $precioMayorUsd = normalizarFloat($_POST['precio_mayor_usd'] ?? 0);
    $stock = max(0, intval($_POST['stock'] ?? 0));
    $venderGramos = !empty($_POST['vender_gramos']) ? 1 : 0;
    $margenPct = normalizarFloat($_POST['margen_pct'] ?? 0);
    $imagenUrl = trim((string) ($_POST['imagen_url'] ?? ''));
    $categoriaId = max(1, intval($_POST['categoria_id'] ?? 1));
    $cantidadMayor = max(0, intval($_POST['cant_mayor'] ?? 0));

    if ($margenPct <= 0) {
        $margenPct = null;
    }

    if ($nombre === '') {
        jsonResponse(false, null, 'El nombre del producto es obligatorio.', 400);
    }

    if ($costoUsd > 0) {
        $costoBs = round($costoUsd * $tasa, 2);
    }
    if ($precioUsd > 0) {
        $precioBs = round($precioUsd * $tasa, 2);
    }
    if ($precioMayorUsd > 0) {
        $precioMayorBs = round($precioMayorUsd * $tasa, 2);
    }
    if ($margenPct !== null && $margenPct > 0 && $costoBs > 0) {
        $precioBs = round($costoBs * (1 + ($margenPct / 100)), 2);
    }

    $imagenSubida = procesarImagenProducto($_FILES['imagen_file'] ?? []);
    if ($imagenSubida !== null) {
        $imagenUrl = $imagenSubida;
    }

    if ($accion === 'actualizar_id' && $nuevoId !== $id) {
        $check = $conexion->prepare('SELECT id FROM productos WHERE id = :nuevo_id AND tenant_id = :tenant LIMIT 1');
        $check->execute([':nuevo_id' => $nuevoId, ':tenant' => tenantActual()]);
        if ($check->fetch()) {
            jsonResponse(false, null, "El ID #{$nuevoId} ya existe en el inventario.", 409);
        }

        $insert = $conexion->prepare('INSERT INTO productos (id, codigo, nombre, costo_bs, costo_usd, precio_bs, precio_usd, stock, vender_gramos, margen_pct, imagen_url, categoria_id, precio_mayor_bs, precio_mayor_usd, cant_mayor, tenant_id) VALUES (:id, :codigo, :nombre, :costo_bs, :costo_usd, :precio_bs, :precio_usd, :stock, :vender_gramos, :margen_pct, :imagen_url, :categoria_id, :precio_mayor_bs, :precio_mayor_usd, :cant_mayor, :tenant)');
        $insert->execute([
            ':id' => $nuevoId,
            ':codigo' => $codigo,
            ':nombre' => $nombre,
            ':costo_bs' => $costoBs,
            ':costo_usd' => $costoUsd,
            ':precio_bs' => $precioBs,
            ':precio_usd' => $precioUsd,
            ':stock' => $stock,
            ':vender_gramos' => $venderGramos,
            ':margen_pct' => $margenPct,
            ':imagen_url' => $imagenUrl,
            ':categoria_id' => $categoriaId,
            ':precio_mayor_bs' => $precioMayorBs,
            ':precio_mayor_usd' => $precioMayorUsd,
            ':cant_mayor' => $cantidadMayor,
            ':tenant' => tenantActual(),
        ]);

        $conexion->prepare('DELETE FROM productos WHERE id = :id AND tenant_id = :tenant LIMIT 1')->execute([':id' => $id, ':tenant' => tenantActual()]);
        $idActual = $nuevoId;
    } else {
        $update = $conexion->prepare('UPDATE productos SET codigo = :codigo, nombre = :nombre, costo_bs = :costo_bs, costo_usd = :costo_usd, precio_bs = :precio_bs, precio_usd = :precio_usd, stock = :stock, vender_gramos = :vender_gramos, margen_pct = :margen_pct, imagen_url = :imagen_url, categoria_id = :categoria_id, precio_mayor_bs = :precio_mayor_bs, precio_mayor_usd = :precio_mayor_usd, cant_mayor = :cant_mayor WHERE id = :id AND tenant_id = :tenant LIMIT 1');
        $update->execute([
            ':codigo' => $codigo,
            ':nombre' => $nombre,
            ':costo_bs' => $costoBs,
            ':costo_usd' => $costoUsd,
            ':precio_bs' => $precioBs,
            ':precio_usd' => $precioUsd,
            ':stock' => $stock,
            ':vender_gramos' => $venderGramos,
            ':margen_pct' => $margenPct,
            ':imagen_url' => $imagenUrl,
            ':categoria_id' => $categoriaId,
            ':precio_mayor_bs' => $precioMayorBs,
            ':precio_mayor_usd' => $precioMayorUsd,
            ':cant_mayor' => $cantidadMayor,
            ':id' => $id,
            ':tenant' => tenantActual(),
        ]);
        $idActual = $id;
    }

    if (function_exists('registrarBitacora')) {
        registrarBitacora('Editar Producto', 'productos', "Producto #{$idActual} - {$nombre}");
    }

    jsonResponse(true, ['id' => $idActual, 'nuevo_id' => $nuevoId], 'Producto actualizado correctamente.');
} catch (Throwable $e) {
    if (function_exists('jsonResponse')) {
        jsonResponse(false, null, 'Error al guardar el producto: ' . $e->getMessage(), 500);
    }
    echo json_encode(['success' => false, 'message' => 'Error al guardar el producto: ' . $e->getMessage()]);
    exit;
}
