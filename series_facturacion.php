<?php
$page_title = '🧾 Facturación Fiscal · Ventrix';
/**
 * Ventrix v6.0 — Facturación Fiscal (Series, Numeración, CAI)
 * Control de series A/B/C, numeración consecutiva por tipo de documento.
 */
session_start(); 
require_once 'conexion.php';
require_once __DIR__ . '/helpers.php';

if (!verificarAdmin(false)) { 
    header('Location: index.php'); 
    exit; 
}

// PROCESAR PETICIÓN DE GUARDADO/EDICIÓN DE SERIE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar') {
    validarCSRFRequerido();
    header('Content-Type: application/json');
    try {
        $id = intval($_POST['id'] ?? 0); 
        $tipo = $_POST['tipo'] ?? ''; 
        $serie = trim($_POST['serie'] ?? '');
        $consecutivo = intval($_POST['consecutivo'] ?? 1); 
        $cai = trim($_POST['cai'] ?? '');
        $fecha_venc = !empty($_POST['fecha_vencimiento_cai']) ? $_POST['fecha_vencimiento_cai'] : null;
        $activo = intval($_POST['activo'] ?? 1);

        if ($id > 0) {
            $stmt = $conexion->prepare("UPDATE series_facturacion SET tipo = :t, serie = :s, consecutivo = :c, cai = :cai, fecha_vencimiento_cai = :fv, activo = :a WHERE id = :id");
            $stmt->execute([':t' => $tipo, ':s' => $serie, ':c' => $consecutivo, ':cai' => $cai, ':fv' => $fecha_venc, ':a' => $activo, ':id' => $id]);
        } else {
            $stmt = $conexion->prepare("INSERT INTO series_facturacion (tipo, serie, consecutivo, cai, fecha_vencimiento_cai, activo) VALUES (:t, :s, :c, :cai, :fv, :a)");
            $stmt->execute([':t' => $tipo, ':s' => $serie, ':c' => $consecutivo, ':cai' => $cai, ':fv' => $fecha_venc, ':a' => $activo]);
        }
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// OBTENER SERIES REGISTRADAS
$series = [];
try {
    $series = $conexion->query("SELECT * FROM series_facturacion ORDER BY tipo, serie")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $series = [];
}

$tipos = [
    'factura' => 'Factura',
    'nota_credito' => 'Nota de Crédito',
    'nota_debito' => 'Nota de Débito',
    'cotizacion' => 'Cotización',
    'orden_compra' => 'Orden de Compra',
    'guia_despacho' => 'Guía de Despacho'
];
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
.badge-activo {
    background-color: #dcfce7;
    color: #15803d;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}
.badge-inactivo {
    background-color: #fee2e2;
    color: #b91c1c;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}
.badge-vencido {
    background-color: #fef3c7;
    color: #b45309;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 11px;
    margin-left: 6px;
}
.form-grid-series {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    align-items: flex-end;
}
</style>

<div class="contenedor">
    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🧾 Facturación Fiscal — Series y Numeración</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <div id="status-msg" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold;"></div>

    <!-- FORMULARIO DE REGISTRO / EDICIÓN -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 id="form-titulo" style="margin-top:0; margin-bottom:15px; color:#1e293b;">➕ Configurar Nueva Serie</h3>
        <input type="hidden" id="f-id" value="0">
        
        <div class="form-grid-series">
            <div>
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Tipo Documento</label>
                <select id="f-tipo" class="form-control" style="width:180px;">
                    <?php foreach ($tipos as $k => $v): ?>
                        <option value="<?php echo $k; ?>"><?php echo $v; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Serie</label>
                <input id="f-serie" class="form-control" placeholder="A, B, F1..." style="width:110px;">
            </div>

            <div>
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Consecutivo Inicial</label>
                <input id="f-consecutivo" type="number" class="form-control" placeholder="1" value="1" style="width:130px;">
            </div>

            <div>
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">CAI (Opcional)</label>
                <input id="f-cai" class="form-control" placeholder="Código CAI / Fiscal" style="width:220px;">
            </div>

            <div>
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Vencimiento CAI</label>
                <input id="f-venc-cai" type="date" class="form-control" style="width:160px;">
            </div>

            <div>
                <label style="display:block; font-size:12px; font-weight:bold; color:#475569; margin-bottom:4px;">Estado</label>
                <select id="f-activo" class="form-control" style="width:110px;">
                    <option value="1">Activo</option>
                    <option value="0">Inactivo</option>
                </select>
            </div>

            <div>
                <button id="btn-guardar" onclick="guardarSerie()" class="btn btn-green">💾 Guardar Serie</button>
                <button id="btn-cancelar" onclick="limpiarFormulario()" class="btn" style="display:none; background:#e2e8f0; color:#475569;">Cancelar</button>
            </div>
        </div>
    </div>

    <!-- TABLA DE SERIES DE FACTURACIÓN -->
    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px; color:#1e293b;">📋 Series Registradas</h3>
        <div style="overflow-x:auto;">
            <table class="tabla" style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr style="border-bottom:2px solid #e2e8f0; text-align:left;">
                        <th style="padding:10px;">Tipo Documento</th>
                        <th style="padding:10px;">Serie</th>
                        <th style="padding:10px;">Consecutivo Actual</th>
                        <th style="padding:10px;">CAI</th>
                        <th style="padding:10px;">Vencimiento CAI</th>
                        <th style="padding:10px;">Estado</th>
                        <th style="padding:10px; text-align:center;">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($series)): ?>
                        <tr>
                            <td colspan="7" style="text-align:center; padding:20px; color:#64748b;">No existen series fiscales configuradas.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($series as $s): 
                            $vencido = $s['fecha_vencimiento_cai'] && strtotime($s['fecha_vencimiento_cai']) < time();
                        ?>
                            <tr style="border-bottom:1px solid #f1f5f9;">
                                <td style="padding:12px 10px;"><b><?php echo htmlspecialchars($tipos[$s['tipo']] ?? $s['tipo']); ?></b></td>
                                <td style="padding:12px 10px; font-size:16px; font-weight:bold; color:#2563eb;"><?php echo htmlspecialchars($s['serie']); ?></td>
                                <td style="padding:12px 10px; font-family:monospace; font-size:15px;">#<?php echo str_pad($s['consecutivo'], 8, '0', STR_PAD_LEFT); ?></td>
                                <td style="padding:12px 10px; font-family:monospace; font-size:12px; color:#475569;"><?php echo htmlspecialchars($s['cai'] ?: '—'); ?></td>
                                <td style="padding:12px 10px; color:<?php echo $vencido ? '#dc2626' : 'inherit'; ?>;">
                                    <?php echo $s['fecha_vencimiento_cai'] ? date('d/m/Y', strtotime($s['fecha_vencimiento_cai'])) : '—'; ?>
                                    <?php if ($vencido): ?>
                                        <span class="badge-vencido">⚠️ Vencido</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:12px 10px;">
                                    <span class="badge-<?php echo $s['activo'] ? 'activo' : 'inactivo'; ?>">
                                        <?php echo $s['activo'] ? 'Activo' : 'Inactivo'; ?>
                                    </span>
                                </td>
                                <td style="padding:12px 10px; text-align:center;">
                                    <button class="btn btn-sm btn-blue" onclick="editarSerie(<?php echo $s['id']; ?>, '<?php echo htmlspecialchars($s['tipo']); ?>', '<?php echo htmlspecialchars($s['serie']); ?>', <?php echo $s['consecutivo']; ?>, '<?php echo htmlspecialchars($s['cai'] ?? ''); ?>', '<?php echo $s['fecha_vencimiento_cai'] ?? ''; ?>', <?php echo $s['activo']; ?>)">
                                        ✏️ Editar
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
function showMsg(text, type) {
    var msgDiv = document.getElementById('status-msg');
    msgDiv.textContent = text;
    msgDiv.style.display = 'block';
    msgDiv.style.background = (type === 'success') ? '#f0fdf4' : '#fef2f2';
    msgDiv.style.color = (type === 'success') ? '#15803d' : '#b91c1c';
    msgDiv.style.border = '1px solid ' + ((type === 'success') ? '#bbf7d0' : '#fecaca');
    setTimeout(function() { msgDiv.style.display = 'none'; }, 3500);
}

function guardarSerie() {
    var id = document.getElementById('f-id').value;
    var tipo = document.getElementById('f-tipo').value;
    var serie = document.getElementById('f-serie').value.trim();
    var consecutivo = document.getElementById('f-consecutivo').value;
    var cai = document.getElementById('f-cai').value.trim();
    var venc = document.getElementById('f-venc-cai').value;
    var activo = document.getElementById('f-activo').value;

    if (!serie) {
        showMsg('Por favor ingresa la serie de la numeración.', 'error');
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'guardar');
    fd.append('id', id);
    fd.append('tipo', tipo);
    fd.append('serie', serie);
    fd.append('consecutivo', consecutivo);
    fd.append('cai', cai);
    fd.append('fecha_vencimiento_cai', venc);
    fd.append('activo', activo);

    fetch('series_facturacion.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            location.reload();
        } else {
            showMsg('Error al guardar: ' + (d.message || 'Intente de nuevo'), 'error');
        }
    })
    .catch(() => {
        showMsg('Error de conexión con el servidor.', 'error');
    });
}

function editarSerie(id, tipo, serie, consecutivo, cai, fechaVenc, activo) {
    document.getElementById('f-id').value = id;
    document.getElementById('f-tipo').value = tipo;
    document.getElementById('f-serie').value = serie;
    document.getElementById('f-consecutivo').value = consecutivo;
    document.getElementById('f-cai').value = cai;
    document.getElementById('f-venc-cai').value = fechaVenc || '';
    document.getElementById('f-activo').value = activo;

    document.getElementById('form-titulo').textContent = '✏️ Editar Serie #' + id;
    document.getElementById('btn-guardar').textContent = '💾 Actualizar Serie';
    document.getElementById('btn-cancelar').style.display = 'inline-block';
    
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function limpiarFormulario() {
    document.getElementById('f-id').value = '0';
    document.getElementById('f-serie').value = '';
    document.getElementById('f-consecutivo').value = '1';
    document.getElementById('f-cai').value = '';
    document.getElementById('f-venc-cai').value = '';
    document.getElementById('f-activo').value = '1';

    document.getElementById('form-titulo').textContent = '➕ Configurar Nueva Serie';
    document.getElementById('btn-guardar').textContent = '💾 Guardar Serie';
    document.getElementById('btn-cancelar').style.display = 'none';
}
</script>

<?php include __DIR__ . '/footer.php'; ?>