<?php
/**
 * Ventrix v7.2 — Generador e Impresión de Etiquetas con Códigos de Barras
 */
$page_title = '🖨️ Etiquetas · Ventrix';
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/conexion.php';

// Verificación de autenticación de usuario
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
if (!$uid) {
    header('Location: index.php');
    exit;
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.00;

// ── Leer recargo / IVA desde config (mismas columnas que usa index.php) ──
$rp         = 0.0;   // % de recargo (sobrecargo sobre venta)
$iva_activo = false;
$iva_pct    = 0.0;
try {
    $rc = $conexion->query("SELECT recargo_activo, recargo_pct, iva_activo, iva_pct FROM config LIMIT 1")->fetch();
    if ($rc && intval($rc['recargo_activo'] ?? 0)) $rp = floatval($rc['recargo_pct'] ?? 0);
    $iva_activo = ($rc && intval($rc['iva_activo'] ?? 0) === 1);
    if ($iva_activo) $iva_pct = floatval($rc['iva_pct'] ?? 16);
} catch (Exception $e) {}

// Obtener listado de productos disponibles
$prods = $conexion->query("SELECT id, codigo, nombre, precio_bs FROM productos ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);

// Nombre del negocio para referencia
$negocio = $conexion->query("SELECT nombre_negocio FROM config LIMIT 1")->fetchColumn() ?: 'Ventrix POS';

include __DIR__ . '/sidebar.php';
?>

<!-- Librería imprescindible para generar los códigos de barras en JS -->
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>

<style>
/* Estilos para las etiquetas impresas */
.eti {
    display: inline-block;
    width: 2.2in;
    height: 1.45in;
    border: 1px dashed #cbd5e1;
    margin: 6px;
    padding: 6px;
    background: #fff;
    color: #000;
    text-align: center;
    vertical-align: top;
    box-sizing: border-box;
    font-family: sans-serif;
    border-radius: 4px;
}
.eti h4 {
    margin: 0 0 2px 0;
    font-size: 11px;
    font-weight: bold;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    color: #000;
}
.eti .prec {
    font-size: 13px;
    font-weight: bold;
    color: #000;
    margin-bottom: 2px;
}
.eti .base-info {
    font-size: 8px;
    color: #555;
    margin-bottom: 2px;
}
.eti .bc-svg {
    max-width: 100%;
    height: 35px;
    display: block;
    margin: 0 auto;
}

/* Ocultar interfaz de configuración al momento de imprimir */
@media print {
    .no-print, #sidebar, header, footer, .main-sidebar, .topbar {
        display: none !important;
    }
    body, .contenedor {
        background: #fff !important;
        padding: 0 !important;
        margin: 0 !important;
        width: 100% !important;
    }
    #output {
        padding: 0 !important;
        margin: 0 !important;
        text-align: left !important;
    }
    .eti {
        border: 1px solid #94a3b8 !important;
        page-break-inside: avoid;
        break-inside: avoid;
    }
}
</style>

<div class="contenedor no-print" style="max-width:1200px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #0284c7; padding-bottom:8px">🖨️ Generador de Etiquetas de Productos</h2>
        <a href="index.php" class="btn">← Volver al Inicio</a>
    </div>

    <?php if ($rp > 0): ?>
        <div style="background:#fef3c7; border-left:4px solid #f59e0b; padding:10px 14px; border-radius:6px; margin-bottom:14px; color:#78350f; font-size:13px;">
            ⚠️ <b>Sobrecargo activo:</b> los precios mostrados en las etiquetas incluyen un <b>+<?= number_format($rp, 2) ?>%</b> sobre el precio base registrado.
        </div>
    <?php endif; ?>

    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; color:#1e293b; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">Seleccionar productos para etiquetado</h3>
        
        <div style="display:flex; gap:8px; margin-bottom:12px; margin-top:12px;">
            <input type="text" id="filtro" placeholder="Buscar producto por nombre..." class="form-control" style="flex:1; padding:8px; border:1px solid #cbd5e1; border-radius:4px;">
            <button class="btn btn-sm btn-blue" onclick="marcarTodos(true)">✔️ Marcar Todos</button>
            <button class="btn btn-sm" onclick="marcarTodos(false)" style="background:#64748b; color:#fff;">✕ Ninguno</button>
        </div>

        <div style="max-height:380px; overflow-y:auto; border:1px solid #cbd5e1; padding:8px; border-radius:6px; background:#fafafa;" id="listaProds">
        <?php 
        if (empty($prods)) {
            echo '<p style="text-align:center; color:#94a3b8; padding:20px;">No hay productos registrados en el sistema.</p>';
        } else {
            foreach ($prods as $p): 
                $precBase  = floatval($p['precio_bs'] ?? 0);
                $precFinal = $precBase * (1 + $rp / 100);   // precio con sobrecargo aplicado
                $codCalculado = !empty($p['codigo']) ? $p['codigo'] : 'P' . str_pad($p['id'], 7, '0', STR_PAD_LEFT);
        ?>
            <label class="prod-item" data-nom="<?= strtolower(htmlspecialchars($p['nombre'])) ?>" style="background-color: black;display:block; padding:6px 8px; font-size:12px; border-bottom:1px solid #e2e8f0; cursor:pointer;">
                <input type="checkbox" class="prod-chk"
                       value="<?= $p['id'] ?>"
                       data-nombre="<?= htmlspecialchars($p['nombre']) ?>"
                       data-precio="<?= number_format($precFinal, 2, '.', '') ?>"
                       data-precio-base="<?= number_format($precBase, 2, '.', '') ?>"
                       data-recargo="<?= number_format($rp, 2, '.', '') ?>"
                       data-codigo="<?= htmlspecialchars($codCalculado) ?>"
                       style="margin-right:6px;"> 
                <span style="color:#64748b;">#<?= $p['id'] ?></span> 
                <b><?= htmlspecialchars($p['nombre']) ?></b> — 
                <span style="color:#16a34a; font-weight:bold;">Bs. <?= number_format($precFinal, 2) ?></span>
                <?php if ($rp > 0): ?>
                    <small style="color:#f59e0b; font-weight:600;">(+<?= number_format($rp, 2) ?>%)</small>
                <?php endif; ?>
            </label>
        <?php 
            endforeach; 
        } 
        ?>
        </div>

        <div class="form-group" style="margin-top:15px;">
            <label style="font-weight:bold; font-size:13px; color:#1e293b;">Cantidad de impresiones por cada producto seleccionado:</label><br>
            <input type="number" id="qty" value="1" min="1" max="100" class="form-control" style="width:120px; display:inline-block; padding:6px; border:1px solid #cbd5e1; border-radius:4px; margin-top:6px;">
        </div>
        
        <button class="btn btn-purple btn-block btn-lg mt-10" onclick="generar()" style="background:#8b5cf6; color:#fff; width:100%; padding:10px; border:none; border-radius:4px; font-weight:bold; cursor:pointer; margin-top:15px;">
            🖨️ Generar Vista Previa de Etiquetas
        </button>
    </div>

    <div class="flex-between mt-20 no-print" style="display:none; align-items:center; background:#f1f5f9; padding:12px 15px; border-radius:6px; margin-top:20px;" id="printBar">
        <h3 style="margin:0; font-size:15px; color:#1e293b;">Vista Previa Lista para Impresión</h3>
        <button class="btn btn-green" onclick="window.print()" style="background:#16a34a; color:#fff; padding:8px 16px; border:none; border-radius:4px; font-weight:bold; cursor:pointer;">
            🖨️ Imprimir Etiquetas Ahora
        </button>
    </div>
</div>

<div id="output" style="text-align:center; padding:15px; margin-top:10px;"></div>

<script>
// Filtrado dinámico de productos en la lista
document.getElementById('filtro').addEventListener('input', function() {
    var q = this.value.toLowerCase();
    document.querySelectorAll('.prod-item').forEach(el => {
        el.style.display = el.dataset.nom.indexOf(q) >= 0 ? 'block' : 'none';
    });
});

// Marcar o desmarcar todos los elementos visibles
function marcarTodos(v) {
    document.querySelectorAll('.prod-chk').forEach(c => {
        if (c.closest('.prod-item').style.display !== 'none') {
            c.checked = v;
        }
    });
}

// Generador de etiquetas con códigos de barras en pantalla
function generar() {
    var qty = parseInt(document.getElementById('qty').value) || 1;
    var sel = document.querySelectorAll('.prod-chk:checked');
    
    if (sel.length === 0) {
        alert('Por favor selecciona al menos un producto de la lista.');
        return;
    }
    
    var out = document.getElementById('output');
    out.innerHTML = '';

    sel.forEach(function(chk) {
        var n   = chk.dataset.nombre;
        var p   = chk.dataset.precio;        // precio con recargo ya aplicado desde PHP
        var pb  = chk.dataset.precioBase;    // precio base sin recargo
        var rc  = chk.dataset.recargo;       // % de recargo
        var cod = chk.dataset.codigo;

        for (var i = 0; i < qty; i++) {
            var div = document.createElement('div');
            div.className = 'eti';

            // Estructura interna de cada etiqueta individual
            div.innerHTML = '<h4>' + n + '</h4>' +
                            '<div class="prec">Bs. ' + p + '</div>' +
                            (parseFloat(rc) > 0
                                ? '<div class="base-info">Base Bs. ' + pb + ' · +' + rc + '%</div>'
                                : '') +
                            '<svg class="bc-svg"></svg>' +
                            '<div style="font-size:10px; font-weight:bold; margin-top:2px;">' + cod + '</div>';
            
            out.appendChild(div);

            // Generar Código de Barras dinámicamente con JsBarcode
            try {
                JsBarcode(div.querySelector('.bc-svg'), cod, {
                    format: 'CODE128',
                    width: 1.4,
                    height: 32,
                    displayValue: false,
                    margin: 0
                });
            } catch (e) {
                console.error("Error al generar código de barras para: " + cod, e);
            }
        }
    });

    // Mostrar barra de acciones de impresión y hacer scroll automático
    document.getElementById('printBar').style.display = 'flex';
    window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
}
</script>

<?php include __DIR__ . '/footer.php'; ?>