<?php
$page_title = '🗄️ Admin BD · Ventrix';
session_start(); 
error_reporting(E_ALL); 
ini_set('display_errors', 0);

require_once 'conexion.php';
require_once __DIR__ . '/helpers.php';

if (!verificarAdmin(false)) {
    header('Location: index.php'); 
    exit; 
}

$tasa = function_exists('obtenerTasa') ? obtenerTasa() : 1.00;

// Obtener TODAS las tablas existentes en la base de datos conectada de forma 100% dinámica
$tablas = [];
try {
    $stmt = $conexion->query("SHOW TABLES");
    $tablas = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
} catch (Exception $e) {
    try {
        $stmt = $conexion->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()");
        $tablas = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
    } catch (Exception $ex) {
        $tablas = [];
    }
}

sort($tablas);

// Determinar la tabla seleccionada
$tablaSel = $_GET['tabla'] ?? ($tablas[0] ?? 'productos');
if (!in_array($tablaSel, $tablas) && !empty($tablas)) {
    $tablaSel = $tablas[0];
}

// Función para obtener la clave primaria de una tabla
function getPrimaryKey($conexion, $tabla) {
    try {
        $stmt = $conexion->query("SHOW KEYS FROM `$tabla` WHERE Key_name = 'PRIMARY'");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row['Column_name'] : 'id';
    } catch (Exception $e) {
        return 'id';
    }
}

$pkCol = getPrimaryKey($conexion, $tablaSel);
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') || isset($_GET['ajax']);

// PROCESAR ACCIONES POST (Crear, Editar, Eliminar, SQL Directo)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRFRequerido();
    $accion = $_POST['accion'] ?? '';
    $tabla = $_POST['tabla'] ?? '';
    if ($tabla === '' || !in_array($tabla, $tablas, true) || !preg_match('/^[A-Za-z0-9_]+$/', $tabla)) {
        http_response_code(400);
        exit('Tabla no válida.');
    }
    $pkActual = getPrimaryKey($conexion, $tabla);

    // 1. CREAR NUEVO REGISTRO
    if ($accion === 'crear_fila' && !empty($tabla)) {
        try {
            $colsStmt = $conexion->query("SHOW COLUMNS FROM `$tabla`");
            $colsMeta = $colsStmt->fetchAll(PDO::FETCH_ASSOC);
            
            $campos = [];
            $placeholders = [];
            $params = [];

            foreach ($colsMeta as $colMeta) {
                $campoName = $colMeta['Field'];
                $isExtra = $colMeta['Extra'];
                
                if ($isExtra === 'auto_increment') continue;

                if (isset($_POST['campo_' . $campoName])) {
                    $val = $_POST['campo_' . $campoName];
                    $campos[] = "`$campoName`";
                    $placeholders[] = ":$campoName";
                    $params[":$campoName"] = ($val === '' || strtolower($val) === 'null') ? null : $val;
                }
            }

            if (!empty($campos)) {
                $sqlInsert = "INSERT INTO `$tabla` (" . implode(', ', $campos) . ") VALUES (" . implode(', ', $placeholders) . ")";
                $stmtInsert = $conexion->prepare($sqlInsert);
                $stmtInsert->execute($params);
                $_SESSION['bd_msg'] = ['type' => 'success', 'text' => "Registro creado exitosamente en `$tabla`"];
            }
        } catch (Exception $e) {
            $_SESSION['bd_msg'] = ['type' => 'error', 'text' => 'Error al crear registro: ' . $e->getMessage()];
        }
        header("Location: admin_bd.php?tabla=$tabla");
        exit;
    }

    // 2. EJECUTAR CONSULTA SQL DIRECTA
    if ($accion === 'ejecutar_sql' && !empty($_POST['sql_query'])) {
        $sql = trim($_POST['sql_query']);
        try {
            $stmt = $conexion->query($sql);
            if (stripos($sql, 'SELECT') === 0 || stripos($sql, 'SHOW') === 0) {
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $cols = !empty($rows) ? array_keys($rows[0]) : [];
                $msg = count($rows) . ' fila(s) encontrada(s).';
            } else {
                $rows = [];
                $cols = [];
                $msg = 'Comando ejecutado. Filas afectadas: ' . $stmt->rowCount();
            }
            $_SESSION['bd_msg'] = ['type' => 'success', 'text' => $msg];
            $_SESSION['bd_rows'] = $rows;
            $_SESSION['bd_cols'] = $cols;
        } catch (Exception $e) {
            $_SESSION['bd_msg'] = ['type' => 'error', 'text' => 'Error SQL: ' . $e->getMessage()];
            $_SESSION['bd_rows'] = [];
            $_SESSION['bd_cols'] = [];
        }
        header("Location: admin_bd.php?tabla=$tabla");
        exit;
    }

    // 3. EDITAR FILA
    if ($accion === 'editar_fila' && !empty($tabla) && isset($_POST['id'])) {
        $pkVal = $_POST['id'];
        $colsStmt = $conexion->query("SHOW COLUMNS FROM `$tabla`");
        $columnas = $colsStmt->fetchAll(PDO::FETCH_COLUMN, 0);
        $sets = [];
        $params = [':pkval' => $pkVal];

        foreach ($_POST as $k => $v) {
            if (in_array($k, ['accion', 'tabla', 'id'])) continue;
            if (in_array($k, $columnas)) {
                $sets[] = "`$k` = :$k";
                $params[":$k"] = ($v === '' || strtolower($v) === 'null') ? null : $v;
            }
        }

        if (!empty($sets)) {
            try {
                $conexion->prepare("UPDATE `$tabla` SET " . implode(', ', $sets) . " WHERE `$pkActual` = :pkval")->execute($params);
                if ($isAjax) {
                    echo json_encode(['status' => 'success', 'message' => "Fila actualizada"]);
                    exit;
                }
                $_SESSION['bd_msg'] = ['type' => 'success', 'text' => "Registro actualizado en `$tabla`"];
            } catch (Exception $e) {
                if ($isAjax) {
                    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
                    exit;
                }
                $_SESSION['bd_msg'] = ['type' => 'error', 'text' => 'Error: ' . $e->getMessage()];
            }
        }
        header("Location: admin_bd.php?tabla=$tabla");
        exit;
    }

    // 4. ELIMINAR FILA
    if ($accion === 'eliminar_fila' && !empty($tabla) && isset($_POST['id'])) {
        $pkVal = $_POST['id'];
        try {
            $conexion->prepare("DELETE FROM `$tabla` WHERE `$pkActual` = :pkval")->execute([':pkval' => $pkVal]);
            if ($isAjax) {
                echo json_encode(['status' => 'success', 'message' => "Fila eliminada"]);
                exit;
            }
            $_SESSION['bd_msg'] = ['type' => 'success', 'text' => "Fila eliminada de `$tabla`"];
        } catch (Exception $e) {
            if ($isAjax) {
                echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
                exit;
            }
            $_SESSION['bd_msg'] = ['type' => 'error', 'text' => 'Error: ' . $e->getMessage()];
        }
        header("Location: admin_bd.php?tabla=$tabla");
        exit;
    }
}

// Cargar estructura y filas de la tabla seleccionada
$filas = [];
$columnasMeta = [];
$columnas = [];
if (!empty($tablaSel)) {
    try {
        $colsStmt = $conexion->query("SHOW COLUMNS FROM `$tablaSel`");
        $columnasMeta = $colsStmt->fetchAll(PDO::FETCH_ASSOC);
        $allCols = array_column($columnasMeta, 'Field');
        
        $orderSql = in_array($pkCol, $allCols) ? "ORDER BY `$pkCol` DESC" : "";
        $filas = $conexion->query("SELECT * FROM `$tablaSel` $orderSql LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
        $columnas = $allCols;
    } catch (Exception $e) {
        $errorTabla = $e->getMessage();
    }
}

$msg = $_SESSION['bd_msg'] ?? null;
$sqlRows = $_SESSION['bd_rows'] ?? null;
$sqlCols = $_SESSION['bd_cols'] ?? null;
unset($_SESSION['bd_msg'], $_SESSION['bd_rows'], $_SESSION['bd_cols']);

// Conteo total de registros dinámico por tabla
$infoTablas = [];
foreach ($tablas as $t) {
    try {
        $infoTablas[$t] = $conexion->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    } catch (Exception $e) { 
        $infoTablas[$t] = '0'; 
    }
}
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
/* Estilos personalizados para el Gestor de BD */
.editable-cell {
    cursor: pointer;
    display: block;
    min-height: 20px;
    padding: 2px 4px;
    border-radius: 4px;
}
.editable-cell:hover {
    background-color: #f1f5f9;
}
.tabla-chip {
    font-size: 12px;
    padding: 6px 12px;
    border-radius: 6px;
    text-decoration: none;
    font-weight: 500;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.tabla-chip-activa {
    background-color: #2563eb;
    color: #ffffff !important;
}
.tabla-chip-inactiva {
    background-color: #f1f5f9;
    color: #475569;
    border: 1px solid #e2e8f0;
}
.tabla-chip-inactiva:hover {
    background-color: #e2e8f0;
}
.bd-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.bd-table th {
    background-color: #f8fafc;
    color: #334155;
    font-weight: 600;
    padding: 10px;
    border: 1px solid #e2e8f0;
    text-align: left;
}
.bd-table td {
    padding: 8px 10px;
    border: 1px solid #e2e8f0;
    color: #1e293b;
}
.modal-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(2px);
    z-index: 999;
    justify-content: center;
    align-items: center;
}
</style>

<div class="contenedor" style="max-width:100%;">
    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🗄️ Administrador de Base de Datos</h2>
        <div style="display:flex; gap:8px;">
            <button class="btn btn-green" onclick="abrirModalCrear()">➕ Nuevo Registro</button>
            <a href="index.php" class="btn">← Volver a Caja</a>
        </div>
    </div>

    <div id="ajax-status-bar" style="display:none; padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold; border:1px solid #cbd5e1;"></div>

    <?php if ($msg): ?>
        <div style="padding:12px 18px; border-radius:8px; margin-bottom:16px; font-weight:bold; border:1px solid <?php echo $msg['type']==='success' ? '#bbf7d0' : '#fecaca'; ?>; background:<?php echo $msg['type']==='success' ? '#f0fdf4' : '#fef2f2'; ?>; color:<?php echo $msg['type']==='success' ? '#15803d' : '#b91c1c'; ?>;">
            <?php echo htmlspecialchars($msg['text']); ?>
        </div>
    <?php endif; ?>

    <!-- LISTADO DINÁMICO DE TABLAS -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:12px; color:#1e293b;">📊 Tablas Detectadas en BD (<?php echo count($tablas); ?>)</h3>
        <div style="display:flex; flex-wrap:wrap; gap:8px; max-height:180px; overflow-y:auto; padding:2px;">
            <?php foreach ($tablas as $t): ?>
                <a href="?tabla=<?php echo urlencode($t); ?>" class="tabla-chip <?php echo $tablaSel === $t ? 'tabla-chip-activa' : 'tabla-chip-inactiva'; ?>">
                    📋 <?php echo $t; ?> <span style="font-size:10px; opacity:0.8;">(<?php echo $infoTablas[$t] ?? 0; ?>)</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- VISTA Y EDICIÓN DE LA TABLA -->
    <div class="stat-card mb-20" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:15px; color:#1e293b;">
            📋 Tabla: <span style="color:#2563eb;"><?php echo htmlspecialchars($tablaSel); ?></span> 
            <small style="font-weight:normal; font-size:13px; color:#64748b;">(Mostrando <?php echo count($filas); ?> de <?php echo $infoTablas[$tablaSel] ?? 0; ?> filas)</small>
        </h3>

        <?php if (isset($errorTabla)): ?>
            <p style="color:#ef4444; margin:0;">Error: <?php echo htmlspecialchars($errorTabla); ?></p>
        <?php elseif (empty($filas)): ?>
            <p style="color:#64748b; text-align:center; padding:30px 0; margin:0;">Sin datos registrados en esta tabla.</p>
        <?php else: ?>
            <div style="max-height:55vh; overflow:auto; border:1px solid #e2e8f0; border-radius:8px;">
                <table class="bd-table">
                    <thead>
                        <tr>
                            <?php foreach ($columnas as $col): ?>
                                <th>
                                    <?php echo htmlspecialchars($col); ?>
                                    <?php echo ($col === $pkCol) ? ' 🔑' : ''; ?>
                                </th>
                            <?php endforeach; ?>
                            <th style="text-align:center; min-width:90px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filas as $fila): $fid = $fila[$pkCol] ?? reset($fila); ?>
                            <tr id="row-<?php echo htmlspecialchars($fid); ?>">
                                <?php foreach ($columnas as $col): 
                                    $val = $fila[$col] ?? null;
                                    $display = is_null($val) ? '<i style="color:#94a3b8">NULL</i>' : htmlspecialchars(mb_substr((string)$val, 0, 80));
                                ?>
                                    <td>
                                        <span class="editable-cell" data-tabla="<?php echo $tablaSel; ?>" data-id="<?php echo htmlspecialchars($fid); ?>" data-col="<?php echo $col; ?>" data-val="<?php echo htmlspecialchars((string)($val ?? 'NULL')); ?>">
                                            <?php echo $display; ?>
                                        </span>
                                    </td>
                                <?php endforeach; ?>
                                <td style="text-align:center; white-space:nowrap;">
                                    <button class="btn btn-sm btn-red" onclick="eliminarFila('<?php echo $tablaSel; ?>', '<?php echo htmlspecialchars($fid); ?>')" title="Eliminar Fila">
                                        🗑️ Borrar
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- CONSOLA SQL -->
    <div class="stat-card" style="padding:20px;">
        <h3 style="margin-top:0; margin-bottom:12px; color:#1e293b;">💻 Consola SQL Directa</h3>
        <form method="POST" action="admin_bd.php?tabla=<?php echo urlencode($tablaSel); ?>">
            <input type="hidden" name="accion" value="ejecutar_sql">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(obtenerCSRFToken(), ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="tabla" value="<?php echo htmlspecialchars($tablaSel); ?>">
            <textarea name="sql_query" class="form-control" style="width:100%; height:80px; font-family:monospace; background:#0f172a; color:#38bdf8; padding:12px; border-radius:8px; border:1px solid #1e293b; font-size:13px;" placeholder="SELECT * FROM <?php echo htmlspecialchars($tablaSel); ?> LIMIT 10;"></textarea>
            <div style="margin-top:12px;">
                <button type="submit" class="btn btn-green">▶️ Ejecutar Consulta SQL</button>
            </div>
        </form>

        <?php if ($sqlRows !== null): ?>
            <div style="margin-top:20px; border-top:1px solid #e2e8f0; padding-top:15px;">
                <h4 style="margin-top:0; color:#1e293b;">Resultado (<?php echo count($sqlRows); ?> filas)</h4>
                <?php if (!empty($sqlRows)): ?>
                    <div style="max-height:35vh; overflow:auto; border:1px solid #e2e8f0; border-radius:8px;">
                        <table class="bd-table">
                            <thead>
                                <tr>
                                    <?php foreach ($sqlCols as $col): ?>
                                        <th><?php echo htmlspecialchars($col); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sqlRows as $row): ?>
                                    <tr>
                                        <?php foreach ($sqlCols as $col): $v = $row[$col] ?? null; ?>
                                            <td><?php echo is_null($v) ? '<i style="color:#94a3b8">NULL</i>' : htmlspecialchars((string)$v); ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- MODAL PARA CREAR REGISTRO -->
<div id="modalCrear" class="modal-overlay">
    <div style="background:#ffffff; padding:25px; border-radius:12px; width:90%; max-width:600px; max-height:85vh; overflow-y:auto; border:1px solid #e2e8f0; box-shadow:0 10px 25px rgba(0,0,0,0.1);">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e2e8f0; padding-bottom:12px;">
            <h3 style="margin:0; color:#1e293b;">➕ Insertar nuevo registro en: <span style="color:#2563eb;"><?php echo htmlspecialchars($tablaSel); ?></span></h3>
            <button onclick="cerrarModalCrear()" style="background:none; border:none; color:#64748b; font-size:18px; cursor:pointer;">❌</button>
        </div>
        <form method="POST" action="admin_bd.php?tabla=<?php echo urlencode($tablaSel); ?>" style="margin-top:15px;">
            <input type="hidden" name="accion" value="crear_fila">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(obtenerCSRFToken(), ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="tabla" value="<?php echo htmlspecialchars($tablaSel); ?>">
            
            <?php if (!empty($columnasMeta)): ?>
                <?php foreach ($columnasMeta as $c): ?>
                    <?php if ($c['Extra'] === 'auto_increment') continue; ?>
                    <div style="margin-bottom:12px;">
                        <label style="display:block; font-size:12px; font-weight:bold; margin-bottom:4px; color:#475569;">
                            <?php echo htmlspecialchars($c['Field']); ?> <small style="color:#94a3b8;">(<?php echo htmlspecialchars($c['Type']); ?>)</small>
                        </label>
                        <input type="text" name="campo_<?php echo htmlspecialchars($c['Field']); ?>" class="form-control" style="width:100%; padding:8px 10px; border-radius:6px; border:1px solid #cbd5e1;" value="<?php echo ($c['Default'] !== null) ? htmlspecialchars($c['Default']) : ''; ?>">
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px; border-top:1px solid #e2e8f0; padding-top:15px;">
                <button type="button" onclick="cerrarModalCrear()" class="btn" style="background:#e2e8f0; color:#475569;">Cancelar</button>
                <button type="submit" class="btn btn-green">💾 Guardar Registro</button>
            </div>
        </form>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
var csrfToken = <?php echo json_encode(obtenerCSRFToken()); ?>;
var ventrixFetch = window.fetch;
window.fetch = function(url, options) { if (options && options.body instanceof FormData) options.body.append('csrf_token', csrfToken); return ventrixFetch(url, options); };
function abrirModalCrear() {
    document.getElementById('modalCrear').style.display = 'flex';
}
function cerrarModalCrear() {
    document.getElementById('modalCrear').style.display = 'none';
}

// Edición inline al hacer doble clic
document.querySelectorAll('.editable-cell').forEach(function(cell) {
    cell.addEventListener('dblclick', function() {
        if (cell.classList.contains('editing')) return;
        var tabla = cell.dataset.tabla, id = cell.dataset.id, col = cell.dataset.col, val = cell.dataset.val;
        cell.classList.add('editing');
        var input = document.createElement('input');
        input.type = 'text';
        input.className = 'form-control';
        input.style.width = '100%';
        input.style.padding = '2px 4px';
        input.value = (val === 'NULL' || val === 'null') ? '' : val;
        
        input.addEventListener('blur', function() { 
            if(input.value !== val) { guardarEdicion(cell, tabla, id, col, input.value); } 
            else { cancelarEdicion(cell); }
        });
        
        input.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') { 
                if(input.value !== val) { guardarEdicion(cell, tabla, id, col, input.value); } 
                else { cancelarEdicion(cell); }
            }
            if (e.key === 'Escape') { cancelarEdicion(cell); }
        });
        
        cell.innerHTML = '';
        cell.appendChild(input);
        input.focus();
    });
});

function showToast(text, type) {
    var bar = document.getElementById('ajax-status-bar');
    bar.textContent = text;
    bar.style.display = 'block';
    bar.style.background = (type === 'success') ? '#f0fdf4' : '#fef2f2';
    bar.style.color = (type === 'success') ? '#15803d' : '#b91c1c';
    bar.style.borderColor = (type === 'success') ? '#bbf7d0' : '#fecaca';
    setTimeout(function(){ bar.style.display = 'none'; }, 3500);
}

function guardarEdicion(cell, tabla, id, col, valor) {
    var fd = new FormData();
    fd.append('accion', 'editar_fila');
    fd.append('tabla', tabla);
    fd.append('id', id);
    fd.append(col, valor);

    fetch('admin_bd.php?tabla=' + encodeURIComponent(tabla) + '&ajax=1', { 
        method: 'POST', 
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(res => res.json())
    .then(data => {
        if(data.status === 'success') {
            cell.classList.remove('editing');
            cell.dataset.val = valor;
            cell.textContent = valor === '' ? 'NULL' : valor;
            showToast("Campo '" + col + "' actualizado correctamente.", 'success');
        } else {
            showToast("Error: " + data.message, 'error');
            cancelarEdicion(cell);
        }
    })
    .catch(err => {
        showToast("Error de conexión al guardar los datos", 'error');
        cancelarEdicion(cell);
    });
}

function cancelarEdicion(cell) {
    cell.classList.remove('editing');
    var original = cell.dataset.val;
    cell.textContent = (original === '' || original === 'null' || original === 'NULL') ? 'NULL' : original;
}

function eliminarFila(tabla, id) {
    if (!confirm('¿Deseas eliminar permanentemente esta fila (' + id + ') de ' + tabla + '?')) return;
    var fd = new FormData();
    fd.append('accion', 'eliminar_fila');
    fd.append('tabla', tabla);
    fd.append('id', id);

    fetch('admin_bd.php?tabla=' + encodeURIComponent(tabla) + '&ajax=1', { 
        method: 'POST', 
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(res => res.json())
    .then(data => {
        if(data.status === 'success') {
            var row = document.getElementById('row-' + id);
            if(row) row.remove();
            showToast("Registro eliminado con éxito.", 'success');
        } else {
            showToast("Error: " + data.message, 'error');
        }
    })
    .catch(err => {
        showToast("Error al intentar eliminar el registro", 'error');
    });
}
</script>

<?php include __DIR__ . '/footer.php'; ?>