(function(window) {
'use strict';
var DB_NAME = 'ventrix-offline-db';
var DB_VERSION = 1;
var STORE_NAME = 'offline-queue';
var SYNC_INTERVAL = 5000; 
var MAX_RETRIES = 10;
var db = null;
var isSyncing = false;
var syncTimer = null;
var statusIndicator = null;
function openDB() {
return new Promise(function(resolve, reject) {
if (db) return resolve(db);
var req = window.indexedDB.open(DB_NAME, DB_VERSION);
req.onupgradeneeded = function(e) {
var d = e.target.result;
if (!d.objectStoreNames.contains(STORE_NAME)) {
var store = d.createObjectStore(STORE_NAME, { keyPath: 'id', autoIncrement: true });
store.createIndex('status', 'status', { unique: false });
store.createIndex('type', 'type', { unique: false });
store.createIndex('created', 'created', { unique: false });
}
};
req.onsuccess = function(e) {
db = e.target.result;
resolve(db);
};
req.onerror = function(e) {
console.error('[OfflineQueue] Error opening IndexedDB:', e.target.error);
reject(e.target.error);
};
});
}
function enqueue(type, payload) {
return openDB().then(function(database) {
return new Promise(function(resolve, reject) {
var tx = database.transaction(STORE_NAME, 'readwrite');
var store = tx.objectStore(STORE_NAME);
var record = {
type: type, 
payload: payload, 
status: 'pending', 
retries: 0,
created: new Date().toISOString(),
lastAttempt: null,
errorMessage: null
};
var req = store.add(record);
req.onsuccess = function() {
updateStatusIndicator();
resolve(req.result);
};
req.onerror = function() { reject(req.error); };
});
});
}
function getPending() {
return openDB().then(function(database) {
return new Promise(function(resolve, reject) {
var tx = database.transaction(STORE_NAME, 'readonly');
var store = tx.objectStore(STORE_NAME);
var idx = store.index('status');
var req = idx.getAll(IDBKeyRange.only('pending'));
var results = [];
req.onsuccess = function() { resolve(req.result || []); };
req.onerror = function() { reject(req.error); };
});
});
}
function getAll() {
return openDB().then(function(database) {
return new Promise(function(resolve, reject) {
var tx = database.transaction(STORE_NAME, 'readonly');
var store = tx.objectStore(STORE_NAME);
var req = store.getAll();
req.onsuccess = function() { resolve(req.result || []); };
req.onerror = function() { reject(req.error); };
});
});
}
function countPending() {
return openDB().then(function(database) {
return new Promise(function(resolve, reject) {
var tx = database.transaction(STORE_NAME, 'readonly');
var store = tx.objectStore(STORE_NAME);
var idx = store.index('status');
var req = idx.count(IDBKeyRange.only('pending'));
req.onsuccess = function() { resolve(req.result || 0); };
req.onerror = function() { reject(req.error); };
});
});
}
function updateRecord(id, updates) {
return openDB().then(function(database) {
return new Promise(function(resolve, reject) {
var tx = database.transaction(STORE_NAME, 'readwrite');
var store = tx.objectStore(STORE_NAME);
var reqGet = store.get(id);
reqGet.onsuccess = function() {
var record = reqGet.result;
if (!record) { reject(new Error('Record not found: ' + id)); return; }
for (var k in updates) { record[k] = updates[k]; }
var reqPut = store.put(record);
reqPut.onsuccess = function() { resolve(record); };
reqPut.onerror = function() { reject(reqPut.error); };
};
reqGet.onerror = function() { reject(reqGet.error); };
});
});
}
function deleteRecord(id) {
return openDB().then(function(database) {
return new Promise(function(resolve, reject) {
var tx = database.transaction(STORE_NAME, 'readwrite');
var store = tx.objectStore(STORE_NAME);
var req = store.delete(id);
req.onsuccess = function() { resolve(); };
req.onerror = function() { reject(req.error); };
});
});
}
function clearAll() {
return openDB().then(function(database) {
return new Promise(function(resolve, reject) {
var tx = database.transaction(STORE_NAME, 'readwrite');
var store = tx.objectStore(STORE_NAME);
var req = store.clear();
req.onsuccess = function() { updateStatusIndicator(); resolve(); };
req.onerror = function() { reject(req.error); };
});
});
}
function mostrarAlertaConflicto(record) {
var parts = (record.errorMessage || '').split('|');
var producto = parts[1] || 'Producto';
var pedido = (parts[2] || '').replace('Pedido: ', '');
var disponible = (parts[3] || '').replace('Disponible: ', '');
var msg = '⚠️ CONFLICTO DE STOCK AL SINCRONIZAR ⚠️\n\n' +
'Producto: ' + producto + '\n' +
'Cantidad vendida (offline): ' + pedido + '\n' +
'Stock real actual: ' + disponible + '\n\n' +
'Otro usuario ya vendió este producto mientras estabas offline.\n' +
'La venta NO se pudo procesar en el sistema.\n' +
'Revisa el inventario y contacta al cliente si es necesario.';
if (window.toast) {
window.toast('⚠️ Conflicto: ' + producto + ' sin stock suficiente. Revisa.', 'err');
}
mostrarModalConflicto(producto, pedido, disponible, record);
}
function mostrarModalConflicto(producto, pedido, disponible, record) {
var prev = document.getElementById('conflict-modal');
if (prev) prev.remove();
var overlay = document.createElement('div');
overlay.id = 'conflict-overlay';
overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,0.7);backdrop-filter:blur(4px);z-index:99999;display:flex;align-items:center;justify-content:center';
var modal = document.createElement('div');
modal.id = 'conflict-modal';
modal.style.cssText = 'background:var(--bg-card,#1a1a2e);border:2px solid #f87171;border-radius:16px;padding:28px;max-width:460px;width:90%;box-shadow:0 12px 40px rgba(248,113,113,.3);color:var(--text-primary,#e8eaf0);text-align:center';
var icon = document.createElement('div');
icon.textContent = '⚠️';
icon.style.cssText = 'font-size:48px;margin-bottom:12px';
var title = document.createElement('h3');
title.textContent = 'Conflicto de Stock al Sincronizar';
title.style.cssText = 'margin:0 0 12px 0;color:#f87171;font-size:18px';
var body = document.createElement('p');
body.style.cssText = 'font-size:14px;line-height:1.6;margin:0 0 8px 0;color:var(--text-secondary,#9498b0)';
body.innerHTML = '<strong>' + producto + '</strong><br>' +
'Vendiste: <strong>' + pedido + '</strong> unidades<br>' +
'Stock real: <strong>' + disponible + '</strong> unidades<br>' +
'<small style="color:#fbbf24;display:block;margin-top:8px">Otro usuario vendió este producto mientras estabas offline. La venta del cliente ya se cobró pero el sistema ya no tiene stock para descontar.</small>';
var btnRow = document.createElement('div');
btnRow.style.cssText = 'display:flex;gap:8px;margin-top:20px;flex-wrap:wrap;justify-content:center';
var btnAjustar = document.createElement('button');
btnAjustar.textContent = '📦 Ir a Inventario';
btnAjustar.style.cssText = 'padding:10px 18px;background:#fbbf24;color:#000;border:none;border-radius:8px;cursor:pointer;font-weight:600;font-size:13px';
btnAjustar.addEventListener('click', function() {
window.location.href = 'productos.php';
});
var btnCerrar = document.createElement('button');
btnCerrar.textContent = 'Entendido';
btnCerrar.style.cssText = 'padding:10px 24px;background:#7c6ff7;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:600;font-size:13px';
btnCerrar.addEventListener('click', function() {
overlay.remove();
if (window.OfflineQueue) {
window.OfflineQueue.updateRecord(record.id, { status: 'acknowledged' }).catch(function(){});
}
});
var btnReporte = document.createElement('button');
btnReporte.textContent = '📋 Reporte';
btnReporte.style.cssText = 'padding:10px 18px;background:transparent;color:var(--text-primary,#e8eaf0);border:1px solid var(--border-subtle,rgba(255,255,255,0.1));border-radius:8px;cursor:pointer;font-weight:600;font-size:13px';
btnReporte.addEventListener('click', function() {
window.location.href = 'reportes.php';
});
btnRow.appendChild(btnAjustar);
btnRow.appendChild(btnReporte);
btnRow.appendChild(btnCerrar);
modal.appendChild(icon);
modal.appendChild(title);
modal.appendChild(body);
modal.appendChild(btnRow);
overlay.appendChild(modal);
document.body.appendChild(overlay);
overlay.addEventListener('keydown', function(e) {
if (e.key === 'Escape') { overlay.remove(); }
});
}
function syncOne(record) {
return updateRecord(record.id, { status: 'syncing' }).then(function() {
var endpoint, method, body;
var payload = Object.assign({}, record.payload || {});
if (!payload.csrf_token) payload.csrf_token = document.querySelector('meta[name="csrf-token"]')?.content || '';
switch (record.type) {
case 'venta':
endpoint = 'procesar_venta.php';
method = 'POST';
body = JSON.stringify(payload);
break;
case 'ajuste_stock':
endpoint = 'actualizar_stock.php';
method = 'POST';
body = JSON.stringify(payload);
break;
case 'guardar_cliente':
endpoint = 'guardar_cliente.php';
method = 'POST';
body = JSON.stringify(payload);
break;
case 'gasto':
endpoint = 'gastos.php';
method = 'POST';
body = encodeFormData(payload);
break;
case 'cierre_caja':
endpoint = 'cierre_caja.php';
method = 'POST';
body = encodeFormData(payload);
break;
default:
return updateRecord(record.id, { status: 'failed', errorMessage: 'Unknown operation type: ' + record.type });
}
return fetch(endpoint, {
method: method,
headers: method === 'POST' && record.type === 'venta' ? { 'Content-Type': 'application/json' } : (record.type === 'ajuste_stock' || record.type === 'guardar_cliente' ? { 'Content-Type': 'application/json' } : { 'Content-Type': 'application/x-www-form-urlencoded' }),
body: body
}).then(function(res) {
return res.json().then(function(data) {
if (data.success) {
return updateRecord(record.id, { status: 'synced', lastAttempt: new Date().toISOString() });
} else {
var errMsg = data.message || 'Server error';
if (errMsg.indexOf('STOCK_CONFLICT') === 0) {
return updateRecord(record.id, {
status: 'conflict',
lastAttempt: new Date().toISOString(),
retries: record.retries + 1,
errorMessage: errMsg
}).then(function(updated) {
mostrarAlertaConflicto(updated);
return updated;
});
}
return updateRecord(record.id, {
status: record.retries >= MAX_RETRIES ? 'failed' : 'pending',
lastAttempt: new Date().toISOString(),
retries: record.retries + 1,
errorMessage: errMsg
});
}
});
}).catch(function(err) {
return updateRecord(record.id, {
status: 'pending',
lastAttempt: new Date().toISOString(),
retries: record.retries + 1,
errorMessage: 'Network error: ' + err.message
});
});
});
}
function encodeFormData(data) {
var parts = [];
for (var key in data) {
if (data.hasOwnProperty(key)) {
parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(data[key]));
}
}
return parts.join('&');
}
function syncAll() {
if (isSyncing) return Promise.resolve({ synced: 0, failed: 0, pending: 0 });
if (!navigator.onLine) return Promise.resolve({ synced: 0, failed: 0, pending: 0, offline: true });
isSyncing = true;
return getPending().then(function(pending) {
if (pending.length === 0) {
isSyncing = false;
updateStatusIndicator();
limpiarRegistrosViejos(); 
return Promise.resolve({ synced: 0, failed: 0, pending: 0 });
}
var syncedCount = 0;
var failedCount = 0;
var conflictCount = 0;
var chain = Promise.resolve();
pending.forEach(function(record) {
chain = chain.then(function() {
return syncOne(record).then(function(updated) {
if (updated.status === 'synced') syncedCount++;
if (updated.status === 'failed') failedCount++;
if (updated.status === 'conflict') conflictCount++;
}).catch(function() {
failedCount++;
});
});
});
return chain.then(function() {
isSyncing = false;
updateStatusIndicator();
if (conflictCount > 0 && window.toast) {
window.toast('⚠️ ' + conflictCount + ' conflicto(s) de stock. Revisa inventario.', 'warn');
}
return { synced: syncedCount, failed: failedCount, conflict: conflictCount, pending: pending.length - syncedCount - failedCount - conflictCount };
});
}).catch(function(err) {
isSyncing = false;
updateStatusIndicator();
console.error('[OfflineQueue] Sync error:', err);
return { synced: 0, failed: 0, pending: 0, error: err.message };
});
}
function limpiarRegistrosViejos() {
return openDB().then(function(database) {
var tx = database.transaction(STORE_NAME, 'readwrite');
var store = tx.objectStore(STORE_NAME);
var req = store.getAll();
req.onsuccess = function() {
var now = new Date();
var records = req.result || [];
records.forEach(function(r) {
if (r.status === 'synced' || r.status === 'failed' || r.status === 'conflict' || r.status === 'acknowledged') {
var created = new Date(r.created);
var diffDays = (now - created) / (1000 * 60 * 60 * 24);
if (diffDays > 7) {
store.delete(r.id);
}
}
});
};
}).catch(function() {});
}
function startAutoSync() {
if (syncTimer) clearInterval(syncTimer);
syncTimer = setInterval(function() {
if (navigator.onLine && !isSyncing) {
countPending().then(function(cnt) {
if (cnt > 0) syncAll();
});
}
}, SYNC_INTERVAL);
}
function stopAutoSync() {
if (syncTimer) { clearInterval(syncTimer); syncTimer = null; }
}
function createStatusIndicator() {
if (statusIndicator || document.getElementById('offline-status-bar')) return;
var bar = document.createElement('div');
bar.id = 'offline-status-bar';
bar.style.cssText = 'position:fixed;top:0;left:0;right:0;z-index:99999;padding:4px 12px;text-align:center;font-size:13px;font-weight:600;transition:all 0.3s ease;display:none;';
document.body.insertBefore(bar, document.body.firstChild);
var badge = document.getElementById('offline-pending-badge');
if (!badge) {
badge = document.createElement('span');
badge.id = 'offline-pending-badge';
badge.style.cssText = 'display:none;position:fixed;bottom:16px;left:16px;background:#fbbf24;color:#000;padding:8px 14px;border-radius:20px;z-index:9998;font-weight:700;font-size:13px;cursor:pointer;box-shadow:0 4px 15px rgba(251,191,36,.4);animation:pulse-badge 2s infinite';
badge.title = 'Operaciones pendientes por sincronizar. Haz clic para intentar sincronizar ahora.';
badge.addEventListener('click', function() { syncAll(); });
document.body.appendChild(badge);
}
statusIndicator = bar;
updateStatusIndicator();
}
function updateStatusIndicator() {
if (!statusIndicator && !document.getElementById('offline-status-bar')) return;
var bar = document.getElementById('offline-status-bar');
var badge = document.getElementById('offline-pending-badge');
countPending().then(function(pendingCount) {
if (!navigator.onLine) {
if (bar) {
bar.style.display = 'block';
bar.style.background = '#e74c3c';
bar.style.color = '#fff';
bar.textContent = '⚡ Sin conexión — Las operaciones se guardarán localmente y se sincronizarán al reconectar (' + pendingCount + ' pendientes)';
}
if (badge) {
badge.style.display = pendingCount > 0 ? 'block' : 'none';
badge.textContent = '📤 ' + pendingCount + ' pendiente(s) — Sin conexión';
badge.style.background = '#e74c3c';
badge.style.color = '#fff';
}
} else if (pendingCount > 0) {
if (bar) {
bar.style.display = 'block';
bar.style.background = '#fbbf24';
bar.style.color = '#000';
bar.textContent = '🔄 Sincronizando ' + pendingCount + ' operación(es) pendiente(s)...';
}
if (badge) {
badge.style.display = 'block';
badge.textContent = '📤 ' + pendingCount + ' pendiente(s) — Sincronizando...';
badge.style.background = '#fbbf24';
badge.style.color = '#000';
}
} else {
if (bar) {

setTimeout(function() {
if (bar) bar.style.display = 'none';
}, 3000);
}
if (badge) {
badge.style.display = 'none';
}
}
});
}
function installVentaInterceptor() {
var originalFetch = window.fetch;
window.fetch = function(url, options) {
var urlStr = typeof url === 'string' ? url : url.url;
if (urlStr.indexOf('procesar_venta.php') === -1) {
return originalFetch.apply(this, arguments);
}
if (navigator.onLine) {
return originalFetch.apply(this, arguments).then(function(response) {
var cloned = response.clone();
return cloned.json().then(function(data) {
if (!data.success) {
var msg = (data.message || '').toLowerCase();
if (msg.indexOf('connection') >= 0 || msg.indexOf('timeout') >= 0 || msg.indexOf('database') >= 0 || msg.indexOf('server') >= 0 || msg.indexOf('error') >= 0) {
if (msg.indexOf('stock') >= 0 || msg.indexOf('pin') >= 0 || msg.indexOf('limite') >= 0 || msg.indexOf('monto') >= 0 || msg.indexOf('cliente') >= 0 || msg.indexOf('obligatoria') >= 0 || msg.indexOf('inválido') >= 0 || msg.indexOf('credito') >= 0) {
return response;
}
var body = options && options.body;
var payload;
try { payload = JSON.parse(body); } catch(e) { payload = null; }
if (payload && payload.productos) {
enqueue('venta', payload).then(function() {
updateStatusIndicator();
if (window.toast) window.toast('⚠️ Error del servidor. Venta guardada para sincronizar.', 'warn');
});
return new Response(JSON.stringify({
success: true,
id: 'offline-' + Date.now(),
total_bs: 0,
offline_queued: true,
message: 'Venta guardada localmente'
}), { status: 200, headers: { 'Content-Type': 'application/json' } });
}
}
}
return response;
}).catch(function() {
return response;
});
}).catch(function(err) {
var body = options && options.body;
var payload;
try { payload = JSON.parse(body); } catch(e) { payload = null; }
if (payload && payload.productos) {
enqueue('venta', payload).then(function() {
updateStatusIndicator();
if (window.toast) window.toast('📴 Sin conexión. Venta guardada localmente.', 'warn');
});
}
return new Response(JSON.stringify({
success: true,
id: 'offline-' + Date.now(),
total_bs: 0,
offline_queued: true,
message: 'Venta guardada localmente — se sincronizará al reconectar'
}), { status: 200, headers: { 'Content-Type': 'application/json' } });
});
}
var body = options && options.body;
var payload;
try { payload = JSON.parse(body); } catch(e) { payload = null; }
if (payload && payload.productos) {
return enqueue('venta', payload).then(function() {
updateStatusIndicator();
if (window.toast) window.toast('📴 Sin conexión. Venta guardada localmente.', 'warn');
return new Response(JSON.stringify({
success: true,
id: 'offline-' + Date.now(),
total_bs: 0,
offline_queued: true,
offline_warning: true,
message: 'Sin conexión — venta guardada localmente. Se sincronizará al reconectar.'
}), { status: 200, headers: { 'Content-Type': 'application/json' } });
});
}
return originalFetch.apply(this, arguments);
};
}
function installEventListeners() {
window.addEventListener('online', function() {
updateStatusIndicator();
if (window.toast) window.toast('🌐 Conexión restaurada. Sincronizando...', 'info');
syncAll().then(function(result) {
if (result.synced > 0 && window.toast) {
window.toast('✅ ' + result.synced + ' operación(es) sincronizada(s)', 'ok');
}
if (result.failed > 0 && window.toast) {
window.toast('⚠️ ' + result.failed + ' fallaron. Reintentando...', 'warn');
}
});
});
window.addEventListener('offline', function() {
updateStatusIndicator();
if (window.toast) window.toast('⚡ Sin conexión. Modo offline activado.', 'warn');
});
if ('serviceWorker' in navigator && 'SyncManager' in window) {
navigator.serviceWorker.ready.then(function(registration) {
registration.sync.register('ventrix-sync').catch(function(err) {
console.log('[OfflineQueue] Background Sync no disponible:', err);
});
});
}
}
function init() {
return openDB().then(function() {
createStatusIndicator();
installEventListeners();
installVentaInterceptor();
startAutoSync();
if (navigator.onLine) {
countPending().then(function(cnt) {
if (cnt > 0) {
if (window.toast) window.toast('🔄 ' + cnt + ' operación(es) pendiente(s). Sincronizando...', 'info');
syncAll();
}
});
}
updateStatusIndicator();
console.log('[OfflineQueue] ✅ Sistema offline inicializado');
}).catch(function(err) {
console.error('[OfflineQueue] ❌ Error inicializando:', err);
});
}
window.OfflineQueue = {
init: init,
enqueue: enqueue,
sync: syncAll,
syncOne: syncOne,
getPending: getPending,
getAll: getAll,
countPending: countPending,
clearAll: clearAll,
deleteRecord: deleteRecord,
updateRecord: updateRecord,
updateStatusIndicator: updateStatusIndicator,
isOnline: function() { return navigator.onLine; }
};
if (document.readyState === 'loading') {
document.addEventListener('DOMContentLoaded', init);
} else {
setTimeout(init, 200);
}
})(window);