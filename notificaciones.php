<?php
/**
 * Ventrix v7.3 — Centro de Notificaciones
 */
$page_title = '🔔 Notificaciones';
session_start(); error_reporting(0);
include 'conexion.php';
if (!isset($_SESSION['uid'])) { header('Location: index.php'); exit; }
$uid = intval($_SESSION['uid']);

// Marcar como leída
if (isset($_GET['leer']) && is_numeric($_GET['leer'])) {
    $conexion->prepare("UPDATE notificaciones SET leida=1 WHERE id=? AND (usuario_id IS NULL OR usuario_id=?)")
             ->execute([intval($_GET['leer']), $uid]);
}
// Marcar todas
if (isset($_GET['leer_todas'])) {
    $conexion->prepare("UPDATE notificaciones SET leida=1 WHERE (usuario_id IS NULL OR usuario_id=?) AND leida=0")
             ->execute([$uid]);
}

// Alertas automáticas (stock bajo, créditos vencidos)
$alertas = [];
try {
    // Stock bajo
    $minStock = obtenerStockCritico();
    $bajoStock = $conexion->query("SELECT COUNT(*) as cnt, GROUP_CONCAT(CONCAT(nombre,' (',stock,')') SEPARATOR '|') as prods FROM productos WHERE stock > 0 AND stock <= $minStock")->fetch();
    if ($bajoStock && intval($bajoStock['cnt']) > 0) {
        $alertas[] = ['tipo'=>'stock_bajo','titulo'=>'📦 Stock Bajo','msg'=>intval($bajoStock['cnt']).' producto(s) con stock bajo: '.str_replace('|',', ',$bajoStock['prods']),'urgente'=>true];
    }
    // Agotados
    $agotados = $conexion->query("SELECT COUNT(*) as cnt FROM productos WHERE stock <= 0")->fetch();
    if ($agotados && intval($agotados['cnt']) > 0) {
        $alertas[] = ['tipo'=>'agotado','titulo'=>'🚫 Productos Agotados','msg'=>intval($agotados['cnt']).' producto(s) sin stock','urgente'=>true];
    }
    // Créditos vencidos
    $credVenc = $conexion->query("SELECT COUNT(*) as cnt FROM creditos WHERE estado='pendiente' AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetch();
    if ($credVenc && intval($credVenc['cnt']) > 0) {
        $alertas[] = ['tipo'=>'credito_vencido','titulo'=>'⚠️ Créditos Vencidos','msg'=>intval($credVenc['cnt']).' crédito(s) con más de 30 días','urgente'=>true];
    }
} catch (Exception $e) {}

// Guardar alertas como notificaciones si no existen ya
if (!empty($alertas)) {
    foreach ($alertas as $alerta) {
        try {
            $existe = $conexion->prepare("SELECT COUNT(*) FROM notificaciones WHERE tipo=? AND DATE(created_at)=CURDATE()");
            $existe->execute([$alerta['tipo']]);
            if (intval($existe->fetchColumn()) === 0) {
                crearNotificacion($alerta['tipo'], $alerta['titulo'], $alerta['msg']);
            }
        } catch (Exception $e) {}
    }
}

// Obtener notificaciones
$notifs = $conexion->query("SELECT * FROM notificaciones WHERE (usuario_id IS NULL OR usuario_id=$uid) ORDER BY created_at DESC LIMIT 50")->fetchAll();
$noLeidas = $conexion->query("SELECT COUNT(*) FROM notificaciones WHERE (usuario_id IS NULL OR usuario_id=$uid) AND leida=0")->fetchColumn();

include __DIR__ . '/sidebar.php';
?>

<div class="contenedor" style="max-width:900px">
<div class="flex-between mb-20">
  <h2>🔔 Notificaciones 
    <?php if ($noLeidas > 0): ?>
      <span class="badge badge-red" style="font-size:12px;padding:4px 10px"><?=$noLeidas?> sin leer</span>
    <?php endif; ?>
  </h2>
  <div style="display:flex;gap:8px">
    <?php if ($noLeidas > 0): ?>
      <a href="?leer_todas=1" class="btn btn-green">✅ Marcar todas leídas</a>
    <?php endif; ?>
    <a href="index.php" class="btn">← Caja</a>
  </div>
</div>

<?php if (!empty($alertas)): ?>
<div style="background:rgba(248,113,113,.08);border:1px solid rgba(248,113,113,.3);border-radius:12px;padding:16px;margin-bottom:20px">
  <h3 style="color:#f87171;margin:0 0 10px">⚠️ Alertas del Sistema</h3>
  <?php foreach ($alertas as $a): ?>
    <div style="padding:8px 12px;background:rgba(0,0,0,.1);border-radius:8px;margin-bottom:6px">
      <strong><?=htmlspecialchars($a['titulo'])?></strong>
      <p style="margin:4px 0 0;font-size:13px;color:var(--text-secondary)"><?=htmlspecialchars($a['msg'])?></p>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="tarjeta">
<?php if (empty($notifs)): ?>
  <div style="text-align:center;padding:40px;color:var(--text-muted)">🔔 No hay notificaciones</div>
<?php else: ?>
  <?php foreach ($notifs as $n): 
    $icono = match($n['tipo']) {
      'stock_bajo'=>'📦','credito_vencido'=>'⚠️','lote_por_vencer'=>'📅',
      'meta_alcanzada'=>'🎯','suscripcion'=>'⭐','success'=>'✅',
      'error'=>'❌','warning'=>'⚠️', default=>'ℹ️'
    };
    $bg = $n['leida'] ? '' : 'background:rgba(124,111,247,.05);border-left:3px solid var(--accent);';
  ?>
    <div style="padding:12px 16px;<?=$bg?>border-bottom:1px solid var(--border-subtle);display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
      <div style="flex:1">
        <strong style="font-size:13px"><?=$icono?> <?=htmlspecialchars($n['titulo'])?></strong>
        <p style="margin:4px 0;font-size:12px;color:var(--text-secondary)"><?=htmlspecialchars($n['mensaje'])?></p>
        <small style="color:var(--text-muted);font-size:10px"><?=date('d/m/Y H:i',strtotime($n['created_at']))?></small>
      </div>
      <?php if (!$n['leida']): ?>
        <a href="?leer=<?=$n['id']?>" class="btn btn-sm btn-blue" style="white-space:nowrap">✓ Leída</a>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
</div>
</div>
<?php include __DIR__ . '/footer.php'; ?>

<?php // Funciones de email (fusionadas de notificaciones_email.php)
/**
 * Ventrix v6.0 — Notificaciones por Email (SMTP)
 */
function enviarEmail($destino, $asunto, $cuerpo, $adjunto = null) {
    $host = env('MAIL_HOST', 'smtp.gmail.com');
    $port = intval(env('MAIL_PORT', 587));
    $user = env('MAIL_USER', '');
    $pass = env('MAIL_PASS', '');
    $from = env('MAIL_FROM', 'noreply@Ventrix.com');
    $fromName = env('MAIL_FROM_NAME', 'Ventrix');
    $encryption = env('MAIL_ENCRYPTION', 'tls');
    
    if (empty($user) || empty($pass)) {
        error_log("Email no configurado. No se envió: {$asunto}");
        return false;
    }
    
    $headers = "From: =?UTF-8?B?".base64_encode($fromName)."?= <{$from}>\r\n";
    $headers .= "Reply-To: {$from}\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "X-Mailer: Ventrix v6.0\r\n";
    
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:Arial,sans-serif;background:#f5f6fa;padding:20px">';
    $html .= '<div style="max-width:600px;margin:0 auto;background:#fff;border-radius:12px;padding:30px;box-shadow:0 4px 16px rgba(0,0,0,.1)">';
    $html .= '<div style="text-align:center;border-bottom:2px solid #e94560;padding-bottom:15px;margin-bottom:20px">';
    $html .= '<h1 style="color:#e94560;margin:0">Ventrix</h1><small style="color:#888">Sistema de Ventas</small></div>';
    $html .= $cuerpo;
    $html .= '<hr style="border:1px solid #eee;margin:20px 0">';
    $html .= '<p style="color:#888;font-size:12px;text-align:center">Este es un email automático de Ventrix. No responda a este mensaje.</p>';
    $html .= '</div></body></html>';
    
    return mail($destino, "=?UTF-8?B?".base64_encode($asunto)."?=", $html, $headers);
}

// Templates predefinidos
function emailFactura($cliente, $ventaId, $totalBs) {
    $cuerpo = "<h2>🧾 Factura #{$ventaId}</h2>";
    $cuerpo .= "<p>Hola <b>{$cliente}</b>,</p>";
    $cuerpo .= "<p>Tu compra ha sido registrada exitosamente.</p>";
    $cuerpo .= "<div style='background:#f9f9f9;padding:15px;border-radius:8px;margin:15px 0'>";
    $cuerpo .= "<h3 style='margin:0 0 10px'>Resumen</h3>";
    $cuerpo .= "<p style='font-size:24px;color:#e94560;margin:0'><b>Bs. ".number_format($totalBs,2)."</b></p>";
    $cuerpo .= "</div><p>Gracias por tu preferencia.</p>";
    return $cuerpo;
}

function emailAlertaStock($producto, $stock) {
    $cuerpo = "<h2>⚠️ Alerta de Stock Bajo</h2>";
    $cuerpo .= "<p>El producto <b>{$producto}</b> tiene solo <b style='color:#e74c3c'>{$stock} unidades</b> en inventario.</p>";
    $cuerpo .= "<p>Se recomienda generar una orden de compra.</p>";
    return $cuerpo;
}

function emailEstadoCuenta($cliente, $deudaBs, $dias) {
    $cuerpo = "<h2>📋 Estado de Cuenta</h2>";
    $cuerpo .= "<p>Hola <b>{$cliente}</b>,</p>";
    $cuerpo .= "<p>Tienes un saldo pendiente de <b style='color:#e74c3c'>Bs. ".number_format($deudaBs,2)."</b> con <b>{$dias} días</b> de antigüedad.</p>";
    $cuerpo .= "<p>Por favor, ponte al día con tus pagos.</p>";
    return $cuerpo;
}
