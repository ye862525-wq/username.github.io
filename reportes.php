<?php
/**
 * Ventrix v8.1 — Módulo de Reportes, Libro de Ventas y Cuadre de Caja
 */
$page_title = '📊 Reportes y Libro de Ventas · Ventrix';
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Forzar UTF-8 en toda la respuesta (evita mojibake)
if (!headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}

require_once __DIR__ . '/conexion.php';

// Verificación de autenticación
$uid = $_SESSION['uid'] ?? $_SESSION['usuario_id'] ?? null;
if (!$uid) {
    header('Location: index.php');
    exit;
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 0;
$esAdmin = (($_SESSION['urol'] ?? $_SESSION['rol'] ?? '') === 'admin');

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:1300px">
    <!-- Cabecera y Botones de Acción -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📊 Libro de Ventas y Cuadre de Caja</h2>
        <div style="display:flex; gap:8px;">
            <a href="index.php" class="btn">← Volver al Inicio</a>
            <button type="button" onclick="window.print()" class="btn">🖨️ Imprimir Reporte</button>
            <button type="button" onclick="exportarCSV()" class="btn btn-blue">📥 Exportar CSV</button>
            <a id="btn-exportar-pdf" href="exportar_estado_cuenta.php" target="_blank" class="btn">📄 PDF</a>
        </div>
    </div>

    <!-- Filtros de Búsqueda -->
    <div class="stat-card mb-20" style="padding:15px;">
        <div style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
            <div class="form-group" style="margin:0;">
                <label style="font-size:11px; display:block; margin-bottom:4px;">Fecha de Consulta:</label>
                <input type="date" id="filtro-fecha" class="form-control" style="width:180px;">
            </div>
            <div class="form-group" style="margin:0;">
                <label style="font-size:11px; display:block; margin-bottom:4px;">Método de Pago:</label>
                <select id="filtro-metodo" class="form-control" style="width:160px;">
                    <option value="">Todos los métodos</option>
                    <option value="Efectivo">Efectivo</option>
                    <option value="Tarjeta">Tarjeta</option>
                    <option value="Móvil">Pago Móvil</option>
                    <option value="Mixto">Mixto</option>
                    <option value="Crédito">Crédito</option>
                </select>
            </div>
            <button id="btn-buscar" type="button" class="btn btn-blue" style="height:38px;">🔍 Actualizar Reporte</button>
        </div>
    </div>

    <!-- Tarjetas de Estadísticas y Cuadre -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px; margin-bottom:20px;">
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">💰 Ventas Totales</div>
            <div style="font-size:22px; font-weight:bold; color:#16a34a; margin:4px 0;" id="r-total-bs">Bs. 0.00</div>
            <div style="font-size:11px; color:#94a3b8;" id="r-total-usd">$0.00</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">💵 Efectivo</div>
            <div style="font-size:20px; font-weight:bold; color:#2563eb; margin:4px 0;" id="r-efectivo">Bs. 0.00</div>
            <div style="font-size:11px; color:#94a3b8;" id="r-efectivo-usd">$0.00</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">💳 Tarjeta</div>
            <div style="font-size:20px; font-weight:bold; margin:4px 0;" id="r-tarjeta">Bs. 0.00</div>
            <div style="font-size:11px; color:#94a3b8;" id="r-tarjeta-usd">$0.00</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">📱 Pago Móvil</div>
            <div style="font-size:20px; font-weight:bold; margin:4px 0;" id="r-pm">Bs. 0.00</div>
            <div style="font-size:11px; color:#94a3b8;" id="r-pm-usd">$0.00</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">📌 Crédito</div>
            <div style="font-size:20px; font-weight:bold; color:#dc2626; margin:4px 0;" id="r-credito">Bs. 0.00</div>
            <div style="font-size:11px; color:#94a3b8;" id="r-credito-usd">$0.00</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">🛒 Transacciones</div>
            <div style="font-size:22px; font-weight:bold; margin:4px 0;" id="r-trans">0</div>
            <div style="font-size:11px; color:#94a3b8;">Operaciones realizadas</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">📥 Compras</div>
            <div style="font-size:20px; font-weight:bold; color:#d97706; margin:4px 0;" id="r-compras">Bs. 0.00</div>
            <div style="font-size:11px; color:#94a3b8;" id="r-compras-usd">$0.00</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">🗑️ Mermas</div>
            <div style="font-size:20px; font-weight:bold; color:#dc2626; margin:4px 0;" id="r-mermas">Bs. 0.00</div>
            <div style="font-size:11px; color:#94a3b8;" id="r-mermas-usd">$0.00</div>
        </div>
        <div class="stat-card" style="padding:15px;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">💎 Ganancia Neta</div>
            <div style="font-size:20px; font-weight:bold; color:#9333ea; margin:4px 0;" id="r-ganancia">Bs. 0.00</div>
            <div style="font-size:11px; color:#94a3b8;" id="r-ganancia-usd">$0.00</div>
        </div>
        <div class="stat-card" style="padding:15px; border-color:#d97706;">
            <div style="font-size:11px; font-weight:bold; text-transform:uppercase;">📋 Créditos Pendientes</div>
            <div style="font-size:18px; font-weight:bold; color:#d97706; margin:4px 0;" id="r-creditos-total">Bs. 0.00</div>
            <div style="font-size:11px; color:#94a3b8;" id="r-creditos-total-usd">$0.00</div>
        </div>
    </div>

    <!-- Gráficos Estadísticos -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📊 Distribución Gráfica de Operaciones</h3>
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap:20px; margin-top:14px;">
            <div>
                <h4 style="font-size:13px; margin-bottom:8px; text-align:center;">Métodos de Pago</h4>
                <div style="height:260px;"><canvas id="chartMetodos"></canvas></div>
            </div>
            <div>
                <h4 style="font-size:13px; margin-bottom:8px; text-align:center;">Top 5 Productos Más Vendidos</h4>
                <div style="height:260px;"><canvas id="chartTop"></canvas></div>
            </div>
        </div>
    </div>

    <!-- Tablas de Detalle -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(450px, 1fr)); gap:20px;">
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">💵 Transacciones Registradas</h3>
            <div class="table-wrap" style="overflow-x:auto; margin-top:14px; max-height:450px;">
                <table style="width:100%; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="background:#f1f5f9; text-align:left;">
                            <th style="padding:10px;">#</th>
                            <th style="padding:10px;">Hora</th>
                            <th style="padding:10px;">Cliente</th>
                            <th style="padding:10px;">Método</th>
                            <th style="padding:10px; text-align:right;">Total Bs.</th>
                            <th style="padding:10px; text-align:center;">Factura</th>
                        </tr>
                    </thead>
                    <tbody id="tabla-pagos">
                        <tr><td colspan="6" style="text-align:center; color:#94a3b8; padding:20px;">Cargando transacciones...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">📦 Productos Vendidos en el Período</h3>
            <div class="table-wrap" style="overflow-x:auto; margin-top:14px; max-height:450px;">
                <table style="width:100%; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="background:#f1f5f9; text-align:left;">
                            <th style="padding:10px;">Producto</th>
                            <th style="padding:10px; text-align:center;">Cant.</th>
                            <th style="padding:10px; text-align:center;">Stock Act.</th>
                            <th style="padding:10px; text-align:right;">Total Bs.</th>
                            <th style="padding:10px; text-align:center;">Estado</th>
                        </tr>
                    </thead>
                    <tbody id="tabla-productos">
                        <tr><td colspan="5" style="text-align:center; color:#94a3b8; padding:20px;">Cargando productos...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Sección Rango Personalizado -->
    <div class="stat-card" style="margin-top:20px; padding:20px;">
        <h3>Reporte Personalizado por Rango</h3>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px;align-items:end">
            <div>
                <label style="font-size:11px">Tipo</label>
                <select id="rtipo" class="form-control" style="width:130px">
                    <option value="ventas">Ventas</option>
                    <option value="compras">Compras</option>
                </select>
            </div>
            <div>
                <label style="font-size:11px">Desde</label>
                <input type="date" id="rdesde" class="form-control" style="width:140px">
            </div>
            <div>
                <label style="font-size:11px">Hasta</label>
                <input type="date" id="rhasta" class="form-control" style="width:140px">
            </div>
            <button type="button" class="btn btn-purple btn-sm" onclick="generarReporte()">Generar</button>
        </div>
        <div id="reporte-resultado" style="margin-top:16px;max-height:500px;overflow:auto"></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
var datos = null;
var hoy = new Date().toISOString().split('T')[0];
document.getElementById('filtro-fecha').value = hoy;

function actualizarLinksExportacion() {
    var f = document.getElementById('filtro-fecha').value || hoy;
    var m = document.getElementById('filtro-metodo').value || '';
    var pdfUrl = 'exportar_estado_cuenta.php?fecha=' + encodeURIComponent(f);
    if (m) pdfUrl += '&metodo=' + encodeURIComponent(m);
    var pdfBtn = document.getElementById('btn-exportar-pdf');
    if (pdfBtn) pdfBtn.href = pdfUrl;
}

function cargar() {
    var f = document.getElementById('filtro-fecha').value;
    var m = document.getElementById('filtro-metodo').value;
    if (!f) return;

    actualizarLinksExportacion();
    var u = 'obtener_reportes.php?fecha=' + encodeURIComponent(f) + '&_=' + Date.now();
    if (m) u += '&metodo=' + encodeURIComponent(m);

    fetch(u, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (!d || !d.success) return;
            datos = d;
            var tasa = d.tasa > 0 ? d.tasa : 1;

            var mapped = [
                ['r-total-bs', 'Bs. ' + d.resumen.total_bs.toFixed(2)],
                ['r-total-usd', '$' + d.resumen.total_usd.toFixed(2)],
                ['r-efectivo', 'Bs. ' + d.resumen.efectivo_bs.toFixed(2)],
                ['r-efectivo-usd', '$' + (d.resumen.efectivo_bs / tasa).toFixed(2)],
                ['r-tarjeta', 'Bs. ' + d.resumen.tarjeta_bs.toFixed(2)],
                ['r-tarjeta-usd', '$' + (d.resumen.tarjeta_bs / tasa).toFixed(2)],
                ['r-pm', 'Bs. ' + d.resumen.pm_bs.toFixed(2)],
                ['r-pm-usd', '$' + (d.resumen.pm_bs / tasa).toFixed(2)],
                ['r-credito', 'Bs. ' + d.resumen.credito_bs.toFixed(2)],
                ['r-credito-usd', '$' + (d.resumen.credito_bs / tasa).toFixed(2)],
                ['r-trans', d.resumen.numero_ventas],
                ['r-compras', 'Bs. ' + (d.resumen.compras_bs || 0).toFixed(2)],
                ['r-compras-usd', '$' + ((d.resumen.compras_bs || 0) / tasa).toFixed(2)],
                ['r-mermas', 'Bs. ' + (d.resumen.mermas_bs || 0).toFixed(2)],
                ['r-mermas-usd', '$' + ((d.resumen.mermas_bs || 0) / tasa).toFixed(2)],
                ['r-ganancia', 'Bs. ' + (d.resumen.ganancia_neta_bs || 0).toFixed(2)],
                ['r-ganancia-usd', '$' + ((d.resumen.ganancia_neta_bs || 0) / tasa).toFixed(2)],
                ['r-creditos-total', 'Bs. ' + (d.resumen.creditos_pendientes_bs || 0).toFixed(2)],
                ['r-creditos-total-usd', '$' + (d.resumen.creditos_pendientes_usd || ((d.resumen.creditos_pendientes_bs || 0) / tasa)).toFixed(2)]
            ];

            mapped.forEach(function (entry) {
                var el = document.getElementById(entry[0]);
                if (el) el.textContent = entry[1];
            });

            renderCharts(d);

            var tp = document.getElementById('tabla-pagos');
            if (tp) {
                tp.innerHTML = (d.pagos && d.pagos.length) ? d.pagos.map(function (p) {
                    return '<tr style="border-bottom:1px solid #f1f5f9;">' +
                        '<td style="padding:10px;"><b>#' + p.id + '</b></td>' +
                        '<td style="padding:10px;">' + p.fecha + '</td>' +
                        '<td style="padding:10px;">' + (p.cliente !== 'Publico General' ? '<b style="color:#0284c7;">' + p.cliente + '</b>' : p.cliente) + '</td>' +
                        '<td style="padding:10px;">' + p.metodo + '</td>' +
                        '<td style="padding:10px; text-align:right; font-weight:bold;">Bs. ' + (parseFloat(p.total_bs || 0)).toFixed(2) + ' <small style="color:#94a3b8;">($' + (parseFloat(p.total_usd || 0)).toFixed(2) + ')</small></td>' +
                        '<td style="padding:10px; text-align:center;"><a href="generar_factura.php?id=' + p.id + '" target="_blank" class="btn btn-sm">📄 Ver</a></td>' +
                        '</tr>';
                }).join('') : '<tr><td colspan="6" style="text-align:center; color:#94a3b8; padding:25px;">Sin operaciones registradas en esta fecha</td></tr>';
            }

            var tprod = document.getElementById('tabla-productos');
            if (tprod) {
                var reales = (d.productos || []).filter(function (p) { return p.producto_nombre && parseFloat(p.cantidad) > 0; });
                tprod.innerHTML = reales.length ? reales.map(function (p) {
                    var s = parseInt(p.stock_actual || 0);
                    var badgeStyle = s <= 0 ? 'background:#dc2626; color:#fff;' : (s <= 5 ? 'background:#d97706; color:#fff;' : 'background:#16a34a; color:#fff;');
                    var txt = s <= 0 ? 'AGOTADO' : (s <= 5 ? 'Quedan ' + s : 'Óptimo');
                    var totalBs = parseFloat(p.total_bs || 0);
                    var cant = parseFloat(p.cantidad || 0);
                    return '<tr style="border-bottom:1px solid #f1f5f9;">' +
                        '<td style="padding:10px; font-weight:bold;">' + p.producto_nombre + '</td>' +
                        '<td style="padding:10px; text-align:center; color:#0284c7; font-weight:bold;">x' + cant + '</td>' +
                        '<td style="padding:10px; text-align:center;">' + s + '</td>' +
                        '<td style="padding:10px; text-align:right; font-weight:bold;">Bs. ' + totalBs.toFixed(2) + ' <small style="color:#94a3b8;">($' + (totalBs / tasa).toFixed(2) + ')</small></td>' +
                        '<td style="padding:10px; text-align:center;"><span style="padding:3px 8px; border-radius:4px; font-size:11px; font-weight:bold; ' + badgeStyle + '">' + txt + '</span></td>' +
                        '</tr>';
                }).join('') : '<tr><td colspan="5" style="text-align:center; color:#94a3b8; padding:25px;">Sin productos vendidos en este período</td></tr>';
            }
        })
        .catch(function (err) {
            console.error('[reportes] Error cargando datos:', err);
        });
}

function exportarCSV() {
    var fecha = document.getElementById('filtro-fecha').value || hoy;
    var metodo = document.getElementById('filtro-metodo').value || '';
    var url = 'exportar.php?t=ventas&desde=' + encodeURIComponent(fecha) + '&hasta=' + encodeURIComponent(fecha);
    if (metodo) url += '&metodo=' + encodeURIComponent(metodo);
    window.open(url, '_blank');
}

var chartM = null, chartT = null;
function renderCharts(d) {
    var r = d.resumen;
    var Mdata = [r.efectivo_bs || 0, r.tarjeta_bs || 0, r.pm_bs || 0, r.credito_bs || 0];
    var Mcolors = ['#16a34a', '#2563eb', '#9333ea', '#dc2626'];
    var Mlabels = ['Efectivo', 'Tarjeta', 'Pago Móvil', 'Crédito'];
    var ctxM = document.getElementById('chartMetodos');
    if (ctxM) {
        if (chartM) chartM.destroy();
        chartM = new Chart(ctxM, {
            type: 'doughnut',
            data: { labels: Mlabels, datasets: [{ data: Mdata, backgroundColor: Mcolors, borderWidth: 2, borderColor: '#fff' }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { font: { size: 11 } } } } }
        });
    }

    var reales = (d.productos || []).filter(function (p) { return p.producto_nombre && parseFloat(p.cantidad) > 0; });
    reales.sort(function (a, b) { return parseFloat(b.cantidad) - parseFloat(a.cantidad); });
    var top = reales.slice(0, 5);
    var lb = top.map(function (x) { return x.producto_nombre.length > 18 ? x.producto_nombre.substring(0, 18) + '...' : x.producto_nombre; });
    var vv = top.map(function (x) { return parseFloat(x.cantidad); });

    var ctxT = document.getElementById('chartTop');
    if (ctxT) {
        if (chartT) chartT.destroy();
        chartT = new Chart(ctxT, {
            type: 'bar',
            data: { labels: lb, datasets: [{ label: 'Unidades', data: vv, backgroundColor: '#0284c7', borderColor: '#0369a1', borderWidth: 1 }] },
            options: { responsive: true, maintainAspectRatio: false, indexAxis: 'y', plugins: { legend: { display: false } } }
        });
    }
}

document.getElementById('btn-buscar').addEventListener('click', cargar);
document.getElementById('filtro-metodo').addEventListener('change', cargar);
actualizarLinksExportacion();
cargar();
</script>

<?php include __DIR__ . '/footer.php'; ?>