<?php
/**
 * Ventrix v7.2 — Gestión de Compras e Inventario
 */
$page_title = '📥 Compras · Ventrix';
session_start(); 
error_reporting(E_ALL); 
ini_set('display_errors', 0);

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/helpers.php';

// Verificación de autenticación y rol de administrador
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
$urol = $_SESSION['urol'] ?? $_SESSION['rol'] ?? '';

if (!verificarAdmin(false)) { 
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.0;

// Registrar Compra vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'registrar') {
    validarCSRFRequerido();
    header('Content-Type: application/json; charset=utf-8');
    $prov = trim($_POST['proveedor'] ?? 'Sin Proveedor');
    $prods = json_decode($_POST['productos'] ?? '[]', true);

    try {
        if (empty($prods)) {
            throw new Exception("Agregue al menos un producto a la compra.");
        }

        $conexion->beginTransaction();
        $tB = 0;

        foreach ($prods as $p) {
            $cant = floatval($p['cantidad'] ?? 0);
            $costo = floatval($p['costo_bs'] ?? 0);
            if ($cant <= 0 || $costo <= 0) {
                throw new Exception("Verifique cantidades y costos de los productos.");
            }
            $tB += ($cant * $costo);
        }

        $stmtCompra = $conexion->prepare("INSERT INTO compras (proveedor, total_bs, tasa, tenant_id) VALUES (:p, :b, :t, :tenant)");
        $stmtCompra->execute([':p' => $prov, ':b' => $tB, ':t' => $tasa, ':tenant' => tenantActual()]);
        $cid = $conexion->lastInsertId();

        $stmtItem = $conexion->prepare("INSERT INTO compras_items (compra_id, producto_id, producto_nombre, cantidad, costo_unitario_bs, total_bs) VALUES (:cid, :pid, :nm, :cant, :cu, :tl)");
        $stmtUpdProd = $conexion->prepare("UPDATE productos SET stock = stock + :cant, costo_bs = :ct, precio_bs = CASE WHEN COALESCE(margen_pct, 0) > 0 THEN :pv ELSE precio_bs END WHERE id = :id");
        $stmtInsProd = $conexion->prepare("INSERT INTO productos (nombre, costo_bs, precio_bs, stock) VALUES (:nm, :ct, :pv, :st)");
        $stmtProd = $conexion->prepare("SELECT margen_pct, precio_bs, costo_bs FROM productos WHERE id = :id LIMIT 1");

        foreach ($prods as $p) {
            $pid = intval($p['producto_id'] ?? 0);
            $nm = trim($p['nombre'] ?? 'Producto');
            $cant = floatval($p['cantidad'] ?? 0);
            $costo = floatval($p['costo_bs'] ?? 0);
            $tl = $cant * $costo;

            $stmtItem->execute([
                ':cid' => $cid,
                ':pid' => $pid,
                ':nm'  => $nm,
                ':cant' => $cant,
                ':cu'  => $costo,
                ':tl'  => $tl
            ]);

            if ($pid > 0) {
                $stmtProd->execute([':id' => $pid]);
                $prodActual = $stmtProd->fetch(PDO::FETCH_ASSOC);
                $margenPct = $prodActual ? floatval($prodActual['margen_pct'] ?? 0) : 0;
                $nuevoPrecioVenta = $prodActual ? floatval($prodActual['precio_bs'] ?? 0) : 0;

                if ($margenPct > 0 && $costo > 0) {
                    $nuevoPrecioVenta = round($costo * (1 + ($margenPct / 100)), 2);
                }

                $stmtUpdProd->execute([
                    ':cant' => $cant,
                    ':ct'   => $costo,
                    ':pv'   => $nuevoPrecioVenta,
                    ':id'   => $pid,
                ]);
            } else {
                $stmtInsProd->execute([':nm' => $nm, ':ct' => $costo, ':pv' => $costo * 1.3, ':st' => $cant]);
            }
        }

        $conexion->commit();

        if (function_exists('registrarBitacora')) {
            registrarBitacora('Compra', 'compras', "Compra #{$cid} · Bs." . number_format($tB, 2));
        }

        // Guardar adjunto si se envió archivo (v7.3)
        if (!empty($_FILES['factura']['tmp_name']) && $_FILES['factura']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $ext = strtolower(pathinfo($_FILES['factura']['name'], PATHINFO_EXTENSION));
            $permitidas = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
            if (!in_array($ext, $permitidas, true) || $_FILES['factura']['size'] > 5 * 1024 * 1024) {
                throw new Exception('El adjunto debe ser PDF o imagen y no superar 5 MB.');
            }
            $filename = 'compra_' . $cid . '_' . time() . '.' . $ext;
            move_uploaded_file($_FILES['factura']['tmp_name'], $uploadDir . $filename);
            $conexion->prepare("INSERT INTO adjuntos (entidad_tipo, entidad_id, nombre_archivo, ruta_archivo, tipo_mime, tamanio_bytes, usuario_id) VALUES ('compra', :eid, :nom, :rut, :mim, :tam, :uid)")
                ->execute([':eid'=>$cid, ':nom'=>$_FILES['factura']['name'], ':rut'=>'uploads/'.$filename, ':mim'=>$_FILES['factura']['type'], ':tam'=>$_FILES['factura']['size'], ':uid'=>$uid]);
        }
        echo json_encode(["success" => true, "id" => $cid, "total" => $tB]);
    } catch (Exception $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
    exit;
}

$compras = $conexion->query("SELECT * FROM compras ORDER BY created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
$plist = $conexion->query("SELECT id, nombre, stock, costo_bs, precio_bs, margen_pct FROM productos ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
$sc = $conexion->query("SELECT COUNT(*) as t, COALESCE(SUM(total_bs), 0) as tb FROM compras WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())")->fetch(PDO::FETCH_ASSOC);

// Cálculo de inversión total en USD basada en la tasa actual o la tasa de cada compra (usando tasa general actual para la estadística mensual)
$tasaSegura = ($tasa > 0) ? $tasa : 1.0;
$totalUsdMes = floatval($sc['tb']) / $tasaSegura;

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📥 Registro de Compras</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <!-- Banner para notificaciones flotantes -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <div class="stats-row" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Compras del Mes</div>
            <div class="stat-value" style="font-size:20px; font-weight:bold; margin-top:4px;"><?= $sc['t'] ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Inversión Total (Bs.)</div>
            <div class="stat-value text-blue" style="font-size:20px; font-weight:bold; margin-top:4px;">Bs. <?= number_format($sc['tb'], 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Inversión Total (USD)</div>
            <div class="stat-value" style="font-size:20px; font-weight:bold; color:#16a34a; margin-top:4px;">$ <?= number_format($totalUsdMes, 2) ?></div>
        </div>
        <div class="stat-card" style="padding:16px;">
            <div class="stat-label" style="font-size:12px; color:#64748b;">Tasa BCV Aplicada</div>
            <div class="stat-value" style="font-size:20px; font-weight:bold; color:#0284c7; margin-top:4px;">Bs. <?= number_format($tasa, 2) ?></div>
        </div>
    </div>

    <div class="grid-2" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap:20px;">
        
        <!-- FORMULARIO NUEVA COMPRA -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">🛒 Nueva Compra</h3>
            <form id="f" style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                <div class="form-group">
                    <label style="font-weight:bold; font-size:13px; color:#475569;">Proveedor:</label>
                    <input type="text" id="prov" class="form-control" placeholder="Nombre de la empresa o distribuidor">
                </div>

                <div style="border:1px dashed #cbd5e1; padding:12px; border-radius:8px;">
                    <h4 style="margin:0 0 10px 0; font-size:13px; color:#334155;">📦 Productos a Ingresar</h4>
                    <div id="lineas"></div>
                    <button type="button" class="btn btn-sm" onclick="aL()" style="width:100%; margin-top:8px; background:#e2e8f0; color:#334155;">➕ Agregar Item</button>
                </div>

                <div style="background:#f1f5f9; padding:12px; border-radius:6px; display:flex; justify-content:space-between; align-items:center; font-weight:bold; font-size:15px; color:#1e293b;">
                    <span>Total Compra:</span>
                    <div style="text-align:right;">
                        <span id="tot-bs" style="font-size:18px; color:#0284c7; display:block;">Bs. 0.00</span>
                        <span id="tot-usd" style="font-size:14px; color:#16a34a; font-weight:normal; display:block;">$ 0.00</span>
                    </div>
                </div>

                <button type="submit" class="btn btn-blue btn-lg" style="width:100%; font-weight:bold;">📥 Registrar e Incrementar Stock</button>
            </form>
        </div>

        <!-- HISTORIAL DE COMPRAS -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">📋 Historial Reciente</h3>
            <div class="table-wrap" style="overflow-x:auto; max-height:500px; overflow-y:auto; margin-top:14px;">
                <table style="width:100%; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="background:#f1f5f9; text-align:left;">
                            <th style="padding:8px;">Fecha</th>
                            <th style="padding:8px;">Proveedor</th>
                            <th style="padding:8px;">Total (Bs. / USD)</th>
                            <th style="padding:8px; text-align:center;">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($compras) === 0): ?>
                        <tr><td colspan="4" style="text-align:center; padding:20px; color:#94a3b8;">No se registran compras previas</td></tr>
                    <?php else: foreach ($compras as $c): 
                        $tasaCompra = floatval($c['tasa']) > 0 ? floatval($c['tasa']) : $tasaSegura;
                        $totalUsdItem = floatval($c['total_bs']) / $tasaCompra;
                    ?>
                        <tr style="border-bottom:1px solid #f1f5f9;">
                            <td style="padding:8px;"><?= date('d/m/Y', strtotime($c['created_at'])) ?></td>
                            <td style="padding:8px;"><b><?= htmlspecialchars($c['proveedor']) ?></b></td>
                            <td style="padding:8px;">
                                <div style="font-weight:bold;">Bs. <?= number_format($c['total_bs'], 2) ?></div>
                                <div style="font-size:11px; color:#16a34a;">$ <?= number_format($totalUsdItem, 2) ?></div>
                            </td>
                            <td style="padding:8px; text-align:center;">
                                <button class="btn btn-sm" onclick="vD(<?= $c['id'] ?>)" title="Ver Detalle">📄</button>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<!-- MODAL DE DETALLE -->
<div id="md" class="modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center; z-index:1000;">
    <div class="modal-box" style="background:#fff; padding:20px; border-radius:8px; width:90%; max-width:650px; position:relative;">
        <button class="modal-close" onclick="closeModal()" style="position:absolute; top:10px; right:15px; border:none; background:none; font-size:20px; cursor:pointer;">&times;</button>
        <h3 style="margin-top:0; color:#1e293b;">📦 Detalle de Compra</h3>
        <div id="dc" style="margin-top:15px; max-height:400px; overflow-y:auto;"></div>
    </div>
</div>

<script>
var csrfToken = <?php echo json_encode(obtenerCSRFToken()); ?>;
var ventrixFetch = window.fetch;
window.fetch = function(url, options) { if (options && options.body instanceof FormData) options.body.append('csrf_token', csrfToken); return ventrixFetch(url, options); };
var pCat = <?= json_encode($plist) ?>;
var L = [];
var T = <?= floatval($tasa) ?>;

function showMsg(text, type) {
    var msgDiv = document.getElementById('status-msg');
    msgDiv.textContent = text;
    msgDiv.style.display = 'block';
    msgDiv.style.background = (type === 'success') ? '#f0fdf4' : '#fef2f2';
    msgDiv.style.color = (type === 'success') ? '#15803d' : '#b91c1c';
    msgDiv.style.border = '1px solid ' + ((type === 'success') ? '#bbf7d0' : '#fecaca');
    window.scrollTo({ top: 0, behavior: 'smooth' });
    setTimeout(function() { msgDiv.style.display = 'none'; }, 3500);
}

function aL() {
    L.push({ producto_id: 0, nombre: '', cantidad: 1, costo_bs: 0, costo_usd: 0 });
    rL_render();
    setTimeout(function() {
        var sel = document.getElementById('sel-' + (L.length - 1));
        if (sel) sel.focus();
    }, 50);
}

function qL(i) {
    L.splice(i, 1);
    rL_render();
}

function calcularPrecioVentaPorMargen(costo, margenPct) {
    var costoNum = parseFloat(costo) || 0;
    var margen = parseFloat(margenPct) || 0;
    if (costoNum <= 0 || margen <= 0) return null;
    return costoNum * (1 + (margen / 100));
}

function badgePrecioSugerido(precio) {
    return '<span style="display:inline-block; margin-top:6px; padding:5px 8px; border-radius:999px; background:linear-gradient(135deg, rgba(34,197,94,0.16), rgba(16,185,129,0.1)); border:1px solid rgba(16,185,129,0.38); color:#065f46; box-shadow:0 6px 16px rgba(16,185,129,0.08);">' +
        '<span style="display:block; font-size:9px; font-weight:700; letter-spacing:0.06em; text-transform:uppercase; opacity:0.8;">✨ Sugerida</span>' +
        '<strong style="display:block; font-size:11px; margin-top:2px;">Bs. ' + Number(precio).toFixed(2) + '</strong>' +
    '</span>';
}

function badgeSinMargen() {
    return '<span style="display:inline-block; margin-top:6px; padding:5px 8px; border-radius:999px; background:rgba(148,163,184,0.08); border:1px solid rgba(148,163,184,0.25); color:#475569; font-size:9px; font-weight:700; letter-spacing:0.05em; text-transform:uppercase;">Sin margen</span>';
}

function actualizarPrecioSugeridoCompra(i) {
    var item = L[i];
    if (!item || !item.producto_id) return;
    var producto = pCat.find(function(x) { return Number(x.id) === Number(item.producto_id); });
    if (!producto || !(Number(producto.margen_pct) > 0)) return;
    var costo = Number(item.costo_bs) || 0;
    if (costo <= 0) return;
    var precioVenta = calcularPrecioVentaPorMargen(costo, producto.margen_pct);
    var preview = document.getElementById('pv-' + i);
    if (preview && precioVenta) {
        preview.innerHTML = badgePrecioSugerido(precioVenta);
    }
}

function uL(i, c, v) {
    if (c === 'cantidad' || c === 'costo_bs' || c === 'costo_usd') {
        L[i][c] = parseFloat(v) || 0;
    } else {
        L[i][c] = v;
    }

    if (c === 'producto_id') {
        var pp = pCat.find(function(x) { return x.id == v; });
        if (pp) {
            L[i].nombre = pp.nombre;
            var inpNm = document.getElementById('nm-' + i);
            if (inpNm) inpNm.value = pp.nombre;
        }
    }
    if (L[i].producto_id) {
        actualizarPrecioSugeridoCompra(i);
    }
    recalcSub();
}

function rL_render() {
    var ct = document.getElementById('lineas');
    var tBs = 0;

    ct.innerHTML = L.map(function(l, i) {
        var sBs = l.cantidad * l.costo_bs;
        tBs += sBs;
        var producto = pCat.find(function(p) { return Number(p.id) === Number(l.producto_id); });
        var margen = producto && Number(producto.margen_pct) > 0 ? Number(producto.margen_pct) : 0;
        var precioVenta = margen > 0 && l.costo_bs > 0 ? calcularPrecioVentaPorMargen(l.costo_bs, margen) : null;
        var precioHtml = precioVenta ? '<span id="pv-' + i + '">' + badgePrecioSugerido(precioVenta) + '</span>' : '<span id="pv-' + i + '">' + badgeSinMargen() + '</span>';
        return '<div style="display:flex; gap:6px; align-items:center; padding:8px; border:1px solid #e2e8f0; border-radius:6px; margin-bottom:6px; flex-wrap:wrap;">' +
            '<select id="sel-' + i + '" onchange="uL(' + i + ',\'producto_id\',this.value)" class="form-control" style="flex:2; min-width:110px; font-size:12px;">' +
                '<option value="0">Nuevo / Otro...</option>' +
                pCat.map(function(p) { return '<option value="' + p.id + '" ' + (l.producto_id == p.id ? 'selected' : '') + '>#' + p.id + ' - ' + p.nombre + '</option>'; }).join('') +
            '</select>' +
            '<input id="nm-' + i + '" value="' + (l.nombre || '') + '" oninput="L[' + i + '].nombre=this.value" class="form-control" style="flex:2; min-width:100px; font-size:12px;" placeholder="Descripción">' +
            '<input type="number" value="' + l.cantidad + '" step="any" min="0.001" oninput="L[' + i + '].cantidad=parseFloat(this.value)||0; recalcSub();" class="form-control" style="width:70px; font-size:12px;" placeholder="Cant.">' +
            '<input type="number" id="cbs-' + i + '" value="' + l.costo_bs + '" step="any" oninput="L[' + i + '].costo_bs=parseFloat(this.value)||0; var usdField=document.getElementById(\'cusd-\' + ' + i + '); if(usdField && T > 0) usdField.value = (L[' + i + '].costo_bs / T).toFixed(2); if (L[' + i + '].producto_id) { actualizarPrecioSugeridoCompra(' + i + '); } recalcSub();" class="form-control" style="width:90px; font-size:12px;" placeholder="Costo Bs.">' +
            '<input type="number" id="cusd-' + i + '" value="' + (l.costo_usd || 0) + '" step="any" oninput="L[' + i + '].costo_usd=parseFloat(this.value)||0; if(parseFloat(this.value)>=0){ L[' + i + '].costo_bs = parseFloat(this.value) * T; document.getElementById(\'cbs-' + i + '\').value = L[' + i + '].costo_bs.toFixed(2); if (L[' + i + '].producto_id) { actualizarPrecioSugeridoCompra(' + i + '); } recalcSub(); }" class="form-control" style="width:85px; font-size:11px; border-color:#0284c7;" placeholder="Costo $">' +
            '<div style="min-width:130px; text-align:right;">' +
                '<span style="font-size:12px; font-weight:bold; display:block; color:#334155;">Bs. ' + sBs.toFixed(2) + '</span>' +
                precioHtml +
            '</div>' +
            '<button type="button" class="btn btn-sm btn-red" onclick="qL(' + i + ')">✕</button>' +
        '</div>';
    }).join('');

    var tUsd = T > 0 ? tBs / T : 0;
    document.getElementById('tot-bs').textContent = 'Bs. ' + tBs.toFixed(2);
    document.getElementById('tot-usd').textContent = '$ ' + tUsd.toFixed(2);
}

function recalcSub() {
    var tBs = L.reduce(function(acc, curr) { return acc + (curr.cantidad * curr.costo_bs); }, 0);
    var tUsd = T > 0 ? tBs / T : 0;
    document.getElementById('tot-bs').textContent = 'Bs. ' + tBs.toFixed(2);
    document.getElementById('tot-usd').textContent = '$ ' + tUsd.toFixed(2);
}

document.getElementById('f').addEventListener('submit', async function(e) {
    e.preventDefault();
    if (L.length === 0 || L.some(function(l) { return !l.nombre.trim() && l.producto_id == 0; })) {
        showMsg('⚠️ Complete la información de todos los productos', 'error');
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'registrar');
    fd.append('proveedor', document.getElementById('prov').value || 'Sin Proveedor');
    fd.append('productos', JSON.stringify(L));

    try {
        var r = await fetch('compras.php', { method: 'POST', body: fd });
        var d = await r.json();

        if (d.success) {
            showMsg('✅ Compra #' + d.id + ' registrada exitosamente', 'success');
            setTimeout(function() { location.reload(); }, 1200);
        } else {
            showMsg('❌ ' + (d.message || 'Error al procesar la compra'), 'error');
        }
    } catch (err) {
        showMsg('❌ Error de comunicación con el servidor', 'error');
    }
});

async function vD(id) {
    try {
        var r = await fetch('obtener_detalle_compra.php?id=' + id);
        var d = await r.json();
        var c = document.getElementById('dc');

        if (d.success && d.detalle.length > 0) {
            c.innerHTML = '<table style="width:100%; border-collapse:collapse; font-size:12px;">' +
                '<thead><tr style="background:#f1f5f9; text-align:left;"><th style="padding:6px;">Producto</th><th style="padding:6px; text-align:center;">Cant.</th><th style="padding:6px;">Costo U. (Bs.)</th><th style="padding:6px;">Total (Bs.)</th></tr></thead><tbody>' +
                d.detalle.map(function(l) {
                    return '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:6px;">' + l.producto_nombre + '</td><td style="padding:6px; text-align:center;">' + l.cantidad + '</td><td style="padding:6px;">Bs. ' + parseFloat(l.costo_unitario_bs).toFixed(2) + '</td><td style="padding:6px; font-weight:bold;">Bs. ' + parseFloat(l.total_bs).toFixed(2) + '</td></tr>';
                }).join('') +
                '</tbody></table>';
        } else {
            c.innerHTML = '<p style="color:#64748b; text-align:center;">Sin detalle disponible</p>';
        }
        document.getElementById('md').style.display = 'flex';
    } catch (err) {
        showMsg('❌ Error al obtener el detalle de la compra', 'error');
    }
}

function closeModal() {
    document.getElementById('md').style.display = 'none';
}

aL();
</script>

<div class="stat-card" style="margin-top:20px"><h3>Sugerencia de Compra</h3><?php $sug=$conexion->query("SELECT p.nombre,p.stock,COALESCE(p.stock_minimo,5) as stk_min,COALESCE((SELECT SUM(vi.cantidad) FROM ventas_items vi JOIN ventas v ON vi.venta_id=v.id WHERE vi.producto_id=p.id AND v.anulada=0 AND v.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)),0) as ventas30d FROM productos p WHERE p.stock<=COALESCE(p.stock_minimo,10) AND p.stock>0 ORDER BY p.stock ASC LIMIT 10")->fetchAll();if($sug):?><table class="sortable"><thead><tr><th>Producto</th><th>Stock</th><th>Min</th><th>Ventas30d</th><th>Sugerido</th></tr></thead><tbody><?php foreach($sug as $s):$sc=max(intval($s["ventas30d"]/2),intval($s["stk_min"]*2));?><tr><td><?=htmlspecialchars($s["nombre"])?></td><td style="color:#dc2626;font-weight:700"><?=$s["stock"]?></td><td><?=$s["stk_min"]?></td><td><?=intval($s["ventas30d"])?></td><td style="color:var(--accent);font-weight:900"><?=$sc?>uds</td></tr><?php endforeach;?></tbody></table><?php else:?><p style="color:#22c55e">Stock suficiente</p><?php endif;?></div>
<?php include __DIR__ . '/footer.php'; ?>
```[cite: 15]