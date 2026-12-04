// ──────────────────────────────────────────────────────────────────────
// FIX: No sobreescribir valores inyectados por PHP (index.php).
// Antes: estas 5 líneas machacaban window._recargoActivo/Pct/ivaAdmin
//        que ya venían definidos desde PHP con <?php echo json_encode(...) ?>.
// Ahora: solo aplicamos defaults si no están definidos todavía.
// ──────────────────────────────────────────────────────────────────────
window._recargoActivo = (typeof window._recargoActivo === 'undefined') ? false : window._recargoActivo;
window._recargoPct    = (typeof window._recargoPct    === 'undefined') ? 0     : window._recargoPct;
window._ivaActivo     = (typeof window._ivaActivo     === 'undefined') ? false : window._ivaActivo;
window._esAdmin       = (typeof window._esAdmin       === 'undefined') ? false : window._esAdmin;
window._ivaPct        = (typeof window._ivaPct        === 'undefined') ? 16    : window._ivaPct;

function escapeHtml(str) {
  return String(str ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

function toast(msg, tipo) {
  var icons = { ok: '✅', err: '❌', warn: '⚠️', info: 'ℹ️' };
  var cont = document.getElementById('toast-container');
  if (!cont) { cont = document.createElement('div'); cont.id = 'toast-container'; cont.className = 'toast-container'; document.body.appendChild(cont); }
  var t = document.createElement('div');
  t.className = 'toast toast-' + ({ ok: 'green', err: 'red', warn: 'yellow', info: 'blue' }[tipo] || 'blue');
  var text = document.createElement('span');
  text.textContent = (icons[tipo] || '') + ' ' + msg;
  var close = document.createElement('button');
  close.type = 'button';
  close.className = 'toast-close';
  close.setAttribute('aria-label', 'Cerrar notificación');
  close.textContent = '×';
  close.addEventListener('click', function() { t.remove(); });
  t.appendChild(text);
  t.appendChild(close);
  cont.appendChild(t);
  setTimeout(function() { if (t.parentNode) t.remove(); }, 3500);
}

/* ----------------------- Helpers UI: procesamiento y loader global ----------------------- */
window._globalFetchCount = 0;
window._lastClickedBtn = null;

var BUTTON_LABELS = {
  'boton-cobrar': 'Procesando tu pago…',
  'btn-sync-bcv': 'Sincronizando tasa BCV…',
  'btn-cobro-manual': 'Guardando cobro manual…',
  'btn-insertar-manual': 'Añadiendo al carrito…',
  'btn-toggle-calc': 'Calculando…',
  'btn-voz': 'Escuchando…',
  'btn-camara': 'Preparando cámara…',
  'btn-login': 'Ingresando…',
  'btn-guardar': 'Guardando…',
  'btn-crear': 'Creando…',
  'btn-actualizar': 'Actualizando…',
  'btn-eliminar': 'Eliminando…',
  'btn-exportar': 'Exportando…',
  'btn-generar': 'Generando reporte…'
};

function resolveButtonLoadingLabel(btn) {
  if (!btn) return 'Procesando…';
  if (btn.dataset && btn.dataset.loadingLabel) return btn.dataset.loadingLabel;
  var id = (btn.id || '').toLowerCase();
  if (BUTTON_LABELS[id]) return BUTTON_LABELS[id];
  var text = (btn.textContent || '').replace(/[\u2600-\u27FF]/g, '').trim();
  if (!text) return 'Procesando…';
  var lower = text.toLowerCase();
  if (lower.indexOf('cobrar') !== -1 || lower.indexOf('pagar') !== -1) return 'Procesando tu pago…';
  if (lower.indexOf('guardar') !== -1 || lower.indexOf('guardar') !== -1) return 'Guardando…';
  if (lower.indexOf('sincron') !== -1) return 'Sincronizando…';
  if (lower.indexOf('export') !== -1 || lower.indexOf('reporte') !== -1) return 'Generando reporte…';
  if (lower.indexOf('eliminar') !== -1) return 'Eliminando…';
  if (lower.indexOf('actual') !== -1) return 'Actualizando…';
  return 'Trabajando para ti…';
}

function setButtonProcessing(btn, on, label) {
  if (!btn) return;
  try {
    if (on) {
      if (!btn.dataset._orig_html) btn.dataset._orig_html = btn.innerHTML;
      btn.classList.add('processing');
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner"></span><span class="btn-text"> ' + (label || resolveButtonLoadingLabel(btn)) + '</span>';
    } else {
      btn.classList.remove('processing');
      btn.disabled = false;
      if (btn.dataset._orig_html) {
        btn.innerHTML = btn.dataset._orig_html;
        delete btn.dataset._orig_html;
      }
    }
  } catch (e) { /* no bloquear flujo si falla UI */ }
}

function showGlobalLoader(message, sub) {
  var gl = document.getElementById('global-loader');
  if (!gl) {
    gl = document.createElement('div'); gl.id = 'global-loader';
    gl.innerHTML = '<div class="box"><div class="spinner large"></div><div class="message">' + escapeHtml(message || 'Trabajando para ti…') + '</div><div class="sub">' + escapeHtml(sub || 'Preparando todo con cariño 💖') + '</div><div class="phrases"></div></div>';
    document.body.appendChild(gl);
  } else {
    var m = gl.querySelector('.message'); if (m) m.textContent = message || 'Trabajando para ti…';
    var s = gl.querySelector('.sub'); if (s) s.textContent = sub || 'Preparando todo con cariño 💖';
  }
  gl.classList.add('on');
}

function hideGlobalLoader() {
  var gl = document.getElementById('global-loader');
  if (gl) gl.classList.remove('on');
}

document.addEventListener('click', function(e) {
  try {
    var target = e.target;
    var btn = target && target.closest ? target.closest('button, .btn, a.btn') : null;
    if (btn) {
      window._lastClickedBtn = btn;
      var label = resolveButtonLoadingLabel(btn);
      if (btn.dataset) btn.dataset.loadingLabel = label;
    }
  } catch (err) {
    window._lastClickedBtn = null;
  }
});

(function() {
  if (!window.fetch) return;
  var _origFetch = window.fetch.bind(window);
  window.fetch = function() {
    var args = arguments;
    try { window._globalFetchCount = (window._globalFetchCount || 0) + 1; } catch (e) { window._globalFetchCount = 1; }
    var btn = window._lastClickedBtn;
    var btnLabel = btn ? resolveButtonLoadingLabel(btn) : 'Trabajando para ti…';
    if (btn) {
      setButtonProcessing(btn, true, btnLabel);
      showGlobalLoader('Trabajando para ti…', btnLabel + ' ✨');
    } else {
      showGlobalLoader('Trabajando para ti…', 'Cuidando los detalles para tu experiencia');
    }
    var p = _origFetch.apply(window, args);
    Promise.resolve(p).then(function() {
      try { window._globalFetchCount = Math.max(0, (window._globalFetchCount || 1) - 1); } catch (e) { window._globalFetchCount = 0; }
      if (btn) setButtonProcessing(btn, false);
      if ((window._globalFetchCount || 0) <= 0) {
        hideGlobalLoader();
        window._lastClickedBtn = null;
      }
    }).catch(function() {
      try { window._globalFetchCount = Math.max(0, (window._globalFetchCount || 1) - 1); } catch (e) { window._globalFetchCount = 0; }
      if (btn) setButtonProcessing(btn, false);
      if ((window._globalFetchCount || 0) <= 0) {
        hideGlobalLoader();
        window._lastClickedBtn = null;
      }
    });
    return p;
  };
})();

/* Fin helpers UI */

(function() {
if ('serviceWorker' in navigator) {
window.addEventListener('load', function() {
navigator.serviceWorker.register('sw.js', { scope: '.' })
.then(function(registration) {
console.log('[SW] Registrado con éxito:', registration.scope);
navigator.serviceWorker.addEventListener('message', function(event) {
if (event.data && event.data.action === 'syncOfflineQueue') {
console.log('[SW] Mensaje de sync recibido');
if (window.OfflineQueue && window.OfflineQueue.sync) {
window.OfflineQueue.sync().then(function(result) {
if (result.synced > 0 && window.toast) {
toast('✅ Sincronización en segundo plano: ' + result.synced + ' operaciones', 'ok');
}
});
}
}
});
registration.addEventListener('updatefound', function() {
var newWorker = registration.installing;
newWorker.addEventListener('statechange', function() {
if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
console.log('[SW] Nueva versión disponible');
if (window.toast) toast('🔄 Nueva versión disponible. Refresca para actualizar.', 'info');
}
});
});
}).catch(function(err) {
console.warn('[SW] Error al registrar:', err);
});
});
}
})();
function actualizarReloj() {
var r = document.getElementById('reloj-pantalla');
if (r) r.innerHTML = '🕐 ' + new Date().toLocaleTimeString('es-VE', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}
var carrito = [], totalBs = 0, ultimoCodigo = '', tiempoUltimaLectura = 0;
function calcPrecioBs(prod, cantidad) {
cantidad = cantidad || 1;
var tasa = parseFloat((document.getElementById('tasa-dolar')||{}).value) || 45;
var precioUsd = parseFloat(prod.precio_usd) || 0;
var precioBase;
if (precioUsd > 0) {
precioBase = precioUsd * tasa;
} else {
precioBase = parseFloat(prod.precio_bs) || parseFloat(prod.precio) || 0;
}
var precioMayorUsd = parseFloat(prod.precio_mayor_usd) || 0;
var precioMayor = precioMayorUsd > 0 ? precioMayorUsd * tasa : (parseFloat(prod.precio_mayor_bs) || 0);
var cantMayor = parseInt(prod.cant_mayor) || 0;
if (precioMayor > 0 && cantMayor > 0 && cantidad >= cantMayor) precioBase = precioMayor;
if (window._recargoActivo && window._recargoPct > 0) precioBase = precioBase * (1 + window._recargoPct / 100);
if (window._ivaActivo && window._ivaPct > 0) precioBase = precioBase * (1 + window._ivaPct / 100);
return precioBase;
}
function actualizarTotales() {
totalBs = carrito.reduce(function(a, i) { return a + (i.precioBs * i.cantidad); }, 0);
var tasa = parseFloat((document.getElementById('tasa-dolar')||{}).value) || 45;
var totalUsd = tasa > 0 ? (totalBs / tasa) : 0;
var ivaActivo = window._ivaActivo && window._ivaPct > 0;
var subtotalSinIva = totalBs;
var montoIva = 0;
if (ivaActivo) {
subtotalSinIva = totalBs / (1 + window._ivaPct / 100);
montoIva = totalBs - subtotalSinIva;
}
var els = {
'subtotal-pantalla': 'Bs. ' + subtotalSinIva.toFixed(2),
'subtotal-bs-pantalla': 'Bs. ' + subtotalSinIva.toFixed(2),
'total-pantalla': 'Bs. ' + totalBs.toFixed(2),
'total-pantalla-bs': 'Bs. ' + totalBs.toFixed(2)
};
for (var k in els) { var el = document.getElementById(k); if (el) el.textContent = els[k]; }
var usdEl = document.getElementById('total-usd-pantalla');
if (usdEl) usdEl.textContent = '$ ' + totalUsd.toFixed(2);
var ivaRow = document.getElementById('iva-pantalla');
var ivaMontoEl = document.getElementById('iva-monto');
if (ivaRow) {
if (ivaActivo) {
ivaRow.style.display = '';
if (ivaMontoEl) ivaMontoEl.textContent = 'Bs. ' + montoIva.toFixed(2);
} else {
ivaRow.style.display = 'none';
}
}
}
function renderizarCarrito() {
var lista = document.getElementById('lista-venta-activa');
if (!lista) return;

var frag = document.createDocumentFragment();

if (carrito.length === 0) {
var empty = document.createElement('div');
empty.style.textAlign = 'center';
empty.style.padding = '40px';
empty.style.color = '#999';
empty.textContent = '🛒 Carrito vacío';
lista.replaceChildren(empty);
actualizarTotales();
return;
}

var activeId = null;
var activeElement = document.activeElement;
if (activeElement && activeElement.classList && activeElement.classList.contains('cart-qty')) {
var parent = activeElement.closest('.cart-item');
if (parent) activeId = parent.getAttribute('data-id');
}

var activeElement = document.activeElement;
if (activeElement && activeElement.classList && activeElement.classList.contains('cart-note-input')) {
var parent = activeElement.closest('.cart-item');
if (parent) activeId = parent.getAttribute('data-id');
}

carrito.forEach(function(item) {
var total = item.precioBs * item.cantidad;
var tasa = parseFloat((document.getElementById('tasa-dolar') || {}).value) || 45;
var totalUsd = tasa > 0 ? (total / tasa) : 0;
var cartItem = document.createElement('div');
cartItem.className = 'cart-item';
cartItem.setAttribute('data-id', String(item.id));

if (item.imagen_url) {
    var img = document.createElement('img');
    img.src = item.imagen_url;
    img.alt = item.nombre || 'Producto';
    img.style.width = '48px';
    img.style.height = '48px';
    img.style.objectFit = 'cover';
    img.style.borderRadius = '8px';
    img.style.marginRight = '12px';
    img.style.flexShrink = '0';
    img.onerror = function() { this.style.display = 'none'; };
    cartItem.appendChild(img);
}

var info = document.createElement('div');
info.className = 'cart-info';

var name = document.createElement('span');
name.className = 'cart-name';
name.textContent = (item.esGramos ? '⚖️ ' : '') + (item.nombre || 'Producto');

var sub = document.createElement('span');
sub.className = 'cart-sub';
sub.textContent = 'Bs. ' + item.precioBs.toFixed(2) + (item.esGramos ? '/kg' : ' c/u') + ' × ' + (item.esGramos ? (item.cantidad * 1000).toFixed(0) + 'g' : item.cantidad) + ' — Total: Bs. ' + total.toFixed(2) + ' ≈ $' + totalUsd.toFixed(2);

info.appendChild(name);
info.appendChild(sub);

var noteWrap = document.createElement('div');
noteWrap.className = 'cart-note-wrap';
var noteIcon = document.createElement('span');
noteIcon.className = 'cart-note-icon';
noteIcon.textContent = '📝';
noteIcon.title = 'Añadir nota';
noteIcon.onclick = function() { toggleNota(item.id); };
var noteInput = document.createElement('input');
noteInput.type = 'text';
noteInput.className = 'cart-note-input';
noteInput.placeholder = 'Nota... (ej. para regalo)';
noteInput.value = item.nota || '';
noteInput.style.display = 'none';
noteInput.onchange = function() { guardarNota(item.id, this.value); };
noteWrap.appendChild(noteIcon);
noteWrap.appendChild(noteInput);
info.appendChild(noteWrap);

var controls = document.createElement('div');
controls.className = 'cart-ctrls';

var minus = document.createElement('button');
minus.type = 'button';
minus.className = 'cart-btn';
minus.textContent = '−';
minus.addEventListener('click', function() { cambiarCantidad(item.id, -1); });

var input = document.createElement('input');
input.type = 'number';
input.className = 'cart-qty';
input.id = 'qty-input-' + item.id;
input.value = item.esGramos ? (item.cantidad * 1000).toFixed(0) : String(item.cantidad);
input.min = '0.001';
input.max = String(item.esGramos ? (item.stockMax * 1000) : item.stockMax);
input.step = item.esGramos ? '1' : 'any';
input.title = item.esGramos ? 'Gramos' : 'Unidades';
input.addEventListener('input', function() { cambiarCantidadDirecta(item.id, this.value); });
input.addEventListener('blur', function() { validarCantidad(item.id, this.value); });

var plus = document.createElement('button');
plus.type = 'button';
plus.className = 'cart-btn';
plus.textContent = '+';
plus.addEventListener('click', function() { cambiarCantidad(item.id, 1); });

var remove = document.createElement('button');
remove.type = 'button';
remove.className = 'cart-btn cart-btn-del';
remove.textContent = '🗑';
remove.addEventListener('click', function() { quitarDelCarrito(item.id); });

controls.appendChild(minus);
controls.appendChild(input);
controls.appendChild(plus);
controls.appendChild(remove);

cartItem.appendChild(info);
cartItem.appendChild(controls);
frag.appendChild(cartItem);
});

lista.replaceChildren(frag);

if (activeId) {
var inp = document.getElementById('qty-input-' + activeId);
if (inp) {
    inp.focus();
    try { inp.setSelectionRange(inp.value.length, inp.value.length); } catch (e) {}
}
}

if (activeId) {
var inp = document.querySelector('#r-' + activeId + ' .cart-note-input');
if (inp) {
    inp.focus();
    try { inp.setSelectionRange(inp.value.length, inp.value.length); } catch (e) {}
}
}

actualizarTotales();
}
window.cambiarCantidad = function(id, delta) {
var item = carrito.find(function(i) { return i.id === id; });
if (!item) return;
var step = item.esGramos ? 0.1 : 1;
var realDelta = delta * step;
if (realDelta > 0 && item.cantidad >= item.stockMax) { toast('Stock máximo: ' + item.stockMax, 'warn'); return; }
item.cantidad = parseFloat((item.cantidad + realDelta).toFixed(3));
if (item.cantidad <= 0) carrito = carrito.filter(function(i) { return i.id !== id; });
else recalcularPrecioMayor(item);
renderizarCarrito();
};
window.cambiarCantidadDirecta = function(id, val) {
var item = carrito.find(function(i) { return i.id === id; });
if (!item || val === '' || val === '.' || val === '-') return;
var n = parseFloat(val);
if (isNaN(n) || n < 0) n = 0;
if (item.esGramos) n = n / 1000;
var maxVal = item.esGramos ? (item.stockMax || 999) : item.stockMax;
if (n > maxVal) { toast('Stock máximo: ' + (item.esGramos?(maxVal*1000).toFixed(0)+'g':maxVal), 'warn'); n = maxVal; }
item.cantidad = n;
if (item.cantidad <= 0) carrito = carrito.filter(function(i) { return i.id !== id; });
else recalcularPrecioMayor(item);
renderizarCarrito();
};
window.validarCantidad = function(id, val) {
var item = carrito.find(function(i) { return i.id === id; });
if (!item) return;
var n = parseFloat(val);
if (isNaN(n) || n <= 0) item.cantidad = 1;
renderizarCarrito();
};
window.quitarDelCarrito = function(id) {
carrito = carrito.filter(function(i) { return i.id !== id; });
renderizarCarrito();
};

window.toggleNota = function(id) {
    var item = carrito.find(function(i) { return i.id === id; });
    if (!item) return;
    var input = document.querySelector('.cart-item[data-id="' + id + '"] .cart-note-input');
    if (input) {
        input.style.display = (input.style.display === 'none') ? 'block' : 'none';
        if (input.style.display === 'block') input.focus();
    }
};
window.guardarNota = function(id, nota) {
    var item = carrito.find(function(i) { return i.id === id; });
    if (item) item.nota = nota;
};
function recalcularPrecioMayor(item) {
if (!item._raw) return;
var nuevoBs = calcPrecioBs(item._raw, item.cantidad);
if (Math.abs(nuevoBs - item.precioBs) > 0.001) {
item.precioBs = nuevoBs;
toast('Precio actualizado (mayor/detal)', 'info');
}
}
function agregarAlCarrito(producto) {
if (!producto || !producto.id) return;
var stock = parseFloat(producto.stock || 0);
if (stock <= 0) { toast('"' + (producto.nombre || 'Producto') + '" AGOTADO', 'err'); return; }
var esGramos = parseInt(producto.vender_gramos) === 1;
var pBs = calcPrecioBs(producto);
var cantDefault = 1;
if (esGramos) {
var gramos = prompt('⚖️ ¿Cuántos gramos de ' + producto.nombre + '?\n\nPrecio: Bs. ' + pBs.toFixed(2) + ' por kilogramo', '500');
if (!gramos || isNaN(parseFloat(gramos)) || parseFloat(gramos) <= 0) return;
cantDefault = parseFloat(gramos) / 1000; 
producto._precioPorKg = pBs; 
}
var existente = carrito.find(function(i) { return i.id === parseInt(producto.id); });
if (existente) {
if (existente.cantidad >= stock) { toast('Stock máximo: ' + stock, 'warn'); return; }
existente.cantidad = parseFloat((existente.cantidad + cantDefault).toFixed(3));
existente.precioBs = pBs;
} else {
carrito.push({ 
id: parseInt(producto.id), 
nombre: producto.nombre, 
precioBs: pBs, 
cantidad: cantDefault, 
stockMax: stock, 
_raw: producto,
esGramos: esGramos,
imagen_url: producto.imagen_url || '',
nota: ''
});
}
renderizarCarrito();
}
var inputBuscar = document.getElementById('input-buscar');
var resultadosBox = document.getElementById('resultados-busqueda');
function debounce(fn, delay) {
var timer = null;
return function() {
var self = this;
var args = arguments;
clearTimeout(timer);
timer = setTimeout(function() { fn.apply(self, args); }, delay);
};
}

if (inputBuscar) {
var lastSearchTerm = '';
var searchController = null;
var performSearch = debounce(function(termino) {
if (termino.length < 1) { resultadosBox.style.display = 'none'; return; }
if (searchController) searchController.abort();
searchController = new AbortController();
fetch('buscar_producto.php?q=' + encodeURIComponent(termino) + '&_=' + Date.now(), { signal: searchController.signal })
.then(function(r) { return r.json(); })
.then(function(data) {
resultadosBox.style.display = 'block';
var frag = document.createDocumentFragment();
var productos = (data && data.productos) ? data.productos : data;
if (!Array.isArray(productos) || productos.length === 0) {
var empty = document.createElement('div');
empty.className = 'result-item';
empty.style.justifyContent = 'center';
empty.style.color = '#999';
empty.textContent = 'Sin coincidencias';
frag.appendChild(empty);
resultadosBox.innerHTML = '';
resultadosBox.appendChild(frag);
return;
}
resultadosBox.innerHTML = '';
productos.forEach(function(prod) {
var stock = parseFloat(prod.stock || 0);
var cls = 'st-ok', txt = 'Stock: ' + stock;
if (stock <= 0) { cls = 'st-out'; txt = 'AGOTADO'; }
else if (stock <= 5) { cls = 'st-low'; txt = 'Stock bajo'; }
var div = document.createElement('div');
div.className = 'result-item';
var pBs = calcPrecioBs(prod);
var pu = parseFloat(prod.precio_usd) || 0;
var precioMostrar = pu > 0 ? 'Bs. ' + pBs.toFixed(2) + (prod.vender_gramos==1?'<small style="color:#fd9e44">/kg</small>':'') + ' <small style="color:#5ddb7d">$' + pu.toFixed(2) + '</small>' : 'Bs. ' + pBs.toFixed(2);
var nombreEl = document.createElement('span');
nombreEl.className = 'result-name';
nombreEl.textContent = prod.nombre || 'Producto';
var precioEl = document.createElement('span');
precioEl.className = 'result-price';
precioEl.innerHTML = precioMostrar;
var infoWrap = document.createElement('div');
infoWrap.appendChild(nombreEl);
infoWrap.appendChild(document.createElement('br'));
infoWrap.appendChild(precioEl);
var stockEl = document.createElement('span');
stockEl.className = 'result-stock ' + cls;
stockEl.textContent = txt;
div.appendChild(infoWrap);
div.appendChild(stockEl);
if (stock > 0) {
div.addEventListener('click', function() { agregarAlCarrito(prod); inputBuscar.value = ''; resultadosBox.style.display = 'none'; inputBuscar.focus(); });
} else { div.style.opacity = '0.5'; }
frag.appendChild(div);
});
resultadosBox.innerHTML = '';
resultadosBox.appendChild(frag);
})
.catch(function(err) {
if (err && err.name === 'AbortError') return;
resultadosBox.innerHTML = '<div class="result-item" style="color:#e74c3c">Error al buscar</div>';
});
}, 220);

inputBuscar.addEventListener('input', function() {
var termino = this.value.trim();
if (termino === lastSearchTerm) return;
lastSearchTerm = termino;
performSearch(termino);
});
inputBuscar.addEventListener('keydown', function(e) {
if (e.key === 'Enter') {
e.preventDefault();
var codigo = this.value.trim();
if (codigo.length > 0) { buscarPorCodigo(codigo); this.value = ''; resultadosBox.style.display = 'none'; }
}
});
}
document.addEventListener('click', function(e) {
if (inputBuscar && resultadosBox && !inputBuscar.contains(e.target) && !resultadosBox.contains(e.target)) {
resultadosBox.style.display = 'none';
}
});
function buscarPorCodigo(codigo) {
var ahora = Date.now();
if (codigo === ultimoCodigo && (ahora - tiempoUltimaLectura) < 2000) return;
ultimoCodigo = codigo; tiempoUltimaLectura = ahora;
fetch('buscar_producto.php?q=' + encodeURIComponent(codigo) + '&_=' + Date.now())
.then(function(r) { return r.json(); })
.then(function(data) {
var prods = (data && data.productos) ? data.productos : (Array.isArray(data) ? data : []);
if (prods.length > 0) { agregarAlCarrito(prods[0]); pitido(); }
else toast('Código no registrado', 'warn');});
}
function pitido() { try { var ctx = new (window.AudioContext || window.webkitAudioContext)(); var o = ctx.createOscillator(); var g = ctx.createGain(); o.type = 'sine'; o.frequency.setValueAtTime(1200, ctx.currentTime); g.gain.setValueAtTime(0.1, ctx.currentTime); o.connect(g); g.connect(ctx.destination); o.start(); o.stop(ctx.currentTime + 0.08); } catch(e) {} }
var tasaInput = document.getElementById('tasa-dolar') || { value: '45' };
if (tasaInput) {
(function(){ try { fetch('obtener_tasa_bd.php?_=' + Date.now())
.then(function(r) { return r.json(); })
.then(function(d) { if (d.tasa && tasaInput) tasaInput.value = parseFloat(d.tasa).toFixed(3); })
.catch(function() {}); } catch(e) {} })();
tasaInput.addEventListener('change', function() {
var n = parseFloat(this.value);
if (!n || n <= 0) return;
var fd = new FormData(); fd.append('accion', 'tasa'); fd.append('tasa', n);
fetch('index.php', { method: 'POST', body: fd }).then(function(r) { return r.json(); }).then(function() { toast('Tasa: ' + n.toFixed(2), 'ok'); });
});
}
var modalPago = document.getElementById('modal-pago');
window.convertirUsdABs = function(tipo) {
var tasa = parseFloat(tasaInput ? tasaInput.value : 45) || 45;
if (tasa <= 0) tasa = 727.45;
var usdEl = document.getElementById('monto-' + tipo + '-usd');
var bsEl = document.getElementById('monto-' + tipo);
if (!usdEl || !bsEl) return;
var usd = parseFloat(usdEl.value) || 0;
if (usd > 0) {
bsEl.value = (usd * tasa).toFixed(2);
}
calcularBalancesMixto();
};
document.getElementById('boton-cobrar') && document.getElementById('boton-cobrar').addEventListener('click', function() {
if (carrito.length === 0) { toast('Carrito vacío', 'warn'); return; }
var tasa = parseFloat(tasaInput ? tasaInput.value : 45) || 45;
var totalUsd = tasa > 0 ? (totalBs / tasa) : 0;
document.getElementById('total-modal').innerHTML = 'Bs. ' + totalBs.toFixed(2) + ' <small style="display:block;font-size:12px;color:#888">≈ $' + totalUsd.toFixed(2) + '</small>';
['monto-efectivo', 'monto-tarjeta', 'monto-pm', 'monto-credito'].forEach(function(id) {
var el = document.getElementById(id); if (el) { el.value = ''; el.placeholder = '0.00'; }
});
var cn = document.getElementById('cliente-nombre'); if (cn) cn.value = '';
var cpm = document.getElementById('campos-pago-movil'); if (cpm) cpm.style.display = 'none';
var cg = document.getElementById('check-guardar-cliente'); if (cg) cg.checked = false;
calcularBalancesMixto();
modalPago.classList.add('on');
generarSugerenciasVuelto();
});
document.getElementById('close-modal-pago') && document.getElementById('close-modal-pago').addEventListener('click', function() { modalPago.classList.remove('on'); });
modalPago && modalPago.addEventListener('click', function(e) { if (e.target === modalPago) modalPago.classList.remove('on'); });
['monto-efectivo', 'monto-tarjeta', 'monto-pm', 'monto-credito'].forEach(function(id) {
var el = document.getElementById(id);
if (el) {
el.addEventListener('input', function() {
calcularBalancesMixto();
var pmMonto = parseFloat((document.getElementById('monto-pm') || {}).value) || 0;
var cpm = document.getElementById('campos-pago-movil');
if (cpm) cpm.style.display = pmMonto > 0 ? 'block' : 'none';
});
}
});
window.pagarTotal = function(metodo) {
var total = totalBs;
['monto-efectivo', 'monto-tarjeta', 'monto-pm', 'monto-credito'].forEach(function(id) {
var el = document.getElementById(id); if (el) el.value = '';
});
var el = document.getElementById('monto-' + metodo);
if (el) { 
el.value = total.toFixed(2);
if (metodo === 'efectivo') {
}
if (metodo === 'pm') {
var cpm = document.getElementById('campos-pago-movil');
if (cpm) cpm.style.display = 'block';
}
}
if (metodo === 'credito') {
    syncCreditoBsToUsd();
}
calcularBalancesMixto();
toast('💡 Total cargado en ' + metodo, 'info');
};
window.syncCreditoBsToUsd = function() {
var bsEl = document.getElementById('monto-credito');
var usdEl = document.getElementById('monto-credito-usd');
var tasa = parseFloat(tasaInput ? tasaInput.value : 45) || 45;
if (bsEl && usdEl && tasa > 0) {
var bs = parseFloat(bsEl.value) || 0;
usdEl.value = bs > 0 ? (bs / tasa).toFixed(2) : '';
}
};

function calcularBalancesMixto() {
var efvo = parseFloat((document.getElementById('monto-efectivo') || {}).value) || 0;
var tarj = parseFloat((document.getElementById('monto-tarjeta') || {}).value) || 0;
var pm = parseFloat((document.getElementById('monto-pm') || {}).value) || 0;
var cred = parseFloat((document.getElementById('monto-credito') || {}).value) || 0;
var abonado = efvo + tarj + pm + cred;
var dif = totalBs - abonado;
var tasa = parseFloat(tasaInput ? tasaInput.value : 45) || 45;
var rBs = document.getElementById('resta-bs'); if (rBs) rBs.textContent = dif > 0.01 ? 'Bs. ' + dif.toFixed(2) : 'Bs. 0.00';
var cBs = document.getElementById('cambio-bs'); if (cBs) cBs.textContent = dif < -0.01 ? 'Bs. ' + Math.abs(dif).toFixed(2) : 'Bs. 0.00';
}

function generarSugerenciasVuelto() {
    var total = totalBs;
    var container = document.getElementById('vuelto-sugerido-btns');
    if (!container) return;
    container.innerHTML = '';
    if (total <= 0) return;

    var sugerencias = [];
    var billetes = [1, 5, 10, 20, 50, 100]; // Billetes comunes
    var siguienteBillete = billetes.find(b => b > total);
    if (siguienteBillete) sugerencias.push(siguienteBillete);

    var roundedUp = Math.ceil(total / 5) * 5;
    if (roundedUp > total && !sugerencias.includes(roundedUp)) sugerencias.push(roundedUp);
    
    var roundedUp10 = Math.ceil(total / 10) * 10;
    if (roundedUp10 > total && !sugerencias.includes(roundedUp10)) sugerencias.push(roundedUp10);

    sugerencias.sort((a,b) => a-b).slice(0, 4).forEach(function(s) {
        var btn = document.createElement('button');
        btn.className = 'btn btn-sm';
        btn.textContent = 'Bs. ' + s;
        btn.onclick = function() { document.getElementById('monto-efectivo').value = s; calcularBalancesMixto(); };
        container.appendChild(btn);
    });
}
window.procesarPago = function() {
if (carrito.length === 0) { toast('Carrito vacío', 'warn'); return; }
var efvo = parseFloat((document.getElementById('monto-efectivo') || {}).value) || 0;
var tarj = parseFloat((document.getElementById('monto-tarjeta') || {}).value) || 0;
var descuentoMonto = parseFloat(document.getElementById('descuento-monto-modal')?.dataset.monto || '0') || 0;
var descuentoPct = parseFloat(document.getElementById('descuento-monto-modal')?.dataset.pct || '0') || 0;
var pm = parseFloat((document.getElementById('monto-pm') || {}).value) || 0;
var cred = parseFloat((document.getElementById('monto-credito') || {}).value) || 0;
var abonado = efvo + tarj + pm + cred;
if (abonado < (totalBs - 0.01)) { toast('Monto insuficiente: falta Bs. ' + (totalBs - abonado).toFixed(2), 'warn'); return; }
if (pm > 0) {
var refPm = ((document.getElementById('pm-referencia') || {}).value || '').trim();
if (!refPm) { toast('Referencia de Pago Móvil obligatoria', 'warn'); return; }
}
var nomCli = (document.getElementById('cliente-nombre') ? document.getElementById('cliente-nombre').value.trim() : '') || 'Publico General';
var guardarCli = document.getElementById('check-guardar-cliente') && document.getElementById('check-guardar-cliente').checked && nomCli !== 'Publico General';
var tasa = parseFloat(tasaInput ? tasaInput.value : 45) || 45;
var pagosArray = [];
if (efvo > 0) pagosArray.push({ metodo: 'Efectivo', monto_bs: efvo });
if (tarj > 0) pagosArray.push({ metodo: 'Tarjeta', monto_bs: tarj });
if (pm > 0) pagosArray.push({
metodo: 'Pago Móvil',
monto_bs: pm,
referencia: ((document.getElementById('pm-referencia') || {}).value || '').trim(),
banco: ((document.getElementById('pm-banco') || {}).value || '').trim(),
telefono: ((document.getElementById('pm-telefono') || {}).value || '').trim()
});
if (cred > 0) pagosArray.push({ metodo: 'Crédito', monto_bs: cred });
var subtotalSinRecargo = carrito.reduce(function(acc, item) {
var precioSin = item.precioBs;
if (window._recargoActivo && window._recargoPct > 0) {
precioSin = item.precioBs / (1 + window._recargoPct / 100);
}
return acc + (precioSin * item.cantidad);
}, 0);
var ivaActivo = window._ivaActivo && window._ivaPct > 0;
var montoIva = 0;
var subtotalSinIva = totalBs;
if (ivaActivo) {
subtotalSinIva = totalBs / (1 + window._ivaPct / 100);
montoIva = totalBs - subtotalSinIva;
}
var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
var payload = {
productos: carrito.map(function(i) { return { id: i.id, nombre: i.nombre, precio_bs: i.precioBs, cantidad: i.cantidad, nota: i.nota || '' }; }),
pagos: pagosArray,
cliente: nomCli,
guardar_cliente: guardarCli,
tasa: tasa,
subtotal_sin_recargo_bs: subtotalSinRecargo,
iva_activo: ivaActivo,
iva_pct: window._ivaPct,
iva_monto: montoIva,
subtotal_sin_iva: subtotalSinIva,
descuento_bs: descuentoMonto,
descuento_pct: descuentoPct,
csrf_token: csrfToken
};
fetch('procesar_venta.php', {
method: 'POST', headers: { 'Content-Type': 'application/json' },
body: JSON.stringify(payload)
}).then(function(r) { return r.json(); }).then(function(d) {
if (d.success) {
toast('✅ Venta #' + d.id + ' · Bs. ' + d.total_bs.toFixed(2), 'ok');
// La confirmación se elimina para un flujo más rápido. El ticket se abre en una nueva pestaña.
carrito = []; modalPago.classList.remove('on'); renderizarCarrito(); inputBuscar.focus();
} else if ((d.message || '').indexOf('LIMITE_EXCEDIDO') === 0) {
var partes = d.message.split('|');
var pin = prompt('⚠️ ' + (partes[1] || 'Límite excedido.') + '\n\nPIN de administrador:', '');
if (!pin) return;
payload.pin_autorizacion = pin;
fetch('procesar_venta.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
.then(function(r2) { return r2.json(); }).then(function(d2) {
if (d2.success) { toast('✅ Venta autorizada #' + d2.id, 'ok'); carrito = []; modalPago.classList.remove('on'); renderizarCarrito(); inputBuscar.focus(); }
else {
    toast(d2.message || 'Error', 'err');
}
if (d2.success) {
   }
});
} else toast(d.message || 'Error', 'err');
}).catch(function() { toast('Error de conexión', 'err'); });
};
var modalManual = document.getElementById('modal-cobro-manual');
document.getElementById('btn-cobro-manual') && document.getElementById('btn-cobro-manual').addEventListener('click', function() {
['manual-monto', 'manual-cantidad', 'manual-nombre'].forEach(function(id) { var el = document.getElementById(id); if (el) el.value = ''; });
var mc = document.getElementById('manual-cantidad'); if (mc) mc.value = '1';
var crm = document.getElementById('check-recargo-manual'); if (crm) crm.checked = false;
if (modalManual) modalManual.classList.add('on');
setTimeout(function() { var mm = document.getElementById('manual-monto'); if (mm) mm.focus(); }, 150);
});
document.getElementById('close-manual') && document.getElementById('close-manual').addEventListener('click', function() { if (modalManual) modalManual.classList.remove('on'); });
modalManual && modalManual.addEventListener('click', function(e) { if (e.target === modalManual) modalManual.classList.remove('on'); });
document.getElementById('btn-insertar-manual') && document.getElementById('btn-insertar-manual').addEventListener('click', function() {
var nombre = ((document.getElementById('manual-nombre') || {}).value || '').trim() || 'Artículo';
var montoBs = parseFloat((document.getElementById('manual-monto') || {}).value);
var cant = parseInt((document.getElementById('manual-cantidad') || {}).value) || 1;
if (isNaN(montoBs) || montoBs <= 0) { toast('Monto inválido', 'err'); return; }
var checkRecargo = document.getElementById('check-recargo-manual');
var aplicarRecargo = checkRecargo && checkRecargo.checked;
if (aplicarRecargo && window._recargoPct > 0) {
montoBs = montoBs * (1 + window._recargoPct / 100);
}
carrito.push({ id: parseInt(-Date.now()), nombre: nombre + ' 🏷️', precioBs: montoBs, cantidad: cant, stockMax: 99999 });
renderizarCarrito();
if (modalManual) modalManual.classList.remove('on');
});
var clienteInput = document.getElementById('cliente-nombre');
var suggBox = document.getElementById('sugerencias-clientes');
if (clienteInput && suggBox) {
clienteInput.addEventListener('input', function() {
var t = this.value.trim();
if (t.length < 1) { suggBox.style.display = 'none'; return; }
fetch('obtener_clientes.php?q=' + encodeURIComponent(t) + '&_=' + Date.now())
.then(function(r) { return r.json(); })
.then(function(d) {
suggBox.innerHTML = '';
if (d.success && d.clientes && d.clientes.length > 0) {
suggBox.style.display = 'block';
d.clientes.forEach(function(c) {
var div = document.createElement('div');
div.style.cssText = 'padding:8px 12px;cursor:pointer;border-bottom:1px solid #eee;font-size:12px';
div.innerHTML = '<strong>' + c.nombre + '</strong> <small>(' + c.cedula + ')</small>';
div.addEventListener('click', function() { clienteInput.value = c.nombre; suggBox.style.display = 'none'; });
suggBox.appendChild(div);
});
} else suggBox.style.display = 'none';
});
});
document.addEventListener('click', function(e) { if (e.target !== clienteInput && e.target !== suggBox) suggBox.style.display = 'none'; });
}
document.getElementById('btn-sync-bcv') && document.getElementById('btn-sync-bcv').addEventListener('click', function() {
var btn = this, txt = btn.textContent; btn.disabled = true; btn.textContent = '...'; btn.style.opacity = '0.6';
fetch('obtener_tasa_bcv.php?_=' + Date.now()).then(function(r) { return r.json(); }).then(function(d) {
btn.disabled = false; btn.textContent = txt; btn.style.opacity = '1';
if (d.success && tasaInput) { 
tasaInput.value = d.tasa.toFixed(3); 
tasaInput.dispatchEvent(new Event('change', {bubbles: true})); 
toast('✅ BCV: Bs. ' + d.tasa.toFixed(2), 'ok'); 
}
else toast('❌ ' + (d.message || 'Error al sincronizar BCV'), 'err');
}).catch(function() { btn.disabled = false; btn.textContent = txt; btn.style.opacity = '1'; toast('Error de conexión', 'err'); });
});

window.aplicarDescuento = function(pct, montoFijo) {
    var subtotalOriginal = carrito.reduce(function(a, i) { return a + (i.precioBs * i.cantidad); }, 0);
    var descuento = 0;
    var descEl = document.getElementById('descuento-monto-modal');
    var descRow = document.getElementById('descuento-row');

    if (montoFijo) {
        var monto = prompt('Ingresa el monto fijo a descontar (Bs.):', '');
        descuento = parseFloat(monto) || 0;
        pct = 0;
    } else {
        descuento = subtotalOriginal * (pct / 100);
    }

    totalBs = subtotalOriginal - descuento;
    descEl.textContent = 'Bs. ' + descuento.toFixed(2);
    descEl.dataset.monto = descuento.toFixed(2);
    descEl.dataset.pct = pct;
    descRow.style.display = descuento > 0 ? 'flex' : 'none';
    actualizarTotales(); // Vuelve a calcular y mostrar todos los totales
    calcularBalancesMixto();
};

function lockSession() {
    document.getElementById('lock-screen').style.display = 'flex';
    document.getElementById('lock-pin').value = '';
    document.getElementById('lock-pin').focus();
}

function unlockSession() {
    var pin = document.getElementById('lock-pin').value;
    if (!pin) return;

    var fd = new FormData();
    fd.append('accion', 'verificar_pin');
    fd.append('pin', pin);
    fd.append('csrf_token', getCsrfToken());

    fetch('index.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(function(d) {
        if (d.success) {
            document.getElementById('lock-screen').style.display = 'none';
        } else {
            var err = document.getElementById('lock-error');
            err.textContent = d.msg || 'PIN incorrecto';
            err.style.display = 'block';
            document.getElementById('lock-pin').value = '';
            document.getElementById('lock-pin').focus();
        }
    });
}

var calcExpr = '';
document.getElementById('btn-toggle-calc') && document.getElementById('btn-toggle-calc').addEventListener('click', function(e) {
e.stopPropagation(); var body = document.getElementById('calc-cuerpo');
body.style.display = (body.style.display === 'none' || !body.style.display) ? 'block' : 'none';
this.style.transform = body.style.display === 'block' ? 'scale(0.9)' : 'scale(1)';
});
document.getElementById('btn-minimizar-calc') && document.getElementById('btn-minimizar-calc').addEventListener('click', function(e) {
document.getElementById('calc-cuerpo').style.display = 'none';
document.getElementById('btn-toggle-calc').style.transform = 'scale(1)';
e.stopPropagation();
});
document.querySelectorAll('[data-val]').forEach(function(btn) {
btn.addEventListener('click', function(e) {
e.stopPropagation(); var v = this.getAttribute('data-val'), p = document.getElementById('calc-pantalla');
if (v === 'C') { calcExpr = ''; p.value = ''; }
else if (v === 'back') { calcExpr = calcExpr.slice(0, -1); p.value = calcExpr; }
else if (v === '=') { try { if (calcExpr.trim()) { var r = Function('return ' + calcExpr.replace(/[^0-9+\-*/.]/g, ''))(); p.value = Number(r.toFixed(4)); calcExpr = String(p.value); } } catch(_) { p.value = 'ERROR'; calcExpr = ''; } }
else { var ult = calcExpr.slice(-1); if (['+','-','*','/','.'].indexOf(v) >= 0 && ['+','-','*','/','.'].indexOf(ult) >= 0) return; calcExpr += v; p.value = calcExpr; }
});
});
renderizarCarrito();