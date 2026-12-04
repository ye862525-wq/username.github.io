<?php
$page_title = '🎓 Tour Guiado · Ventrix';
session_start(); 
require_once 'conexion.php';

if (!isset($_SESSION['uid'])) { 
    header('Location: index.php'); 
    exit; 
}
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
/* Estilos para el modal y overlay del tour */
.tour-overlay {
    position: fixed;
    top: 0; left: 0; width: 100%; height: 100%;
    background: rgba(0, 0, 0, 0.6);
    backdrop-filter: blur(2px);
    z-index: 9998;
    display: none;
    opacity: 0;
    transition: opacity 0.3s ease;
}
.tour-overlay.on {
    display: block;
    opacity: 1;
}

.tour-step-modal {
    position: fixed;
    top: 50%; left: 50%;
    transform: translate(-50%, -50%) scale(0.9);
    width: 90%; max-width: 500px;
    background: #ffffff;
    border-radius: 12px;
    padding: 25px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
    z-index: 9999;
    display: none;
    opacity: 0;
    transition: all 0.3s ease;
}
.tour-step-modal.on {
    display: block;
    opacity: 1;
    transform: translate(-50%, -50%) scale(1);
}

.tour-card {
    background: black;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 25px;
    text-align: center;
    cursor: pointer;
    transition: transform 0.2s, box-shadow 0.2s;
}
.tour-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.08);
    border-color: #cbd5e1;
}
</style>

<div class="contenedor" style="max-width:100%">
    <!-- Modal Interactivo del Tour -->
    <div class="tour-overlay" id="ov"></div>
    <div style="background-color: black;" id="ts" class="tour-step-modal">
        <div style="font-size:32px; margin-bottom:10px;" id="ts-icon">🎓</div>
        <h3 id="ts-title" style="margin-top:0; margin-bottom:10px;"></h3>
        <p id="ts-desc" style="color:#64748b; line-height:1.5; margin-bottom:20px; font-size:15px;"></p>
        <div style="display:flex; gap:10px; justify-content:flex-end;">
            <button type="button" class="btn" onclick="cerrarTour()">Cancelar</button>
            <button type="button" class="btn btn-green" id="ts-next">Siguiente →</button>
        </div>
    </div>

    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🎓 Tour Guiado — Aprende Ventrix</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Opciones de Tour -->
    <div class="grid-3 mb-20" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap:20px;">
        <div class="tour-card" onclick="iniciarTour('caja')">
            <div style="font-size:48px; margin-bottom:10px;">🛒</div>
            <h3 style="margin:5px 0;">Tour de Caja</h3>
            <p style="color:#64748b; font-size:14px; margin:0;">Aprende a cobrar, gestionar el carrito y aplicar descuentos.</p>
        </div>
        
        <div class="tour-card" onclick="iniciarTour('inventario')">
            <div style="font-size:48px; margin-bottom:10px;">📦</div>
            <h3 style="margin:5px 0;">Tour de Inventario</h3>
            <p style="color:#64748b; font-size:14px; margin:0;">Gestión de productos, variantes, lotes y kárdex.</p>
        </div>
        
        <div class="tour-card" onclick="iniciarTour('admin')">
            <div style="font-size:48px; margin-bottom:10px;">⚙️</div>
            <h3 style="margin:5px 0;">Tour de Administración</h3>
            <p style="color:#64748b; font-size:14px; margin:0;">Usuarios, permisos, reportes y respaldos del sistema.</p>
        </div>
    </div>

    <!-- Consejos Rápidos -->
    <div class="stat-card" style="padding:25px;">
        <h3 style="margin-top:0; margin-bottom:15px; border-bottom:1px solid #eee; padding-bottom:10px;">💡 Consejos Rápidos</h3>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(250px, 1fr)); gap:15px;">
            <div>
                <strong>⌨️ Atajos de Teclado</strong><br>
                <small style="color:#64748b">Ctrl+Shift+B busca producto. Ctrl+Shift+K cobra rápido. Ctrl+Shift+H muestra catálogo completo.</small>
            </div>
            <div>
                <strong>🔍 Búsqueda Inteligente</strong><br>
                <small style="color:#64748b">Escribe el nombre o código del producto, o escanea directamente el código de barras.</small>
            </div>
            <div>
                <strong>💵 Tasa Oficial BCV</strong><br>
                <small style="color:#64748b">Se actualiza globalmente en Ajustes. Puedes modificar la tasa manualmente según la caja.</small>
            </div>
            <div>
                <strong>📱 Envíos a WhatsApp</strong><br>
                <small style="color:#64748b">Envía comprobantes de factura digitales directamente al teléfono del cliente.</small>
            </div>
            <div>
                <strong>🎁 Puntos de Fidelización</strong><br>
                <small style="color:#64748b">Los clientes registrados acumulan puntos automáticos canjeables en cada compra.</small>
            </div>
            <div>
                <strong>📊 Monitoreo Dashboard</strong><br>
                <small style="color:#64748b">Revisa las ventas del día, alertas de stock bajo y créditos pendientes en tiempo real.</small>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
var tours = {
    caja: [
        {i: '🛒', t: 'Bienvenido a la Caja', d: 'Aquí realizas las ventas operativas del día a día. Puedes agregar ítems al carrito buscando por nombre o código.'},
        {i: '🔍', t: 'Buscador de Productos', d: 'Escribe el nombre o código en la barra superior. Si usas un lector óptico de código de barras, detectará los ítems al instante.'},
        {i: '🛒', t: 'Gestión del Carrito', d: 'Los productos agregados aparecen listados con su precio. Puedes ajustar la cantidad, precio o remover ítems fácilmente.'},
        {i: '💵', t: 'Conversión Automática', d: 'Los precios se calculan automáticamente tanto en Bolívares como en Divisas según la Tasa BCV configurada.'},
        {i: '💳', t: 'Proceso de Cobro (F10)', d: 'Presiona COBRAR para seleccionar el método de pago: Efectivo, Pago Móvil, Punto de Venta, Divisas o Crédito.'},
        {i: '📋', t: 'Menú Lateral Organizado', d: 'Desde la barra izquierda puedes navegar ágilmente a cualquier módulo del sistema sin perder el estado de tu caja.'}
    ],
    inventario: [
        {i: '📦', t: 'Gestión de Productos', d: 'Módulo central para agregar, modificar o deshabilitar artículos del inventario con sus respectivos precios y costos.'},
        {i: '📐', t: 'Variantes de Productos', d: 'Define especificaciones como Tallas, Colores o Presentaciones para un mismo producto con costos diferenciados.'},
        {i: '📅', t: 'Control de Lotes y Vencimientos', d: 'Lleva trazabilidad de fechas de caducidad y lotes de producción para evitar pérdidas de mercancía.'},
        {i: '📓', t: 'Historial Kárdex', d: 'Auditoría detallada de cada entrada y salida de stock (ventas, compras, ajustes manuales y devoluciones).'},
        {i: '📋', t: 'Inventario Físico', d: 'Realiza conteos periódicos de almacén y ajusta discrepancias de forma controlada.'}
    ],
    admin: [
        {i: '🔐', t: 'Usuarios y Accesos', d: 'Administra perfiles, contraseñas y claves PIN de cajeros para la apertura y cierre de turnos.'},
        {i: '🔑', t: 'Permisos Granulares', d: 'Define con exactitud a qué secciones o acciones sensibles (como anular ventas o ver reportes) tiene acceso cada rol.'},
        {i: '📊', t: 'Reportes y Analíticas', d: 'Visualiza gráficos sobre ganancias netas, productos más vendidos, horas pico e historial financiero.'},
        {i: '💾', t: 'Copias de Seguridad (Backups)', d: 'Descarga o programa un respaldo de tu base de datos para mantener tu información siempre a salvo.'},
        {i: '⚙️', t: 'Ajustes del Sistema', d: 'Personaliza los datos de tu empresa, impresoras de tickets, tasas de cambio y monedas de trabajo.'}
    ]
};

var ti = 0, ct = '';

function iniciarTour(t) {
    ti = 0;
    ct = t;
    mostrarPaso();
}

function mostrarPaso() {
    var s = tours[ct][ti];
    $('#ts-icon').text(s.i || '🎓');
    $('#ts-title').text((ti + 1) + '. ' + s.t);
    $('#ts-desc').text(s.d);
    
    $('#ts').addClass('on');
    $('#ov').addClass('on');
    
    var nb = $('#ts-next');
    if (ti >= tours[ct].length - 1) {
        nb.text('✅ Finalizar Tour').off('click').on('click', cerrarTour);
    } else {
        nb.text('Siguiente →').off('click').on('click', function() {
            ti++;
            mostrarPaso();
        });
    }
}

function cerrarTour() {
    $('#ts').removeClass('on');
    $('#ov').removeClass('on');
}
</script>

<?php include __DIR__ . '/footer.php'; ?>