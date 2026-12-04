(function(){
var shortcuts = {
'F1': { 
desc: 'Buscar producto', 
action: function() { 
var el = document.getElementById('input-buscar') || document.querySelector('input[type="search"]'); 
if (el) { el.focus(); el.select(); } 
} 
},
'F2': { 
desc: 'Cobrar / Procesar pago', 
action: function() { 
var el = document.getElementById('boton-cobrar') || document.getElementById('btn-cobrar'); 
if (el) {
el.click();
setTimeout(function() {
var inpMonto = document.getElementById('monto-efectivo') || document.getElementById('pagar-con') || document.querySelector('.modal.on input');
if (inpMonto) { inpMonto.focus(); inpMonto.select(); }
}, 100);
}
} 
},
'Ctrl+c': { 
desc: 'Módulo de Clientes', 
action: function() { 
window.location.href = 'clientes.php'; 
} 
},
'Ctrl+h': { 
desc: 'Historial de ventas', 
action: function() { 
window.location.href = 'ventas_historial.php'; 
} 
},
'F8': { 
desc: 'Artículo manual (venta libre)', 
action: function() { 
var el = document.getElementById('btn-cobro-manual'); 
if (el) el.click(); 
} 
},
'F9': { 
desc: 'Calculadora rápida / Caja', 
action: function() { 
var calcBody = document.getElementById('calc-cuerpo');
if (calcBody) {
calcBody.style.display = calcBody.style.display === 'block' ? 'none' : 'block';
}
} 
},
'Enter': {
desc: 'Confirmar venta / Imprimir ticket',
action: function() {
var btnConfirmar = document.getElementById('confirmar-pago') || document.getElementById('btn-procesar-venta');
if (btnConfirmar) {
btnConfirmar.click();
return;
}
var primerProd = document.querySelector('.resultado-item, .producto-sugerido');
if (primerProd && document.activeElement && document.activeElement.id === 'input-buscar') {
primerProd.click();
}
}
},
'Escape': { 
desc: 'Cancelar / Cerrar modales', 
action: function() { 
var modals = document.querySelectorAll('.modal.on, .modal'); 
modals.forEach(function(m) { 
m.classList.remove('on'); 
m.style.display = 'none';
}); 
var searchBox = document.getElementById('resultados-busqueda'); 
if (searchBox) searchBox.style.display = 'none'; 
var calcBody = document.getElementById('calc-cuerpo'); 
if (calcBody) calcBody.style.display = 'none'; 
if (document.activeElement && document.activeElement.tagName === 'INPUT') { 
document.activeElement.blur(); 
} 
} 
},
'F12': {
desc: 'Mostrar / ocultar atajos', 
action: function() { 
toggleHelp(); 
} 
}
};
document.addEventListener('keydown', function(e) {
var key = e.key;
var combo = '';
if (e.ctrlKey) {
combo = 'Ctrl+' + key.toLowerCase();
} else {
combo = key;
}
if (shortcuts[combo]) {
e.preventDefault();
e.stopPropagation();
shortcuts[combo].action();
return;
}
if (key === 'Escape' || key === 'Esc') {
e.preventDefault();
shortcuts['Escape'].action();
return;
}
if (['F1', 'F2', 'F8', 'F9', 'F12'].includes(key)) {
e.preventDefault();
e.stopPropagation();
if (shortcuts[key]) {
shortcuts[key].action();
}
return;
}
if (key === 'Enter') {
var modalCobroActivo = document.querySelector('.modal.on, #modal-cobro, #boton-cobrar');
if (modalCobroActivo && document.activeElement.tagName !== 'TEXTAREA') {
e.preventDefault();
shortcuts['Enter'].action();
}
}
}, true);
function toggleHelp() {
var existing = document.getElementById('shortcuts-help');
if (existing) {
existing.remove();
return;
}
var div = document.createElement('div');
div.id = 'shortcuts-help';
div.style.cssText = 'position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:rgba(18,18,45,.95);backdrop-filter:blur(30px);border:2px solid rgba(94,234,212,.3);border-radius:16px;padding:24px;z-index:99999;max-width:450px;width:90%;box-shadow:0 12px 60px rgba(0,0,0,.7);color:#fff;font-family:inherit;';
var h = '<h3 style="margin-top:0;color:#5eead4;text-align:center;">⌨️ Atajos de Ventrix (Sin Mouse)</h3>';
h += '<ul style="list-style:none;padding:0;margin:0 0 20px 0;font-size:13px;">';
var keys = ['F1', 'F2', 'Ctrl+C', 'Ctrl+H', 'F8', 'F9', 'Enter', 'Escape', 'F12'];
var mapping = {'F1':'F1', 'F2':'F2', 'Ctrl+C':'Ctrl+c', 'Ctrl+H':'Ctrl+h', 'F8':'F8', 'F9':'F9', 'Enter':'Enter', 'Escape':'Escape', 'F12':'F12'};
keys.forEach(function(k){
var mapKey = mapping[k];
if (shortcuts[mapKey]) {
h += '<li style="display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid rgba(255,255,255,0.08);">';
h += '<strong style="background:rgba(255,255,255,0.1);padding:2px 6px;border-radius:4px;color:#5eead4;">' + k + '</strong>';
h += '<span style="text-align:right;max-width:250px;">' + shortcuts[mapKey].desc + '</span>';
h += '</li>';
}
});
h += '</ul>';
h += '<button onclick="document.getElementById(\'shortcuts-help\').remove();" style="width:100%;padding:10px;background:#7c6ff7;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:bold;">Cerrar (Esc)</button>';
div.innerHTML = h;
document.body.appendChild(div);
}
})();