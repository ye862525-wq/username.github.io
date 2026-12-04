<?php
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
