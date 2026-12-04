<?php
/**
 * Ventrix v7.3 — Sidebar Izquierdo Responsive
 * Incluir en cada página: require_once 'sidebar.php';
 */
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($conexion)) require_once __DIR__.'/conexion.php';

// Caché de sesión para evitar consultas repetitivas a la BD
if (!isset($_SESSION['negocio_nombre'])) {
    $_SESSION['negocio_nombre'] = $conexion->query("SELECT nombre_negocio FROM config LIMIT 1")->fetch()['nombre_negocio'] ?? 'Ventrix';
}

$negocio = $negocio ?? $_SESSION['negocio_nombre'];
$tasa = $tasa ?? obtenerTasa();
$esAdmin = $esAdmin ?? (($USUARIO['rol'] ?? $_SESSION['urol'] ?? '') === 'admin');
$U = $USUARIO ?? ['nombre' => $_SESSION['uname'] ?? 'Usuario', 'rol' => $_SESSION['urol'] ?? 'cajero'];
$current_page = basename($_SERVER['PHP_SELF']);

// Contador de notificaciones no leídas (v7.3)
$notifCount = 0;
try {
    if (isset($_SESSION['uid'])) {
        $uidNotif = intval($_SESSION['uid']);
        $notifCount = intval($conexion->query("SELECT COUNT(*) FROM notificaciones WHERE (usuario_id IS NULL OR usuario_id = $uidNotif) AND leida = 0")->fetchColumn());
    }
} catch (Exception $e) { $notifCount = 0; }
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?php echo obtenerCSRFToken(); ?>">
<title><?php echo htmlspecialchars($negocio); ?> · <?php echo $page_title ?? 'Ventrix'; ?></title>
<link rel="stylesheet" href="estilos.css">
<style>
  .sidebar *, .sidebar-sub, .sidebar-group { transition: none !important; animation: none !important; }
  .sidebar-sub { display: none; }
  .sidebar-group.open > .sidebar-sub { display: block; }
</style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <span class="sidebar-logo">⚡</span>
    <span class="sidebar-name"><?php echo htmlspecialchars($negocio); ?></span>
  </div>
  
  <nav class="sidebar-nav">
    <a href="notificaciones.php" class="sidebar-link <?php echo $current_page=='notificaciones.php'?'active':''; ?>">
      <span class="sidebar-icon">🔔</span> Notificaciones <?php if($notifCount>0):?><span class="badge badge-red" style="font-size:9px;padding:2px 6px;border-radius:10px;background:#e94560"><?=$notifCount?></span><?php endif;?>
    </a>
    <a href="index.php" class="sidebar-link <?php echo $current_page=='index.php'?'active':''; ?>">
      <span class="sidebar-icon">🛒</span> Caja Registradora
    </a>
        <div class="sidebar-group">
      <button class="sidebar-group-btn" onclick="this.parentElement.classList.toggle('open')">
        <span class="sidebar-icon">📦</span> Principal <span class="sidebar-arrow">▾</span>
      </button>
      <div class="sidebar-sub">
        <a href="productos.php">📋 Productos</a>
        <a href="formulario_producto.php">➕ Nuevo Producto</a>
       <a href="creditos.php">💳 Créditos</a>
        <a href="mermas.php">🗑️ Mermas</a>
        <a href="reportes.php">📊 Reportes</a>
        <a href="gastos.php">💸 Gastos/Caja Chica</a>
         <a href="dashboard.php">📊 Dashboard</a>
      </div>
    </div>




    <div class="sidebar-group <?php echo (strpos($current_page, 'cotizaciones')!==false || strpos($current_page, 'devoluciones')!==false || strpos($current_page, 'creditos')!==false || strpos($current_page, 'apartados')!==false || strpos($current_page, 'ventas_hist')!==false || strpos($current_page, 'cierre_caja')!==false) ? 'open' : ''; ?>">
      <button class="sidebar-group-btn" onclick="this.parentElement.classList.toggle('open')">
        <span class="sidebar-icon">📋</span> Ventas <span class="sidebar-arrow">▾</span>
      </button>
      <div class="sidebar-sub">
        <a href="cotizaciones.php">📋 Cotizaciones</a>
        <a href="devoluciones.php">🔄 Devoluciones</a>
        <a href="creditos.php">💳 Créditos</a>
        <a href="apartados.php">📌 Apartados</a>
        <a href="ventas_historial.php">📜 Historial</a>
        <a href="cierre_caja.php">💵 Cierre Caja</a>
        <a href="cajas_simultaneas.php">💵 Cajas Activas</a>
        <a href="conciliacion_bancaria.php">🏦 Conciliación</a>
      </div>
    </div>
    
    <div class="sidebar-group">
      <button class="sidebar-group-btn" onclick="this.parentElement.classList.toggle('open')">
        <span class="sidebar-icon">📦</span> Inventario <span class="sidebar-arrow">▾</span>
      </button>
      <div class="sidebar-sub">
        <a href="productos.php">📋 Productos</a>
        <a href="categorias.php">🏷️ Categorías</a>
        <a href="variantes.php">📐 Variantes</a>
        <a href="formulario_producto.php">➕ Nuevo Producto</a>
        <a href="etiquetas.php">🖨️ Etiquetas</a>
        <a href="kardex.php">📓 Kárdex</a>
        <a href="lotes.php">📅 Lotes/Venc.</a>
        <a href="inventario_fisico.php">📦 Inv. Físico</a>
        <a href="almacenes.php">🏪 Almacenes</a>
        <a href="mermas.php">🗑️ Mermas</a>
      </div>
    </div>
    
    <div class="sidebar-group">
      <button class="sidebar-group-btn" onclick="this.parentElement.classList.toggle('open')">
        <span class="sidebar-icon">👥</span> Clientes <span class="sidebar-arrow">▾</span>
      </button>
      <div class="sidebar-sub">
        <a href="clientes.php">👤 Clientes</a>
        <a href="precios_cliente.php">💲 Precios Especiales</a>
        <a href="fidelizacion.php">⭐ Fidelización</a>
        <a href="gift_cards.php">🎁 Gift Cards</a>
        <a href="estado_cuenta_pdf.php">📄 Estado Cuenta</a>
      </div>
    </div>
    
    <div class="sidebar-group">
      <button class="sidebar-group-btn" onclick="this.parentElement.classList.toggle('open')">
        <span class="sidebar-icon">📥</span> Compras <span class="sidebar-arrow">▾</span>
      </button>
      <div class="sidebar-sub">
        <a href="proveedores.php">🏭 Proveedores</a>
        <a href="compras.php">📥 Compras</a>
        <a href="ordenes_compra.php">📦 Órdenes Compra</a>
        <a href="cuentas_pagar.php">📋 Cuentas x Pagar</a>
        <a href="importar_excel.php">📤 Importar Excel</a>
      </div>
    </div>
    
    <?php if ($esAdmin): ?>
    <div class="sidebar-group">
      <button class="sidebar-group-btn" onclick="this.parentElement.classList.toggle('open')">
        <span class="sidebar-icon">💰</span> Finanzas <span class="sidebar-arrow">▾</span>
      </button>
      <div class="sidebar-sub">
        <a href="dashboard.php">📊 Dashboard</a>
        <a href="reportes.php">📊 Reportes</a>
        <a href="reportes_avanzados.php">📈 Reportes Avanz.</a>
        <a href="gastos.php">💸 Gastos/Caja Chica</a>
        <a href="comisiones.php">💵 Comisiones</a>
        <a href="metas.php">🎯 Metas Ventas</a>
        <a href="descuentos.php">🏷️ Descuentos</a>
        <a href="programacion_precios.php">🏷️ Ofertas</a>
        <a href="impuestos.php">🧮 Impuestos</a>
        <a href="series_facturacion.php">🧾 Series Fiscales</a>
      </div>
    </div>
    
    <div class="sidebar-group">
      <button class="sidebar-group-btn" onclick="this.parentElement.classList.toggle('open')">
        <span class="sidebar-icon">⚙️</span> Sistema <span class="sidebar-arrow">▾</span>
      </button>
      <div class="sidebar-sub">
        <a href="usuarios.php">🔐 Usuarios</a>
        <a href="permisos_granulares.php">🔑 Permisos</a>
        <a href="2fa.php">🔒 2FA</a>
        <a href="bitacora.php">📝 Bitácora</a>
        <a href="backups.php">💾 Backups</a>
        <a href="ajustes.php">⚙️ Ajustes</a>
      <!-- <a href="admin_bd.php">🗄️ Base de Datos</a> -->
      </div>
    </div>
    <?php endif; ?>
    
    <div class="sidebar-group">
      <button class="sidebar-group-btn" onclick="this.parentElement.classList.toggle('open')">
        <span class="sidebar-icon">🔌</span> Extras <span class="sidebar-arrow">▾</span>
      </button>
      <div class="sidebar-sub">
        <a href="whatsapp.php">💬 WhatsApp</a>
        <a href="catalogo_digital.php" target="_blank">🛍️ Catálogo</a>
        <a href="pasarelas_pago.php">💳 Pagos</a>
        <a href="delivery.php">🚚 Delivery</a>
        <a href="qr_factura.php">🔲 QR Facturas</a>
        <a href="ticket_termico.php">🖨️ Ticket</a>
        <a href="encuestas.php">📋 Encuestas</a>
        <a href="alertas_inteligentes.php">🔔 Alertas</a>
        <a href="heatmap.php">🔥 Horas Pico</a>
        <a href="libros_iva.php">📋 Libros IVA</a>
        <a href="busqueda_voz.php">🎤 Voz</a>
        <a href="ayuda.php">❓ Ayuda</a>
        <a href="tour.php">🎓 Tour</a>
      </div>
    </div>
    <a href="#" onclick="lockSession()" class="sidebar-link">
      <span class="sidebar-icon">🔒</span> Bloquear Sesión
    </a>
  </nav>
  
  <div style="padding:8px 16px;display:flex;align-items:center;justify-content:center;gap:8px;border-top:1px solid var(--border-subtle)">
    <span>🌙</span>
    <label class="theme-switch">
      <input type="checkbox" id="dark-mode-toggle" onchange="toggleDarkMode()" checked>
      <span class="theme-slider"></span>
    </label>
    <span>☀️</span>
  </div>
  <div style="padding:4px 16px 8px;display:flex;align-items:center;justify-content:center;gap:6px">
    <span style="font-size:9px;color:var(--text-muted)">Tema:</span>
    <span onclick="VentrixTheme.apply('purple')" style="cursor:pointer;width:14px;height:14px;border-radius:50%;background:#7c6ff7;display:inline-block" title="Púrpura"></span>
    <span onclick="VentrixTheme.apply('blue')" style="cursor:pointer;width:14px;height:14px;border-radius:50%;background:#3b82f6;display:inline-block" title="Azul"></span>
    <span onclick="VentrixTheme.apply('green')" style="cursor:pointer;width:14px;height:14px;border-radius:50%;background:#22c55e;display:inline-block" title="Verde"></span>
    <span onclick="VentrixTheme.apply('orange')" style="cursor:pointer;width:14px;height:14px;border-radius:50%;background:#f97316;display:inline-block" title="Naranja"></span>
    <span onclick="VentrixTheme.apply('pink')" style="cursor:pointer;width:14px;height:14px;border-radius:50%;background:#ec4899;display:inline-block" title="Rosa"></span>
    <span onclick="VentrixTheme.apply('teal')" style="cursor:pointer;width:14px;height:14px;border-radius:50%;background:#14b8a6;display:inline-block" title="Verde Azulado"></span>
  </div>
  <div class="sidebar-footer">
    <div class="sidebar-tasa" style="margin-bottom:8px">
      <input style="background-color: black;font-weight:900;font-family:JetBrains Mono,monospace" type="number" id="tasa-dolar" step="0.001" value="<?php echo number_format($tasa, 3, '.', ''); ?>">
      <button id="btn-sync-bcv" class="btn btn-sm btn-blue" data-loading-label="Sincronizando tasa BCV…" title="Sincronizar BCV" style="min-width:48px">🔄 BCV</button>
    </div>
    <script>
    // Auto-guardar tasa al cambiar
    document.addEventListener('DOMContentLoaded',function(){
      var t=document.getElementById('tasa-dolar');
      if(t){
        t.addEventListener('change',function(){
          var v=parseFloat(this.value);
          if(v>0){
            var fd=new FormData();
            fd.append('accion','tasa');fd.append('tasa',v);
            fd.append('csrf_token',document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
            fetch('index.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(d){
              if(d.success) console.log('Tasa actualizada: '+v);
            });
          }
        });
      }
    });
    </script>
    <div class="sidebar-user">
      <span class="sidebar-user-avatar">👤</span>
      <div class="sidebar-user-info">
        <strong><?php echo htmlspecialchars($U['nombre']); ?></strong>
        <small class="badge <?php echo $esAdmin?'badge-admin':'badge-cajero'; ?>"><?php echo $esAdmin?'Admin':'Cajero'; ?></small>
      </div>
      <a href="?logout=1" class="sidebar-logout" title="Cerrar sesión" onclick="return confirm('¿Cerrar sesión?')">🚪</a>
    </div>
    <div style="text-align:center;font-size:9px;opacity:.3;margin-top:6px">v7.3 — Ventrix</div>
  </div>
</aside>

<!-- MOBILE OVERLAY -->
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<!-- HAMBURGER BUTTON (mobile) -->
<button class="sidebar-toggle" id="sidebar-toggle" onclick="toggleSidebar()" aria-label="Menú">
  <span></span><span></span><span></span>
</button>

<!-- MAIN CONTENT WRAPPER -->
<script>
(function(){
  var h=new Date().getHours();
  if(!localStorage.getItem("ventrix_theme")){
    var a=h>=6&&h<18?"light":"dark";
    document.documentElement.classList.toggle("light-mode",a==="light");
    var toggle=document.getElementById("dark-mode-toggle");
    if(toggle) toggle.checked=a!=="light";
    localStorage.setItem("ventrix_theme",a);
  }
  var s=localStorage.getItem("ventrix_theme");
  if(s==="light"){
    document.documentElement.classList.add("light-mode");
    var toggle=document.getElementById("dark-mode-toggle");
    if(toggle) toggle.checked=false;
  }
})();
function toggleDarkMode(){
  var toggle=document.getElementById("dark-mode-toggle");
  var l=!toggle.checked;
  document.documentElement.classList.toggle("light-mode",l);
  localStorage.setItem("ventrix_theme",l?"light":"dark");
}
</script>
<main class="main-content" id="main-content">
<!-- Pops de notificaciones globales -->
<div id="notif-pop-container" style="position:fixed;top:70px;right:16px;z-index:9999;display:flex;flex-direction:column;gap:8px;max-width:380px"></div>
<script>
(function(){
  function fetchNotifs(){
    var now = Date.now();
    var lastNotifTime = parseInt(localStorage.getItem('ventrix_last_notif_pop') || '0', 10);
    var cooldown = 10800000; // 3 horas en milisegundos (3 * 60 * 60 * 1000)

    fetch('obtener_metricas.php?t=notifs&_=' + now)
      .then(function(r){ return r.json(); })
      .then(function(d){
        if(d.alertas && d.alertas.length){
          // Comprobar si ya transcurrieron más de 3 horas desde los últimos pops
          if((now - lastNotifTime) > cooldown){
            localStorage.setItem('ventrix_last_notif_pop', now.toString());
            d.alertas.forEach(function(a, i){
              setTimeout(function(){
                var c = document.getElementById('notif-pop-container');
                if(!c) return;
                var p = document.createElement('div');
                p.style.cssText = 'background:var(--bg-card);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);border:1px solid ' + (a.urgente ? '#f87171' : 'var(--accent)') + ';border-radius:12px;padding:12px 16px;box-shadow:0 8px 32px rgba(0,0,0,.4);animation:notifSlide .3s ease;cursor:pointer;font-size:12px;color:var(--text-primary);max-width:350px';
                p.innerHTML = '<strong>' + (a.urgente ? '🚨 ' : '') + a.titulo + '</strong><p style="margin:4px 0 0;color:var(--text-muted);font-size:11px">' + a.msg + '</p>';
                p.onclick = function(){
                  p.style.animation = 'notifOut .3s ease forwards';
                  setTimeout(function(){ p.remove(); }, 300);
                };
                c.appendChild(p);
                setTimeout(function(){
                  if(p.parentNode){
                    p.style.animation = 'notifOut .3s ease forwards';
                    setTimeout(function(){ if(p.parentNode) p.remove(); }, 300);
                  }
                }, 8000);
              }, i * 1200);
            });
          }
        }
      }).catch(function(){});
  }
  fetchNotifs();
})();
</script>
<style>@keyframes notifSlide{from{transform:translateX(100%);opacity:0}to{transform:translateX(0);opacity:1}}@keyframes notifOut{from{transform:translateX(0);opacity:1}to{transform:translateX(100%);opacity:0}}</style>