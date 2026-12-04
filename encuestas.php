<?php
$page_title = '📋 Encuestas de Satisfacción · Ventrix';
session_start(); 
require_once 'conexion.php';

if (!isset($_SESSION['uid'])) { 
    header('Location: index.php'); 
    exit; 
}

// Guardar encuesta vía AJAX
if (isset($_POST['accion']) && $_POST['accion'] === 'guardar') {
    header('Content-Type: application/json');
    $stmt = $conexion->prepare("INSERT INTO encuestas (venta_id, puntuacion, comentario, cliente) VALUES (:v, :p, :c, :cl)");
    $stmt->execute([
        ':v' => intval($_POST['venta_id']),
        ':p' => intval($_POST['puntuacion']),
        ':c' => trim($_POST['comentario'] ?? ''),
        ':cl' => $_SESSION['uname'] ?? 'Cajero'
    ]);
    echo json_encode(['success' => true]);
    exit;
}

// Carga de encuestas y ventas recientes
$encuestas = $conexion->query("SELECT * FROM encuestas ORDER BY created_at DESC LIMIT 50")->fetchAll();
$promedio = count($encuestas) > 0 ? round(array_sum(array_column($encuestas, 'puntuacion')) / count($encuestas), 1) : 0;
$ventas = $conexion->query("SELECT id, cliente, total_bs, created_at FROM ventas WHERE anulada = 0 ORDER BY created_at DESC LIMIT 20")->fetchAll();
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
/* Estilos para calificar con estrellas y lista de encuestas */
.star-rating {
    display: flex;
    gap: 8px;
    font-size: 28px;
    cursor: pointer;
    user-select: none;
}

.star-rating span {
    transition: transform 0.2s, color 0.2s;
    filter: grayscale(100%);
    opacity: 0.4;
}

.star-rating span.active, 
.star-rating span:hover {
    filter: grayscale(0%);
    opacity: 1;
    transform: scale(1.15);
}

.encuesta-item {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 14px 18px;
    margin-bottom: 8px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    transition: all 0.2s ease;
}

.encuesta-item:hover {
    border-color: #cbd5e1;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
}
</style>

<div class="contenedor" style="max-width:100%">
    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">📋 Encuestas de Satisfacción (Feedback)</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Indicadores Principales -->
    <div class="stats-row mb-20" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:15px;">
        <div class="stat-card" style="padding:15px 20px;">
            <div class="stat-label" style="color:#64748b; font-size:13px;">⭐ Puntuación Promedio</div>
            <div class="stat-value" style="color:#f59e0b; font-size:24px; font-weight:bold; margin-top:5px;">
                <?=$promedio?> <span style="font-size:16px; font-weight:normal; color:#64748b;">/ 5.0</span>
            </div>
        </div>

        <div class="stat-card" style="padding:15px 20px;">
            <div class="stat-label" style="color:#64748b; font-size:13px;">💬 Total Opiniones Recibidas</div>
            <div class="stat-value" style="color:#2563eb; font-size:24px; font-weight:bold; margin-top:5px;">
                <?=count($encuestas)?>
            </div>
        </div>
    </div>

    <!-- Formulario para Registrar Nueva Encuesta -->
    <div class="stat-card mb-20" style="padding:25px;">
        <h3 style="margin-top:0; margin-bottom:15px; color:#1e293b;">📝 Registrar Calificación de Cliente</h3>
        
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:15px; margin-bottom:15px;">
            <div>
                <label style="display:block; font-size:13px; font-weight:bold; color:#475569; margin-bottom:6px;">Seleccionar Venta Reciente:</label>
                <select id="e-venta" class="form-control" style="width:100%; padding:10px; border-radius:8px; border:1px solid #cbd5e1;">
                    <?php if (count($ventas) > 0): ?>
                        <?php foreach($ventas as $v): ?>
                            <option value="<?=$v['id']?>">
                                Factura #<?=$v['id']?> — <?=htmlspecialchars($v['cliente'])?> (Bs. <?=number_format($v['total_bs'], 2)?>)
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="0">No hay ventas disponibles</option>
                    <?php endif; ?>
                </select>
            </div>

            <div>
                <label style="display:block; font-size:13px; font-weight:bold; color:#475569; margin-bottom:6px;">Puntuación del Cliente:</label>
                <div class="star-rating" id="estrellas" style="padding-top:2px;">
                    <span data-v="1" onclick="setPunt(1)" class="active">⭐</span>
                    <span data-v="2" onclick="setPunt(2)" class="active">⭐</span>
                    <span data-v="3" onclick="setPunt(3)" class="active">⭐</span>
                    <span data-v="4" onclick="setPunt(4)" class="active">⭐</span>
                    <span data-v="5" onclick="setPunt(5)" class="active">⭐</span>
                </div>
                <input type="hidden" id="e-punt" value="5">
            </div>
        </div>

        <div style="margin-bottom:15px;">
            <label style="display:block; font-size:13px; font-weight:bold; color:#475569; margin-bottom:6px;">Comentario u Observación (Opcional):</label>
            <input id="e-comentario" class="form-control" style="width:100%; padding:10px; border-radius:8px; border:1px solid #cbd5e1;" placeholder="Ej. Excelente atención, rápida entrega...">
        </div>

        <button onclick="guardarEncuesta()" class="btn btn-green" style="padding:10px 20px;">
            ✅ Enviar Encuesta
        </button>
    </div>

    <!-- Historial de Encuestas -->
    <div class="stat-card" style="padding:25px;">
        <h3 style="margin-top:0; margin-bottom:15px; border-bottom:1px solid #eee; padding-bottom:10px; color:#1e293b;">
            📋 Historial de Feedback
        </h3>

        <?php if (count($encuestas) > 0): ?>
            <?php foreach($encuestas as $e): ?>
            <div class="encuesta-item">
                <div style="flex:1; min-width:200px;">
                    <strong style="color:#1e293b;">Venta #<?=$e['venta_id']?></strong>
                    <span style="color:#64748b; font-size:13px;"> | <?=htmlspecialchars($e['cliente'] ?: 'Anónimo')?></span>
                </div>

                <div style="font-size:16px;">
                    <?=str_repeat('⭐', $e['puntuacion'])?>
                </div>

                <div style="flex:2; min-width:220px; font-size:13px; color:#475569;">
                    <i>"<?=htmlspecialchars($e['comentario'] ?: 'Sin comentarios adicionales')?>"</i>
                </div>

                <div style="font-size:12px; color:#94a3b8; text-align:right;">
                    <?=date('d/m/Y', strtotime($e['created_at']))?>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="color:#64748b; text-align:center; padding:20px 0;">No se han registrado encuestas de satisfacción aún.</p>
        <?php endif; ?>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
function setPunt(v) {
    $('#e-punt').val(v);
    $('#estrellas span').each(function(index) {
        if (index < v) {
            $(this).addClass('active');
        } else {
            $(this).removeClass('active');
        }
    });
}

function guardarEncuesta() {
    var ventaId = $('#e-venta').val();
    if (!ventaId || ventaId == "0") {
        alert("Por favor selecciona una venta válida.");
        return;
    }

    var fd = new FormData();
    fd.append('accion', 'guardar');
    fd.append('venta_id', ventaId);
    fd.append('puntuacion', $('#e-punt').val());
    fd.append('comentario', $('#e-comentario').val());

    fetch('encuestas.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            location.reload();
        } else {
            alert("No se pudo registrar la encuesta.");
        }
    })
    .catch(() => {
        alert("Ocurrió un error al procesar el envío.");
    });
}
</script>

<?php include __DIR__ . '/footer.php'; ?>