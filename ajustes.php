<?php
$page_title = '⚙️ Ajustes Globales · Ventrix';
session_start(); 
error_reporting(E_ALL); 
ini_set('display_errors', 0);

require_once __DIR__ . '/conexion.php';

if (!isset($_SESSION['usuario_id']) && !isset($_SESSION['uid'])) { 
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.00;
$esAdmin = (($_SESSION['urol'] ?? $_SESSION['usuario_rol'] ?? '') === 'admin');

if (!$esAdmin) { 
    header('Location: index.php'); 
    exit; 
}
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
.tema-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(80px, 1fr));
    gap: 10px;
    margin-top: 10px;
}
.tema-card {
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 8px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
}
.tema-card:hover, .tema-card.activo {
    border-color: #2563eb;
    box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
}
.tema-preview {
    height: 35px;
    border-radius: 6px;
    margin-bottom: 6px;
    border: 1px solid #cbd5e1;
}
</style>

<div class="contenedor" style="max-width:1100px">
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">⚙️ Configuración Global del Sistema</h2>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px">
        <button onclick="optimizarBD()" class="btn btn-sm btn-blue">🗜️ Optimizar BD</button>
        <button onclick="backupManual()" class="btn btn-sm">💾 Backup Manual</button>
        <a href="backups.php" class="btn btn-sm btn-purple">📋 Gestionar Backups</a>
    </div>
    <script>
    function optimizarBD(){if(!confirm('¿Optimizar todas las tablas?'))return;
      fetch('guardar_ajustes.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'accion=optimizar_bd'})
      .then(r=>r.json()).then(d=>alert(d.success?'✅ '+d.message:'❌ '+d.message))}
    function backupManual(){if(!confirm('¿Crear backup ahora?'))return;
      fetch('guardar_ajustes.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'accion=backup_manual'})
      .then(r=>r.json()).then(d=>alert(d.success?'✅ Backup: '+d.nombre:'❌ '+d.message))}
    </script>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Barra de Estado / Notificaciones Dinámicas -->
    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <div class="grid-2" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(450px, 1fr)); gap:20px;">
        <!-- DATOS DEL NEGOCIO -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">🏪 Datos del Negocio</h3>
            <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px">
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Nombre Comercial:</label>
                    <input type="text" id="input-nombre" class="form-control" style="width:100%; box-sizing:border-box;">
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">RIF / Documento Fiscal:</label>
                    <input type="text" id="input-rif" class="form-control" style="width:100%; box-sizing:border-box;">
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Teléfono Contacto:</label>
                    <input type="text" id="input-telefono" class="form-control" style="width:100%; box-sizing:border-box;">
                </div>
            </div>
        </div>

        <!-- DATOS PAGO MÓVIL (QR) -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">📱 Datos Pago Móvil (QR)</h3>
            <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px">
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Banco Emisor:</label>
                    <input type="text" id="input-pm-banco" class="form-control" placeholder="Ej: Banesco / 0134" style="width:100%; box-sizing:border-box;">
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Cédula / RIF Asociado:</label>
                    <input type="text" id="input-pm-cedula" class="form-control" placeholder="Ej: V-12345678" style="width:100%; box-sizing:border-box;">
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Teléfono Registrado:</label>
                    <input type="text" id="input-pm-telefono" class="form-control" placeholder="Ej: 04121234567" style="width:100%; box-sizing:border-box;">
                </div>
            </div>
        </div>

        <!-- TASA E IMPUESTOS -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">⚖️ Tasa e Impuestos</h3>
            <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px">
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Tasa del Dólar (Bs.):</label>
                    <input type="number" id="input-tasa" class="form-control" step="0.001" style="width:100%; box-sizing:border-box;">
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Moneda Principal:</label>
                    <select id="select-moneda" class="form-control" style="width:100%; box-sizing:border-box;">
                        <option value="VES">Bolívares (VES)</option>
                        <option value="USD">Dólares (USD)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Alerta Stock Crítico:</label>
                    <input type="number" id="input-stock" class="form-control" min="1" style="width:100%; box-sizing:border-box;">
                </div>

                <hr style="border:none; border-top:1px solid #e2e8f0; margin:5px 0;">
                
                <label style="display:flex; align-items:center; gap:8px; font-size:13px; font-weight:bold; color:#334155; cursor:pointer;">
                    <input type="checkbox" id="check-iva"> Activar IVA en Facturas
                </label>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">% Impuesto (IVA):</label>
                    <input type="number" id="input-iva" class="form-control" step="0.01" style="width:100%; box-sizing:border-box;">
                </div>

                <hr style="border:none; border-top:1px solid #e2e8f0; margin:5px 0;">

                <label style="display:flex; align-items:center; gap:8px; font-size:13px; font-weight:bold; color:#334155; cursor:pointer;">
                    <input type="checkbox" id="check-recargo"> Activar Recargo sobre Precio de Venta
                </label>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">% Recargo Adicional:</label>
                    <input type="number" id="input-recargo" class="form-control" step="0.01" placeholder="0.00" style="width:100%; box-sizing:border-box;">
                    <small style="color:#64748b; font-size:11px">Este % se suma al precio de venta de cada producto.</small>
                </div>

                <hr style="border:none; border-top:1px solid #e2e8f0; margin:5px 0;">

                <label style="display:flex; align-items:center; gap:8px; font-size:13px; font-weight:bold; color:#334155; cursor:pointer;">
                    <input type="checkbox" id="check-puntos"> 🌟 Activar Programa de Puntos
                </label>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Puntos por cada $ gastado:</label>
                    <input type="number" id="input-puntos-pd" class="form-control" step="0.01" value="1" style="width:100%; box-sizing:border-box;">
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Valor de cada punto (Bs.):</label>
                    <input type="number" id="input-puntos-vbs" class="form-control" step="0.01" value="1" style="width:100%; box-sizing:border-box;">
                </div>

                <hr style="border:none; border-top:1px solid #e2e8f0; margin:5px 0;">

                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">🖨️ Formato Impresora Térmica:</label>
                    <select id="input-impresora" class="form-control" style="width:100%; box-sizing:border-box;">
                        <option value="80mm">80mm (Papel ancho estándar)</option>
                        <option value="58mm">58mm (Papel angosto)</option>
                        <option value="A4">A4 (Impresora convencional / Oficio)</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- APARIENCIA -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">🎨 Apariencia y Personalización</h3>
            <div style="margin-top:14px">
                <p style="font-size:12px; font-weight:bold; color:#475569; margin-bottom:6px">Temas Predefinidos</p>
                <div class="tema-grid" id="tema-grid"></div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:14px">
                    <div class="form-group">
                        <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Color Fondo:</label>
                        <input type="color" id="color-fondo" style="width:100%; height:40px; border:1px solid #cbd5e1; border-radius:6px; cursor:pointer;">
                    </div>
                    <div class="form-group">
                        <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Color Texto:</label>
                        <input type="color" id="color-texto" style="width:100%; height:40px; border:1px solid #cbd5e1; border-radius:6px; cursor:pointer;">
                    </div>
                </div>
                <div class="form-group" style="margin-top:12px">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">URL Imagen Fondo:</label>
                    <input type="text" id="input-imagen" class="form-control" placeholder="https://..." style="width:100%; box-sizing:border-box;">
                </div>
            </div>
        </div>

        <!-- FACTURA Y MENSAJES -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">🖨️ Factura y Mensajería</h3>
            <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px">
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Pie de Factura:</label>
                    <textarea id="textarea-pie" class="form-control" rows="2" style="width:100%; box-sizing:border-box;">Gracias por su compra.</textarea>
                </div>
                <div class="form-group">
                    <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Plantilla WhatsApp Cobranza:</label>
                    <textarea id="textarea-wp" class="form-control" rows="2" style="width:100%; box-sizing:border-box;">Hola {NOMBRE}, saldo: Bs.{DEUDA}</textarea>
                </div>
            </div>
        </div>

        <!-- RESPALDO DE SEGURIDAD -->
        <div class="stat-card" style="padding:20px;">
            <h3 style="margin-top:0; color:#1e293b;">💾 Copia de Seguridad Rápida</h3>
            <div style="margin-top:14px">
                <p style="font-size:13px; color:#64748b; margin-bottom:12px">Descarga directa de un respaldo estructurado SQL con la información total del sistema.</p>
                <button onclick="descargarBackup(event)" class="btn btn-blue">📥 Descargar Backup (.sql)</button>
                <span id="backup-status" style="margin-left:10px; font-size:12px; font-weight:bold;"></span>
            </div>
        </div>
    </div>

    <!-- BOTÓN DE GUARDADO PRINCIPAL -->
    <div style="margin-top:20px; margin-bottom:30px;">
        <button id="btn-guardar" class="btn btn-green btn-block" style="width:100%; padding:14px; font-size:16px;">💾 Guardar Todos los Ajustes</button>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
var TEMAS = [
    {nombre:'Claro', bg:'#f0f2f5', fg:'#323232', preview:'#f0f2f5'},
    {nombre:'Oscuro', bg:'#1a1a2e', fg:'#e0e0e0', preview:'#1a1a2e'},
    {nombre:'Verde', bg:'#e8f5e9', fg:'#1b5e20', preview:'#e8f5e9'},
    {nombre:'Azul', bg:'#e3f2fd', fg:'#0d47a1', preview:'#e3f2fd'},
    {nombre:'Morado', bg:'#f3e5f5', fg:'#4a148c', preview:'#f3e5f5'},
    {nombre:'Negro', bg:'#121212', fg:'#ffffff', preview:'#121212'}
];

function showMsg(text, type) {
    var msgDiv = document.getElementById('status-msg');
    msgDiv.textContent = text;
    msgDiv.style.display = 'block';
    msgDiv.style.background = (type === 'success') ? '#f0fdf4' : '#fef2f2';
    msgDiv.style.color = (type === 'success') ? '#15803d' : '#b91c1c';
    msgDiv.style.border = '1px solid ' + ((type === 'success') ? '#bbf7d0' : '#fecaca');
    window.scrollTo({ top: 0, behavior: 'smooth' });
    setTimeout(function() { msgDiv.style.display = 'none'; }, 4000);
}

function renderTemas(temaActivo) {
    var grid = document.getElementById('tema-grid');
    grid.innerHTML = TEMAS.map(function(t, i) {
        var activo = (t.bg === temaActivo.bg && t.fg === temaActivo.fg) ? ' activo' : '';
        return '<div class="tema-card'+activo+'" onclick="aplicarTema('+i+')">'+
            '<div class="tema-preview" style="background:'+t.preview+';display:flex;align-items:center;justify-content:center;color:'+t.fg+';font-size:10px;font-weight:700">'+t.nombre+'</div>'+
            '<div style="font-size:11px;font-weight:700;color:#334155">'+t.nombre+'</div>'+
        '</div>';
    }).join('');
}

function aplicarTema(i) {
    var t = TEMAS[i];
    document.getElementById('color-fondo').value = t.bg;
    document.getElementById('color-texto').value = t.fg;
    document.body.style.background = t.bg;
    document.body.style.color = t.fg;
    renderTemas({bg:t.bg, fg:t.fg});
}

// CARGAR AJUSTES DE LA BD
fetch('obtener_ajustes.php?_=' + Date.now()).then(r => r.json()).then(d => {
    if(d.success){
        var a = d.ajustes;
        document.getElementById('input-tasa').value = a.tasa_cambio || '';
        document.getElementById('select-moneda').value = a.moneda_defecto || 'VES';
        document.getElementById('check-iva').checked = parseInt(a.cobrar_iva) === 1;
        document.getElementById('input-iva').value = a.impuesto_iva || '';
        document.getElementById('check-recargo').checked = parseInt(a.recargo_activo) === 1;
        document.getElementById('input-recargo').value = a.recargo_pct || '';
        document.getElementById('input-stock').value = a.stock_critico || '';
        document.getElementById('input-nombre').value = a.nombre_negocio || '';
        document.getElementById('input-rif').value = a.rif_negocio || '';
        document.getElementById('input-telefono').value = a.telefono_negocio || '';
        
        // Cargar campos de Pago Móvil
        document.getElementById('input-pm-banco').value = a.pago_movil_banco || '';
        document.getElementById('input-pm-cedula').value = a.pago_movil_cedula || '';
        document.getElementById('input-pm-telefono').value = a.pago_movil_telefono || '';
        
        document.getElementById('textarea-pie').value = a.pie_factura || '';
        document.getElementById('textarea-wp').value = a.mensaje_whatsapp || '';
        document.getElementById('color-fondo').value = a.color_fondo || '#f0f2f5';
        document.getElementById('color-texto').value = a.color_texto || '#323232';
        document.getElementById('input-imagen').value = a.imagen_fondo || '';
        document.getElementById('check-puntos').checked = parseInt(a.puntos_activo || 0) === 1;
        document.getElementById('input-puntos-pd').value = a.puntos_por_dolar || 1;
        document.getElementById('input-puntos-vbs').value = a.puntos_valor_bs || 1;
        var iimp = document.getElementById('input-impresora'); 
        if(iimp) iimp.value = a.tema_impresora || '80mm';
        
        renderTemas({bg: a.color_fondo || '#f0f2f5', fg: a.color_texto || '#323232'});
    }
});

// GUARDAR AJUSTES
document.getElementById('btn-guardar').addEventListener('click', function(){
    var fd = new FormData();
    fd.append('tasa', document.getElementById('input-tasa').value);
    fd.append('moneda_defecto', document.getElementById('select-moneda').value);
    fd.append('cobrar_iva', document.getElementById('check-iva').checked ? '1' : '0');
    fd.append('impuesto_iva', document.getElementById('input-iva').value);
    fd.append('recargo_activo', document.getElementById('check-recargo').checked ? '1' : '0');
    fd.append('recargo_pct', document.getElementById('input-recargo').value);
    fd.append('stock_critico', document.getElementById('input-stock').value);
    fd.append('nombre_negocio', document.getElementById('input-nombre').value);
    fd.append('rif_negocio', document.getElementById('input-rif').value);
    fd.append('telefono_negocio', document.getElementById('input-telefono').value);
    
    // Guardar campos de Pago Móvil
    fd.append('pago_movil_banco', document.getElementById('input-pm-banco').value);
    fd.append('pago_movil_cedula', document.getElementById('input-pm-cedula').value);
    fd.append('pago_movil_telefono', document.getElementById('input-pm-telefono').value);
    
    fd.append('pie_factura', document.getElementById('textarea-pie').value);
    fd.append('mensaje_whatsapp', document.getElementById('textarea-wp').value);
    fd.append('color_fondo', document.getElementById('color-fondo').value);
    fd.append('color_texto', document.getElementById('color-texto').value);
    fd.append('imagen_fondo', document.getElementById('input-imagen').value);
    fd.append('puntos_activo', document.getElementById('check-puntos').checked ? '1' : '0');
    fd.append('puntos_por_dolar', document.getElementById('input-puntos-pd').value);
    fd.append('puntos_valor_bs', document.getElementById('input-puntos-vbs').value);
    fd.append('tema_impresora', document.getElementById('input-impresora').value);

    fetch('guardar_ajustes.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if(d.success){ 
            showMsg('✅ Configuración guardada exitosamente.', 'success'); 
        } else {
            showMsg('❌ Error al guardar: ' + (d.message || ''), 'error');
        }
    })
    .catch(() => {
        showMsg('❌ Error de conexión al guardar los ajustes.', 'error');
    });
});

async function descargarBackup(e){
    var btn = e.target, s = document.getElementById('backup-status');
    btn.disabled = true; 
    s.style.color = '#0284c7';
    s.textContent = 'Generando...';
    try {
        var r = await fetch('backup_db.php');
        if(!r.ok) throw new Error();
        var blob = await r.blob(), a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'backup_' + new Date().toISOString().slice(0,10) + '.sql';
        a.click();
        s.style.color = '#16a34a';
        s.textContent = '✅ Descargado';
    } catch(err) { 
        s.style.color = '#dc2626';
        s.textContent = '❌ Error'; 
    }
    btn.disabled = false;
    setTimeout(() => { s.textContent = ''; }, 5000);
}
</script>

<?php include __DIR__ . '/footer.php'; ?>