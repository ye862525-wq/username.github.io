<?php
$page_title = '📋 Productos';
error_reporting(E_ALL); ini_set('display_errors', 0);
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/conexion.php';
if (!isset($_SESSION['uid'])) { header('Location: index.php'); exit; }
$tasa = obtenerTasa(); $esAdmin = ($_SESSION['urol'] ?? '') === 'admin';
$recargoActivo = 0; $recargoPct = 0;
try {
    $rc = $conexion->query("SELECT recargo_activo, recargo_pct FROM config LIMIT 1")->fetch();
    if ($rc) { $recargoActivo = intval($rc['recargo_activo'] ?? 0); $recargoPct = floatval($rc['recargo_pct'] ?? 0); }
} catch (Exception $e) {}
$cats = $conexion->query("SELECT id,nombre,icono FROM categorias ORDER BY nombre")->fetchAll();
?>

<?php include __DIR__ . '/sidebar.php'; ?>
<div class="contenedor" style="max-width:100%">
<div class="flex-between mb-20">
  <h2 style="border-bottom:3px solid #ddd;padding-bottom:8px">📋 Productos</h2>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a href="index.php" class="btn">← Volver</a>
    <a href="formulario_producto.php" class="btn btn-green">➕ Nuevo</a>
    <a href="etiquetas.php" class="btn">🖨️ Etiquetas</a>
    <a href="importar_excel.php" class="btn btn-blue">📤 Excel</a>
    <a href="exportar_inventario_pdf.php" target="_blank" class="btn btn-purple">📄 PDF</a>
  </div>
</div>

<div class="stats-row">
  <div class="stat-card"><div class="stat-label">Total</div><div class="stat-value" id="st-total">0</div></div>
  <div class="stat-card"><div class="stat-label">Valor Inventario</div><div class="stat-value text-blue" id="st-inv">Bs.0<br><small style="font-size:12px;color:#16a34a;" id="st-inv-usd">$0.00</small></div></div>
  <div class="stat-card"><div class="stat-label">Valor Venta</div><div class="stat-value text-green" id="st-venta">Bs.0<br><small style="font-size:12px;color:#16a34a;" id="st-venta-usd">$0.00</small></div></div>
  <div class="stat-card"><div class="stat-label">Ganancia Pot.</div><div class="stat-value text-purple" id="st-gan">Bs.0<br><small style="font-size:12px;color:#16a34a;" id="st-gan-usd">$0.00</small></div></div>
  <?php if ($recargoActivo && $recargoPct > 0): ?><div class="stat-card" style="border-color:#fd9e44"><div class="stat-label">Recargo</div><div class="stat-value" style="color:#fd9e44"><?php echo $recargoPct; ?>%</div></div><?php endif; ?>
</div>

<div class="flex-between mb-10">
  <input type="text" id="filtro" class="form-control form-control-lg" placeholder="🔍 Buscar por ID, Código o Nombre..." style="max-width:350px">
  <div style="display:flex;gap:8px">
    <select id="filtroStock" class="form-control" style="width:160px">
      <option value="todos">Todos</option>
      <option value="bajo">Stock Bajo (1-5)</option>
      <option value="agotado">Agotados (0)</option>
      <option value="ok">Con Stock (>0)</option>
    </select>
    <button onclick="filtrar()" class="btn btn-blue">🔄 Refrescar</button>
  </div>
</div>

<div class="table-wrap"><table style="min-width:1500px"><thead><tr>
  <th>ID</th><th>Código</th><th>Nombre</th><th>Img</th><th>Costo</th><th>Venta</th><th>Stock</th>
  <th>Margen Bs.</th><th>%</th><th>Días Inv.</th><th>Val. Inv. Bs.</th><th>Gan. Pot. Bs.</th>
  <th>⚖️</th><th>Acción</th></tr></thead><tbody id="tbody"></tbody></table>
  <div id="loading-indicator" style="text-align:center;padding:20px;display:none;color:#888">
    <span>⏳ Cargando más productos...</span>
  </div>
</div>

<template id="producto-fila-template">
  <tr style="cursor:pointer" title="Clic para editar">
    <td class="producto-id fw-bold"></td>
    <td class="producto-codigo"></td>
    <td class="producto-nombre fw-bold"></td>
    <td class="producto-img" style="text-align:center"></td>
    <td class="producto-costo"></td>
    <td class="producto-venta"></td>
    <td class="producto-stock"></td>
    <td class="producto-margen-bs fw-bold"></td>
    <td class="producto-margen-pct"></td>
    <td class="producto-dias-inv"></td>
    <td class="producto-valor-inv text-blue"></td>
    <td class="producto-ganancia-pot text-purple fw-bold"></td>
    <td class="producto-gramos" style="text-align:center"></td>
    <td class="producto-accion" style="text-align:center;white-space:nowrap"></td>
  </tr>
</template>

<div id="modal-editar" class="modal">
  <div class="modal-box" style="max-width:700px;max-height:90vh">
    <button class="modal-close" onclick="cerrarModalEditar()">&times;</button>
    <h2 style="border-bottom:1px solid var(--border-subtle);padding-bottom:10px;margin-bottom:16px">✏️ Editar Producto</h2>
    <form id="form-editar" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:14px" novalidate>
      <input type="hidden" id="edit-id-original">

      <div class="form-group"><label>ID:</label><input type="number" id="edit-id" class="form-control form-control-lg" placeholder="ID del producto" min="1" required></div>

      <div class="grid-2" style="gap:10px">
        <div class="form-group"><label>Nombre:</label><input type="text" id="edit-nombre" class="form-control form-control-lg" required></div>
        <div class="form-group"><label>Código:</label><input type="text" id="edit-codigo" class="form-control form-control-lg"></div>
      </div>

      <div class="grid-2" style="gap:10px">
        <div class="form-group"><label>Costo Bs.:</label><input type="number" id="edit-costo-bs" class="form-control form-control-lg" step="any" min="0" required></div>
        <div class="form-group"><label>Costo USD:</label><input type="number" id="edit-costo-usd" class="form-control form-control-lg" step="any" min="0" oninput="calcEditMargen()"></div>
      </div>

      <div class="grid-2" style="gap:10px">
        <div class="form-group"><label>Precio Venta Bs.:</label><input type="number" id="edit-precio-bs" class="form-control form-control-lg" step="any" min="0" required></div>
        <div class="form-group"><label>Precio Venta USD:</label><input type="number" id="edit-precio-usd" class="form-control form-control-lg" step="any" min="0" oninput="usdEditABs('precio')"></div>
      </div>

      <div class="grid-2" style="gap:10px">
        <div class="form-group"><label>Precio Mayor Bs.:</label><input type="number" id="edit-pmayor-bs" class="form-control form-control-lg" step="any" min="0"></div>
        <div class="form-group"><label>Precio Mayor USD:</label><input type="number" id="edit-pmayor-usd" class="form-control form-control-lg" step="any" min="0" oninput="usdEditABs('pmayor')"></div>
      </div>

      <div class="grid-2" style="gap:10px">
        <div class="form-group"><label>Cant. Mín. Mayor:</label><input type="number" id="edit-cant-mayor" class="form-control form-control-lg" min="0"></div>
        <div class="form-group"><label>% Margen:</label><input type="number" id="edit-margen" class="form-control form-control-lg" step="any" min="0" oninput="calcEditMargen()"></div>
      </div>

      <div class="grid-2" style="gap:10px">
        <div class="form-group"><label>Stock:</label><input type="number" id="edit-stock" class="form-control form-control-lg" min="0" required></div>
        <div class="form-group"><label>Categoría:</label><select id="edit-categoria" class="form-control form-control-lg" required><?php foreach($cats as $c):?><option value="<?=$c['id']?>"><?=$c['icono'].' '.htmlspecialchars($c['nombre'])?></option><?php endforeach;?></select></div>
      </div>

      <div style="display:flex;align-items:center;gap:12px">
        <label class="chk-label"><input type="checkbox" id="edit-gramos" value="1"> ⚖️ Vender por gramos</label>
      </div>

      <div class="form-group">
        <label>📷 Imagen:</label>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
          <input type="text" id="edit-imagen-url" class="form-control form-control-lg" placeholder="URL de la imagen..." style="flex:1;min-width:200px">
          <input type="file" id="edit-imagen-file" accept="image/*" onchange="previewEditImagen(this)" style="display:none">
          <button type="button" class="btn btn-blue" onclick="document.getElementById('edit-imagen-file').click()">📁 Subir</button>
        </div>
        <div id="edit-img-preview" style="margin-top:8px;display:none"><img id="edit-img-preview-el" style="max-width:200px;max-height:200px;border-radius:8px;border:1px solid #ddd"></div>
      </div>

      <div style="display:flex;gap:10px">
        <button type="submit" class="btn btn-green btn-block btn-lg" form="form-editar">💾 Guardar Cambios</button>
        <button type="button" class="btn btn-red" onclick="cerrarModalEditar()">Cancelar</button>
      </div>
    </form>
  </div>
</div>

<script>
const T = Number(<?php echo json_encode($tasa, JSON_NUMERIC_CHECK); ?>) || 0;
const RACT = Number(<?php echo json_encode($recargoActivo, JSON_NUMERIC_CHECK); ?>) || 0;
const RPCT = Number(<?php echo json_encode($recargoPct, JSON_NUMERIC_CHECK); ?>) || 0;
let P = [];
let tm = null;
let currentPage = 1;
let isLoading = false;
let hasMore = true;
let currentFilterQuery = '';
let currentFilterStock = 'todos';

function safeNumber(value, fallback = 0) {
  const parsed = Number(value);
  return Number.isFinite(parsed) ? parsed : fallback;
}

function formatStock(value) {
  const n = safeNumber(value, 0);
  if (!Number.isFinite(n)) return '0';
  if (Number.isInteger(n)) return String(n);
  return n.toFixed(2).replace(/\.0+$|(?<=\.\d)0+$/g, '').replace(/\.$/, '');
}

function formatMoneyBs(value) {
  return 'Bs. ' + safeNumber(value, 0).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function formatMoneyUsd(value) {
  return '$' + safeNumber(value, 0).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function calcPvConRecargo(pv) {
  return RACT && RPCT > 0 ? safeNumber(pv) * (1 + (RPCT / 100)) : safeNumber(pv);
}

function esc(value) {
  const el = document.createElement('div');
  el.textContent = value == null ? '' : String(value);
  return el.innerHTML;
}

function appendProductsToTable(productsToAppend) {
  const tbody = document.getElementById('tbody');
  const template = document.getElementById('producto-fila-template');
  const fragment = document.createDocumentFragment();

  productsToAppend.forEach((x) => {
    const clone = template.content.cloneNode(true);
    const tr = clone.querySelector('tr');

    const ct = safeNumber(x.costo_bs, 0);
    const pv = safeNumber(x.precio_bs, 0);
    const st = safeNumber(x.stock, 0);
    const mg = pv - ct;
    const pc = ct > 0 ? (mg / ct) * 100 : 0;
    const stockBadge = st <= 0 ? 'badge-red' : (st <= 5 ? 'badge-yellow' : 'badge-green');
    const margenClass = mg >= 0 ? 'text-green' : 'text-red';
    
    // MUESTRA EL NÚMERO JUNTO CON LA ETIQUETA
    const stockText = st <= 0 ? 'AGOTADO (0)' : (st <= 5 ? `BAJO (${formatStock(st)})` : formatStock(st));
    
    const usdCosto = T > 0 ? (ct / T) : 0;
    const usdVenta = T > 0 ? (pv / T) : 0;

    tr.id = 'r-' + x.id;
    tr.dataset.id = x.id;

    clone.querySelector('.producto-id').innerHTML = `<b>#${x.id}</b>`;
    clone.querySelector('.producto-codigo').textContent = x.codigo || '—';
    clone.querySelector('.producto-nombre').textContent = x.nombre || 'Sin nombre';
    clone.querySelector('.producto-img').innerHTML = x.imagen_url ? `<img src="${esc(x.imagen_url)}" alt="Producto" loading="lazy" style="width:40px;height:40px;object-fit:cover;border-radius:6px;border:1px solid #e5e7eb" onerror="this.style.display='none'">` : '—';
    clone.querySelector('.producto-costo').innerHTML = `<div>${formatMoneyBs(ct)}</div><small style="color:#6b7280">${formatMoneyUsd(usdCosto)}</small>`;
    clone.querySelector('.producto-venta').innerHTML = `<div>${formatMoneyBs(pv)}</div><small style="color:#6b7280">${formatMoneyUsd(usdVenta)}</small>${(RACT && RPCT > 0 ? ` <small style="color:#fd9e44">+${RPCT}%</small>` : '')}`;
    clone.querySelector('.producto-stock').innerHTML = `<span class="badge ${stockBadge}">${stockText}</span>`;
    clone.querySelector('.producto-margen-bs').textContent = `${(mg >= 0 ? '+' : '')}${formatMoneyBs(mg)}`;
    clone.querySelector('.producto-margen-bs').className = `producto-margen-bs fw-bold ${margenClass}`;
    clone.querySelector('.producto-margen-pct').textContent = `${pc.toFixed(1)}%`;
    clone.querySelector('.producto-margen-pct').className = `producto-margen-pct ${margenClass}`;
    
    var diasInv = (x.venta_diaria > 0) ? (st / x.venta_diaria) : 999;
    var diasInvTxt = diasInv >= 999 ? '∞' : Math.round(diasInv);
    clone.querySelector('.producto-dias-inv').textContent = diasInvTxt;

    clone.querySelector('.producto-valor-inv').textContent = formatMoneyBs(ct * st);
    clone.querySelector('.producto-ganancia-pot').textContent = formatMoneyBs(mg * st);
    clone.querySelector('.producto-gramos').innerHTML = Number(x.vender_gramos) === 1 ? '<span title="Venta por gramos">⚖️</span>' : '—';
    
    const btnEditar = document.createElement('button');
    btnEditar.className = 'btn btn-sm btn-blue';
    btnEditar.innerHTML = '✏️';
    btnEditar.title = 'Editar completo';
    btnEditar.onclick = () => abrirEditar(x.id);

    const btnClonar = document.createElement('button');
    btnClonar.className = 'btn btn-sm btn-purple';
    btnClonar.innerHTML = '🧬';
    btnClonar.title = 'Clonar producto';
    btnClonar.onclick = (e) => { e.stopPropagation(); clonarProducto(x.id); };

    const btnEliminar = document.createElement('button');
    btnEliminar.className = 'btn btn-sm btn-red';
    btnEliminar.innerHTML = '🗑';
    btnEliminar.onclick = () => eliminar(x.id);

    clone.querySelector('.producto-accion').append(btnEditar, ' ', btnClonar, ' ', btnEliminar);

    tr.addEventListener('click', (event) => {
      if (event.target.closest('button')) return;
      abrirEditar(x.id);
    });

    fragment.appendChild(clone);
  });

  tbody.appendChild(fragment);
}

function cargar(isInitialLoadCall = false) {
  if (isInitialLoadCall) {
    isLoading = false;
    hasMore = true;
  }

  if (isLoading || !hasMore) return;
  isLoading = true;
  
  const loadingIndicator = document.getElementById('loading-indicator');
  if (loadingIndicator) loadingIndicator.style.display = 'block';

  if (currentPage === 1) {
    P = [];
  }

  const xhr = new XMLHttpRequest();
  const endpoint = `obtener_todos_productos.php?page=${currentPage}&limit=50&filtro=${encodeURIComponent(currentFilterQuery)}&filtroStock=${encodeURIComponent(currentFilterStock)}`;
  
  xhr.open('GET', endpoint, true);
  xhr.setRequestHeader('Accept', 'application/json');

  xhr.onload = function() {
    isLoading = false;
    if (loadingIndicator) loadingIndicator.style.display = 'none';

    if (xhr.status >= 200 && xhr.status < 300) {
      try {
        const d = JSON.parse(xhr.responseText);
        if (d && d.success) {
          const nuevosProductos = Array.isArray(d.productos) ? d.productos : [];
          const tbody = document.getElementById('tbody');

          if (nuevosProductos.length === 0 && currentPage === 1) {
            if (tbody) tbody.innerHTML = '<tr><td colspan="14" style="text-align:center;color:#888;padding:25px">Sin productos que coincidan con los filtros</td></tr>';
            hasMore = false;
            stats();
            return;
          }

          P.push(...nuevosProductos);
          appendProductsToTable(nuevosProductos);
          stats();
          
          hasMore = Boolean(d.has_more);
          currentPage++;
        } else {
          hasMore = false;
          alert('Error: ' + (d && d.message ? d.message : 'Error al cargar productos'));
        }
      } catch (e) {
        hasMore = false;
        console.error("Error al procesar JSON:", e, xhr.responseText);
        alert('Respuesta del servidor no válida');
      }
    } else {
      hasMore = false;
      alert('Error en servidor HTTP: ' + xhr.status);
    }
  };

  xhr.onerror = function() {
    isLoading = false;
    hasMore = false;
    if (loadingIndicator) loadingIndicator.style.display = 'none';
    alert('Error de conexión a la red');
  };

  xhr.send();
}

function stats() {
  let total = 0;
  let valorInventario = 0;
  let valorVenta = 0;
  let gananciaPotencial = 0;

  P.forEach((x) => {
    const ct = safeNumber(x.costo_bs, 0);
    const pv = safeNumber(x.precio_bs, 0);
    const st = safeNumber(x.stock, 0);
    const pvFinal = calcPvConRecargo(pv);
    total += 1;
    valorInventario += ct * st;
    valorVenta += pvFinal * st;
    gananciaPotencial += (pv - ct) * st;
  });

  const valorInventarioUsd = T > 0 ? valorInventario / T : 0;
  const valorVentaUsd = T > 0 ? valorVenta / T : 0;
  const gananciaPotencialUsd = T > 0 ? gananciaPotencial / T : 0;

  document.getElementById('st-total').textContent = String(total);
  document.getElementById('st-inv').innerHTML = formatMoneyBs(valorInventario) + '<br><small style="font-size:12px;color:#16a34a;">' + formatMoneyUsd(valorInventarioUsd) + '</small>';
  document.getElementById('st-venta').innerHTML = formatMoneyBs(valorVenta) + '<br><small style="font-size:12px;color:#16a34a;">' + formatMoneyUsd(valorVentaUsd) + '</small>';
  document.getElementById('st-gan').innerHTML = formatMoneyBs(gananciaPotencial) + '<br><small style="font-size:12px;color:#16a34a;">' + formatMoneyUsd(gananciaPotencialUsd) + '</small>';
}

function filtrar() {
  clearTimeout(tm);
  tm = setTimeout(() => {
    const fInput = document.getElementById('filtro');
    const sInput = document.getElementById('filtroStock');
    
    currentFilterQuery = fInput ? fInput.value.trim().toLowerCase() : '';
    currentFilterStock = sInput ? sInput.value : 'todos';

    P = [];
    currentPage = 1;
    const tbody = document.getElementById('tbody');
    if (tbody) tbody.innerHTML = '';
    
    cargar(true);
  }, 300);
}

function eliminar(id) {
  if (!confirm('¿Eliminar #' + id + '?')) return;
  const fd = new FormData();
  fd.append('accion', 'eliminar');
  fd.append('id', String(id));
  fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');

  const xhr = new XMLHttpRequest();
  xhr.open('POST', 'editar_eliminar_producto.php', true);
  xhr.onload = function() {
    if (xhr.status >= 200 && xhr.status < 300) {
      try {
        const d = JSON.parse(xhr.responseText);
        if (d && d.success) {
          P = P.filter((x) => Number(x.id) !== Number(id));
          document.getElementById('r-' + id)?.remove();
          stats();
          toast('🗑️ Eliminado');
        } else {
          toast('❌ ' + (d && d.message ? d.message : 'Error'));
        }
      } catch (e) { toast('❌ Error procesando servidor'); }
    }
  };
  xhr.send(fd);
}

function toast(msg) {
  let c = document.getElementById('toast-container');
  if (!c) {
    c = document.createElement('div');
    c.id = 'toast-container';
    c.className = 'toast-container';
    document.body.appendChild(c);
  }

  const t = document.createElement('div');
  t.className = 'toast toast-green';
  t.innerHTML = '<span>' + esc(msg) + '</span><button class="toast-close" onclick="this.parentElement.remove()">&times;</button>';
  c.appendChild(t);
  setTimeout(() => { if (t.parentNode) t.remove(); }, 3000);
}

function clonarProducto(id) {
    const p = P.find((x) => Number(x.id) === Number(id));
    if (!p) return;
    window.location.href = `formulario_producto.php?clonar=${id}`;
}

function abrirEditar(id) {
  const p = P.find((x) => Number(x.id) === Number(id));
  if (!p) return;

  document.getElementById('edit-id-original').value = id;
  document.getElementById('edit-id').value = id;
  document.getElementById('edit-nombre').value = p.nombre || '';
  document.getElementById('edit-codigo').value = p.codigo || '';
  document.getElementById('edit-costo-bs').value = safeNumber(p.costo_bs, 0);
  document.getElementById('edit-costo-usd').value = safeNumber(p.costo_usd, 0);
  document.getElementById('edit-precio-bs').value = safeNumber(p.precio_bs, 0);
  document.getElementById('edit-precio-usd').value = safeNumber(p.precio_usd, 0);
  document.getElementById('edit-pmayor-bs').value = safeNumber(p.precio_mayor_bs, 0);
  document.getElementById('edit-pmayor-usd').value = safeNumber(p.precio_mayor_usd, 0);
  document.getElementById('edit-cant-mayor').value = safeNumber(p.cant_mayor, 0);
  document.getElementById('edit-margen').value = p.margen_pct ?? '';
  document.getElementById('edit-stock').value = safeNumber(p.stock, 0);
  document.getElementById('edit-categoria').value = p.categoria_id || 1;
  document.getElementById('edit-gramos').checked = Number(p.vender_gramos) === 1;
  document.getElementById('edit-imagen-url').value = p.imagen_url || '';

  const prev = document.getElementById('edit-img-preview');
  const previewEl = document.getElementById('edit-img-preview-el');
  if (p.imagen_url) {
    prev.style.display = 'block';
    previewEl.src = p.imagen_url;
  } else {
    prev.style.display = 'none';
    previewEl.removeAttribute('src');
  }

  document.getElementById('edit-imagen-file').value = '';
  document.getElementById('modal-editar').classList.add('on');
}

function cerrarModalEditar() {
  document.getElementById('modal-editar').classList.remove('on');
}

document.getElementById('modal-editar').addEventListener('click', (e) => {
  if (e.target === e.currentTarget) cerrarModalEditar();
});

function usdEditABs(tipo) {
  const usd = safeNumber(document.getElementById('edit-' + tipo + '-usd').value, 0);
  const bsEl = document.getElementById('edit-' + tipo + '-bs');
  if (usd > 0 && bsEl) {
    bsEl.value = (usd * T).toFixed(2);
    if (tipo === 'precio') {
      syncEditMargenDesdePrecio();
    }
  }
}

function calcEditMargen() {
  const ct = safeNumber(document.getElementById('edit-costo-bs').value, 0);
  const mp = safeNumber(document.getElementById('edit-margen').value, 0);
  if (ct > 0 && mp > 0) {
    document.getElementById('edit-precio-bs').value = (ct * (1 + (mp / 100))).toFixed(2);
  }
}

function syncEditMargenDesdePrecio() {
  const ct = safeNumber(document.getElementById('edit-costo-bs').value, 0);
  const pv = safeNumber(document.getElementById('edit-precio-bs').value, 0);
  const margenEl = document.getElementById('edit-margen');
  if (!margenEl || !(safeNumber(margenEl.value, 0) > 0)) return;
  if (ct > 0 && pv > 0) {
    const margenActual = ((pv - ct) / ct) * 100;
    margenEl.value = margenActual.toFixed(2);
  }
}

function previewEditImagen(input) {
  const f = input.files[0];
  if (!f) return;
  if (f.size > 2 * 1024 * 1024) {
    alert('Archivo muy grande (máx 2MB)');
    input.value = '';
    return;
  }
  const reader = new FileReader();
  reader.onload = function (e) {
    document.getElementById('edit-img-preview').style.display = 'block';
    document.getElementById('edit-img-preview-el').src = e.target.result;
  };
  reader.readAsDataURL(f);
}

function validarEdicion() {
  const idOrig = parseInt(document.getElementById('edit-id-original').value || '0', 10);
  const nuevoId = parseInt(document.getElementById('edit-id').value || '0', 10);
  const nombre = (document.getElementById('edit-nombre').value || '').trim();
  const costoBs = safeNumber(document.getElementById('edit-costo-bs').value, NaN);
  const precioBs = safeNumber(document.getElementById('edit-precio-bs').value, NaN);
  const stock = safeNumber(document.getElementById('edit-stock').value, NaN);
  const categoriaId = parseInt(document.getElementById('edit-categoria').value || '0', 10);
  const margenPct = safeNumber(document.getElementById('edit-margen').value, NaN);

  if (!idOrig || !nuevoId || nuevoId <= 0) { toast('El ID del producto es obligatorio'); return false; }
  if (!nombre) { toast('El nombre del producto es obligatorio'); return false; }
  if (!categoriaId || categoriaId <= 0) { toast('Debes seleccionar una categoría'); return false; }
  if (!Number.isFinite(costoBs) || costoBs < 0) { toast('El costo no puede estar vacío ni ser negativo'); return false; }
  if (!Number.isFinite(precioBs) || precioBs <= 0) { toast('El precio de venta debe ser mayor que cero'); return false; }
  if (!Number.isFinite(stock) || stock < 0) { toast('El stock no puede ser negativo'); return false; }
  if (Number.isFinite(margenPct) && margenPct < 0) { toast('El margen no puede ser negativo'); return false; }
  if (precioBs < costoBs) { toast('El precio de venta no puede ser menor que el costo'); return false; }

  return true;
}

function guardarEdicion() {
  if (!validarEdicion()) return;

  const idOrig = parseInt(document.getElementById('edit-id-original').value, 10);
  const nuevoId = parseInt(document.getElementById('edit-id').value, 10);
  const nm = document.getElementById('edit-nombre').value.trim();

  const fd = new FormData();
  fd.append('accion', nuevoId !== idOrig ? 'actualizar_id' : 'actualizar');
  fd.append('id', String(idOrig));
  fd.append('nuevo_id', String(nuevoId));
  fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
  fd.append('nombre', nm);
  fd.append('codigo', document.getElementById('edit-codigo').value.trim());
  fd.append('costo_bs', document.getElementById('edit-costo-bs').value);
  fd.append('costo_usd', document.getElementById('edit-costo-usd').value);
  fd.append('precio_bs', document.getElementById('edit-precio-bs').value);
  fd.append('precio_usd', document.getElementById('edit-precio-usd').value);
  fd.append('precio_mayor_bs', document.getElementById('edit-pmayor-bs').value);
  fd.append('precio_mayor_usd', document.getElementById('edit-pmayor-usd').value);
  fd.append('cant_mayor', document.getElementById('edit-cant-mayor').value);
  fd.append('margen_pct', document.getElementById('edit-margen').value);
  fd.append('stock', document.getElementById('edit-stock').value);
  fd.append('categoria_id', document.getElementById('edit-categoria').value);
  fd.append('vender_gramos', document.getElementById('edit-gramos').checked ? '1' : '0');
  fd.append('imagen_url', document.getElementById('edit-imagen-url').value.trim());

  const imgFile = document.getElementById('edit-imagen-file').files[0];
  if (imgFile) fd.append('imagen_file', imgFile);

  const xhr = new XMLHttpRequest();
  xhr.open('POST', 'editar_eliminar_producto.php', true);
  xhr.onload = function() {
    if (xhr.status >= 200 && xhr.status < 300) {
      try {
        const d = JSON.parse(xhr.responseText);
        if (d && d.success) {
          cerrarModalEditar();
          filtrar();
          toast('✅ Producto actualizado');
        } else {
          toast('❌ ' + (d && d.message ? d.message : 'Error'));
        }
      } catch (e) { toast('❌ Error al procesar respuesta'); }
    }
  };
  xhr.send(fd);
}

document.getElementById('edit-costo-bs').addEventListener('input', syncEditMargenDesdePrecio);
document.getElementById('edit-precio-bs').addEventListener('input', syncEditMargenDesdePrecio);
document.getElementById('edit-costo-usd').addEventListener('input', function() { setTimeout(syncEditMargenDesdePrecio, 80); });
document.getElementById('edit-precio-usd').addEventListener('input', function() { setTimeout(syncEditMargenDesdePrecio, 80); });

document.getElementById('form-editar').addEventListener('submit', (e) => {
  e.preventDefault();
  guardarEdicion();
});

document.getElementById('filtro').addEventListener('input', filtrar);
document.getElementById('filtroStock').addEventListener('change', filtrar);

window.addEventListener('scroll', () => {
  if (window.innerHeight + window.scrollY >= document.body.offsetHeight - 300) {
    cargar(false);
  }
});

// Carga inicial
cargar(true);
</script>

<div class="stat-card" style="margin-top:20px">
  <h3>Ranking de Productos</h3>
  <?php
  $rank = $conexion->query("SELECT p.nombre, COALESCE(SUM(vi.cantidad), 0) as vendidos, COALESCE(SUM(vi.cantidad * (COALESCE(p.precio_bs, 0) - COALESCE(p.costo_bs, 0))), 0) as rentabilidad FROM productos p LEFT JOIN ventas_items vi ON vi.producto_id = p.id LEFT JOIN ventas v ON vi.venta_id = v.id AND v.anulada = 0 AND v.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY p.id ORDER BY vendidos DESC LIMIT 10")->fetchAll();
  ?>
  <table class="sortable"><thead><tr><th>#</th><th>Producto</th><th>Vendidos(30d)</th><th>Rentabilidad</th></tr></thead>
  <tbody>
    <?php $i = 0; foreach ($rank as $r): $i++; ?>
      <tr>
        <td><?= htmlspecialchars((string)$i, ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars((string)($r['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
        <td style="font-weight:700"><?= intval($r['vendidos'] ?? 0) ?></td>
        <td style="color:var(--accent)">Bs.<?= number_format(floatval($r['rentabilidad'] ?? 0), 2, ',', '.') ?></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
  </table>
</div>
<?php include __DIR__ . '/footer.php'; ?>