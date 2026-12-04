<?php
/**
 * Ventrix — Página de Suscripción Suspendida
 * Se muestra cuando el cliente no ha pagado su mensualidad
 */
session_start();
require_once __DIR__ . '/licencia.php';

// ── Si el usuario clickeó "Ya pagué, verificar" → forzar consulta fresca ──
$forzar_verificacion = isset($_GET['verificar']) && $_GET['verificar'] === '1';

if ($forzar_verificacion) {
    // Borrar caché de sesión para forzar una consulta nueva al servidor
    unset($_SESSION['ventrix_licencia_cache'], $_SESSION['ventrix_licencia_cache_time']);
}

// Consultar estado (sin caché si se forzó)
$estado = ventrix_verificar_suscripcion();

// Si el estado ahora es ACTIVO → redirigir al POS inmediatamente
if ($estado['status'] === 'active' || (isset($estado['estado']) && $estado['estado'] == 1)) {
    // Limpiar info de suspensión
    unset($_SESSION['ventrix_suspend_info']);
    header('Location: index.php');
    exit;
}

// Si seguimos aquí, la suscripción SIGUE suspendida
$nombre = $estado['cliente_nombre'] ?? 'Cliente';
$negocio = $estado['cliente_negocio'] ?? '';
$proximo_pago = $estado['fecha_proximo_pago'] ?? null;
$precio = $estado['precio_mensual'] ?? 3.00;
$landing_url = defined('VENTRIX_LANDING_URL') ? rtrim(VENTRIX_LANDING_URL, '/') : '#';
$mensaje_verificacion = $forzar_verificacion 
    ? '⚠️ Verificamos con el servidor. Tu suscripción aún aparece como <strong>suspendida</strong>. Si ya pagaste, espera unos minutos a que el administrador apruebe tu voucher.'
    : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🔒 Suscripción Suspendida — Ventrix</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0a0a1a; --surface: rgba(255,255,255,0.04);
            --violet: #7c6ff7; --teal: #5eead4; --pink: #f472b6;
            --amber: #fbbf24; --text: #e2e8f0; --text-dim: #94a3b8;
            --border: rgba(255,255,255,0.1); --green: #5eead4;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container { max-width: 520px; width: 100%; text-align: center; }
        .card {
            background: rgba(255,255,255,0.04);
            border: 1px solid rgba(244,114,182,0.3);
            border-radius: 24px;
            padding: 48px 36px;
            backdrop-filter: blur(20px);
            box-shadow: 0 20px 60px rgba(0,0,0,0.4), 0 0 40px rgba(244,114,182,0.1);
        }
        .icon { font-size: 64px; margin-bottom: 20px; display: block; }
        h1 { font-size: 24px; font-weight: 800; margin-bottom: 8px; color: var(--pink); }
        .subtitle { color: var(--text-dim); font-size: 15px; line-height: 1.6; margin-bottom: 28px; }
        .info-box {
            background: rgba(255,255,255,0.03);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 24px;
            text-align: left;
        }
        .info-row {
            display: flex; justify-content: space-between;
            padding: 8px 0; font-size: 14px;
            border-bottom: 1px solid rgba(255,255,255,0.04);
        }
        .info-row:last-child { border-bottom: none; }
        .info-row span { color: var(--text-dim); }
        .info-row strong { color: var(--text); }
        .badge-suspended {
            display: inline-block; padding: 4px 12px; border-radius: 20px;
            background: rgba(244,114,182,0.15); color: var(--pink);
            font-size: 12px; font-weight: 700; text-transform: uppercase;
        }
        .mensaje-verificacion {
            background: rgba(251,191,36,0.1);
            border: 1px solid rgba(251,191,36,0.3);
            border-radius: 10px;
            padding: 14px;
            margin-bottom: 20px;
            color: var(--amber);
            font-size: 13px;
            line-height: 1.5;
            display: <?= $forzar_verificacion ? 'block' : 'none' ?>;
        }
        .spinner {
            display: inline-block; width: 18px; height: 18px;
            border: 2px solid rgba(255,255,255,0.2);
            border-top-color: #fff; border-radius: 50%;
            animation: spin 0.8s linear infinite;
            vertical-align: middle; margin-right: 6px;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 16px 36px; border-radius: 50px;
            font-weight: 700; font-size: 16px; text-decoration: none;
            transition: all 0.3s; cursor: pointer; border: none; font-family: inherit;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--violet), var(--pink));
            color: #fff; box-shadow: 0 8px 32px rgba(124,111,247,0.3);
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 40px rgba(124,111,247,0.45);
        }
        .btn-refresh {
            background: rgba(255,255,255,0.06);
            border: 1px solid var(--border);
            color: var(--text-dim);
            margin-left: 12px; padding: 16px 24px; font-size: 14px;
        }
        .btn-refresh:hover { background: rgba(255,255,255,0.1); color: var(--text); }
        .btn-refresh.verificando {
            pointer-events: none; opacity: 0.7;
        }
        .footer-text { margin-top: 20px; font-size: 12px; color: var(--text-dim); opacity: 0.7; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; } }
        .pulse { animation: pulse 2s infinite; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <span class="icon pulse">🔒</span>
            <h1>Suscripción Suspendida</h1>
            <p class="subtitle">
                Hola <strong><?php echo htmlspecialchars($nombre); ?></strong>,<br>
                tu suscripción mensual de <strong>Ventrix v7.2 PRO</strong> está actualmente <strong>suspendida</strong> 
                por falta de pago.
            </p>

            <!-- Mensaje después de verificar -->
            <?php if ($mensaje_verificacion): ?>
            <div class="mensaje-verificacion"><?= $mensaje_verificacion ?></div>
            <?php endif; ?>

            <div class="info-box">
                <div class="info-row">
                    <span>Estado:</span>
                    <span class="badge-suspended">⏸️ Suspendido</span>
                </div>
                <?php if ($negocio): ?>
                <div class="info-row">
                    <span>Negocio:</span>
                    <strong><?php echo htmlspecialchars($negocio); ?></strong>
                </div>
                <?php endif; ?>
                <div class="info-row">
                    <span>Cuota mensual:</span>
                    <strong>$<?php echo number_format($precio, 2); ?></strong>
                </div>
                <?php if ($proximo_pago): ?>
                <div class="info-row">
                    <span>Pago vencido desde:</span>
                    <strong style="color: var(--pink);"><?php echo date('d/m/Y', strtotime($proximo_pago)); ?></strong>
                </div>
                <?php endif; ?>
            </div>

            <p style="color: var(--text-dim); font-size: 14px; margin-bottom: 24px; line-height: 1.6;">
                Para reactivar tu sistema, realiza el pago de <strong>$<?php echo number_format($precio, 2); ?></strong> 
                y carga tu comprobante en el <strong>Portal del Cliente</strong>.
                Tu servicio se reactivará automáticamente al confirmar el pago.
            </p>

            <div>
                <a href="<?php echo htmlspecialchars($landing_url); ?>#cliente-portal" class="btn btn-primary" target="_blank">
                    💳 Ir al Portal de Pago
                </a>
                <a href="suscripcion_suspendida.php?verificar=1" class="btn btn-refresh" id="btn-verificar" onclick="verificarAhora(event)">
                    🔄 Ya pagué, verificar
                </a>
            </div>
        </div>
        <p class="footer-text">
            ⚡ Ventrix v7.2 PRO — ¿Dudas? Contacta a soporte desde la página principal.
        </p>
    </div>

    <script>
    function verificarAhora(e) {
        var btn = document.getElementById('btn-verificar');
        btn.classList.add('verificando');
        btn.innerHTML = '<span class="spinner"></span> Verificando con el servidor...';
        // El navegador seguirá el enlace normalmente después de la animación
        setTimeout(function() {
            window.location.href = 'suscripcion_suspendida.php?verificar=1&t=' + Date.now();
        }, 600);
        e.preventDefault();
    }
    </script>
</body>
</html>
