<?php
$page_title = '❓ Centro de Ayuda · Ventrix';
session_start(); 
require_once 'conexion.php';

if (!isset($_SESSION['uid'])) { 
    header('Location: index.php'); 
    exit; 
}

$ayudas = [
    'caja' => [
        'titulo' => '🛒 Punto de Venta (Caja)',
        'desc' => 'Aquí realizas las ventas del día. Busca productos por nombre o código, agrégalos al carrito y cobra.',
        'pasos' => [
            'Escribe el nombre o código en el buscador',
            'El producto aparece en el carrito',
            'Ajusta cantidades o precios si es necesario',
            'Haz clic en COBRAR (o presiona F10)',
            'Elige el método de pago (Efectivo, Pago Móvil, Punto, etc.)',
            '¡Listo! La venta queda registrada e imprime ticket'
        ]
    ],
    'productos' => [
        'titulo' => '📦 Gestión de Productos',
        'desc' => 'Catálogo completo de tu inventario. Agrega, edita o elimina productos y controla existencias.',
        'pasos' => [
            'Usa el botón "+ Nuevo Producto" para agregar ítems',
            'Cada producto tiene código, nombre, costo y precio de venta',
            'El stock se descuenta automáticamente con cada venta',
            'Puedes importar o exportar catálogos completos desde Excel'
        ]
    ],
    'clientes' => [
        'titulo' => '👥 Clientes',
        'desc' => 'Base de datos de tus clientes. Registra datos de contacto, historial de compras y crédito.',
        'pasos' => [
            'Agrega clientes con su nombre, cédula o RIF y teléfono',
            'Asigna límite de crédito disponible si aplica',
            'Los puntos de fidelización se acumulan de forma automática'
        ]
    ],
    'creditos' => [
        'titulo' => '💳 Créditos y Cuentas por Cobrar',
        'desc' => 'Gestión de ventas a crédito, seguimiento de deudas y abonos.',
        'pasos' => [
            'Al momento de cobrar en caja, selecciona "Crédito" como método',
            'El cliente queda reflejado con saldo pendiente',
            'Registra abonos parciales o totales cuando el cliente realice un pago',
            'El crédito cambia a estado "Pagado" automáticamente al saldar'
        ]
    ],
    'cierre' => [
        'titulo' => '💵 Cierre de Caja (Arqueo)',
        'desc' => 'Al final del turno o del día, realiza el cuadre de ingresos en efectivo y digital.',
        'pasos' => [
            'Cuenta el efectivo físico guardado en la gaveta de caja',
            'Ingresa los montos contados por cada método de pago',
            'El sistema calcula diferencias o descuadres automáticamente',
            'Revisa los totales finales y confirma el cierre de turno'
        ]
    ],
    'reportes' => [
        'titulo' => '📊 Reportes y Métricas',
        'desc' => 'Analiza el rendimiento financiero, la utilidad y el movimiento de tu negocio.',
        'pasos' => [
            'Selecciona el tipo de reporte deseado (Ventas, Productos, Ganancias)',
            'Elige el rango de fechas que deseas analizar',
            'Filtra por categoría o cajero según tu necesidad',
            'Exporta la información en PDF, Excel o imprímela directamente'
        ]
    ],
    'backups' => [
        'titulo' => '💾 Respaldos de Base de Datos',
        'desc' => 'Protege la información contable e inventario. ¡Genera copias de seguridad regularmente!',
        'pasos' => [
            'Haz clic en el botón "Generar Backup"',
            'Descarga el archivo descargable (.sql)',
            'Guárdalo en un lugar seguro fuera del equipo (USB, nube o correo)',
            'En caso de emergencia o falla del equipo, restaura la base de datos'
        ]
    ],
];

$seccion = $_GET['s'] ?? 'caja';
$ayuda = $ayudas[$seccion] ?? $ayudas['caja'];
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
/* Estilos específicos para la ayuda */
.help-nav {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}
.help-nav a {
    padding: 10px 16px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    color: #334155;
    text-decoration: none;
    font-weight: 500;
    font-size: 14px;
    transition: all 0.2s;
}
.help-nav a:hover, .help-nav a.active {
    background: #2563eb;
    color: #ffffff;
    border-color: #2563eb;
}

.help-step {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 12px;
    padding: 10px 14px;
    background: #f8fafc;
    border-radius: 8px;
    border-left: 3px solid #2563eb;
}
.help-num {
    background: #2563eb;
    color: #fff;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: bold;
    flex-shrink: 0;
}

.help-faq details {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 12px 16px;
    margin-bottom: 10px;
    cursor: pointer;
}
.help-faq summary {
    font-weight: bold;
    color: #1e293b;
    outline: none;
}
.help-faq p {
    margin-top: 10px;
    margin-bottom: 0;
    color: #64748b;
    font-size: 14px;
    line-height: 1.5;
}
</style>

<div class="contenedor" style="max-width:100%">
    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">❓ Centro de Ayuda</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Navegación de Ayudas -->
    <div class="help-nav">
        <a href="?s=caja" class="<?=$seccion=='caja'?'active':''?>">🛒 Caja</a>
        <a href="?s=productos" class="<?=$seccion=='productos'?'active':''?>">📦 Productos</a>
        <a href="?s=clientes" class="<?=$seccion=='clientes'?'active':''?>">👥 Clientes</a>
        <a href="?s=creditos" class="<?=$seccion=='creditos'?'active':''?>">💳 Créditos</a>
        <a href="?s=cierre" class="<?=$seccion=='cierre'?'active':''?>">💵 Cierre</a>
        <a href="?s=reportes" class="<?=$seccion=='reportes'?'active':''?>">📊 Reportes</a>
        <a href="?s=backups" class="<?=$seccion=='backups'?'active':''?>">💾 Backups</a>
    </div>

    <!-- Tarjeta de Guía Contextual -->
    <div class="stat-card mb-20" style="padding:25px;">
        <h3 style="margin-top:0; margin-bottom:10px; color:#1e293b;"><?=$ayuda['titulo']?></h3>
        <p style="color:#64748b; margin-bottom:20px; font-size:15px;"><?=$ayuda['desc']?></p>
        
        <h4 style="margin-top:15px; margin-bottom:15px; color:#2563eb;">📝 Paso a paso:</h4>
        <div style="display:flex; flex-direction:column; gap:8px;">
            <?php foreach($ayuda['pasos'] as $idx => $paso): ?>
            <div class="help-step">
                <div class="help-num"><?=$idx + 1?></div>
                <div style="color:#334155; font-size:14px;"><?=$paso?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Preguntas Frecuentes -->
    <div class="stat-card mb-20" style="padding:25px;">
        <h3 style="margin-top:0; margin-bottom:15px; border-bottom:1px solid #eee; padding-bottom:10px;">❓ Preguntas Frecuentes</h3>
        <div class="help-faq">
            <details>
                <summary>¿Cómo agrego un producto rápido en caja?</summary>
                <p>En la caja, escribe el nombre o código en el buscador y presiona Enter. Si tienes lector de código de barras conectado, solo escanea el producto directamente.</p>
            </details>
            <details>
                <summary>¿Cómo cambio la tasa del dólar / divisa?</summary>
                <p>En la barra superior de la caja verás el campo Tasa BCV. Puedes editarlo manualmente al instante o ingresar en Ajustes para fijar una tasa predeterminada.</p>
            </details>
            <details>
                <summary>¿Qué hago si un cajero olvida su PIN?</summary>
                <p>Solo un usuario Administrador puede restablecer o modificar PINs. Ve a Usuarios > selecciona el usuario > edita el PIN. Claves iniciales por defecto: Admin=1234, Cajero=0000.</p>
            </details>
            <details>
                <summary>¿Cómo anulo una venta realizada por error?</summary>
                <p>Ve a Historial de Ventas, ubica la factura correspondiente y presiona "Anular". Ingresa el motivo y confirma; el stock de productos volverá automáticamente al inventario.</p>
            </details>
            <details>
                <summary>¿Cada cuánto debo realizar una copia de seguridad (backup)?</summary>
                <p>Recomendamos realizar un backup diario al finalizar la jornada. Ve a Sistema > Backups, genera la copia y guárdala preferiblemente en un pendrive o la nube.</p>
            </details>
            <details>
                <summary>¿Puedo utilizar Ventrix sin conexión a internet?</summary>
                <p>¡Sí! Ventrix funciona 100% de manera local en tu servidor XAMPP. Únicamente requerirás internet si deseas actualizar la Tasa BCV de forma automatizada o enviar comprobantes por WhatsApp.</p>
            </details>
        </div>
    </div>

    <!-- Banner Tour -->
    <div class="stat-card" style="text-align:center; padding:20px;">
        <p style="font-size:15px; color:#64748b; margin-top:0; margin-bottom:12px;">¿Prefieres una guía visual guiada paso a paso?</p>
        <a href="tour.php" class="btn btn-blue">🎓 Hacer Tour Interactivo</a>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>