<?php
/**
 * Ventrix — Página de Activación de Licencia
 * El cliente digita su clave de licencia aquí.
 */
session_start();
require_once __DIR__ . '/licencia.php';

$error = '';
$prefill_key = isset($_GET['key']) ? trim($_GET['key']) : '';
$exito = false;
$cliente_nombre = '';

// Si ya está activado, redirigir al POS
if (ventrix_esta_activado()) {
    header('Location: index.php');
    exit;
}

// Procesar activación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['license_key'])) {
    $key = trim($_POST['license_key']);
    
    if (strlen($key) < 8) {
        $error = 'La clave de licencia es demasiado corta.';
    } else {
        $resultado = ventrix_validar_key($key);
        
        if ($resultado['success']) {
            // Guardar key localmente
            ventrix_save_license_key($key);
            $exito = true;
            $cliente_nombre = $resultado['cliente_nombre'] ?? 'Cliente';
            
            // Limpiar caché
            unset($_SESSION['ventrix_licencia_cache'], $_SESSION['ventrix_licencia_cache_time']);
        } else {
            $error = $resultado['message'];
        }
    }
}

$landing_url = defined('VENTRIX_LANDING_URL') ? rtrim(VENTRIX_LANDING_URL, '/') : '#';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🔑 Activar Licencia — Ventrix</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0a0a1a; --surface: rgba(255,255,255,0.04);
            --violet: #7c6ff7; --teal: #5eead4; --pink: #f472b6;
            --amber: #fbbf24; --text: #e2e8f0; --text-dim: #94a3b8;
            --border: rgba(255,255,255,0.1);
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
        .container { max-width: 480px; width: 100%; text-align: center; }
        .card {
            background: rgba(255,255,255,0.04);
            border: 1px solid rgba(124,111,247,0.3);
            border-radius: 24px;
            padding: 48px 36px;
            backdrop-filter: blur(20px);
            box-shadow: 0 20px 60px rgba(0,0,0,0.4), 0 0 40px rgba(124,111,247,0.1);
        }
        .logo {
            font-size: 48px; margin-bottom: 12px; display: block;
        }
        h1 {
            font-size: 22px; font-weight: 800; margin-bottom: 6px;
            background: linear-gradient(135deg, var(--teal), var(--violet));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
        }
        .subtitle { color: var(--text-dim); font-size: 14px; line-height: 1.6; margin-bottom: 28px; }
        .input-group { margin-bottom: 20px; text-align: left; }
        .input-group label { font-size: 13px; font-weight: 600; color: var(--text-dim); display: block; margin-bottom: 6px; }
        .input-group input {
            width: 100%; padding: 16px 20px; border-radius: 14px;
            background: rgba(255,255,255,0.05); border: 2px solid var(--border);
            color: var(--text); font-family: 'JetBrains Mono', 'Courier New', monospace;
            font-size: 18px; letter-spacing: 2px; text-align: center;
            outline: none; transition: all 0.3s;
        }
        .input-group input:focus {
            border-color: var(--violet);
            box-shadow: 0 0 0 4px rgba(124,111,247,0.15);
            background: rgba(255,255,255,0.08);
        }
        .input-group input::placeholder {
            color: rgba(255,255,255,0.15); letter-spacing: 1px; font-size: 14px;
        }
        .hint { font-size: 11px; color: var(--text-muted); margin-top: 6px; text-align: center; }
        .error {
            background: rgba(244,114,182,0.1); border: 1px solid rgba(244,114,182,0.3);
            color: var(--pink); padding: 12px 16px; border-radius: 10px;
            font-size: 13px; margin-bottom: 16px; display: <?= $error ? 'block' : 'none' ?>;
        }
        .success-box {
            text-align: center; padding: 10px 0;
        }
        .success-icon { font-size: 56px; display: block; margin-bottom: 16px; }
        .success-box h2 { color: var(--teal); font-size: 20px; margin-bottom: 8px; }
        .success-box p { color: var(--text-dim); font-size: 14px; margin-bottom: 20px; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            padding: 16px 36px; border-radius: 50px; font-weight: 700; font-size: 16px;
            text-decoration: none; transition: all 0.3s; cursor: pointer;
            border: none; font-family: inherit; width: 100%;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--violet), var(--pink));
            color: #fff; box-shadow: 0 8px 32px rgba(124,111,247,0.3);
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 12px 40px rgba(124,111,247,0.45); }
        .btn-primary:disabled { opacity: 0.5; cursor: wait; transform: none; }
        .spinner {
            display: inline-block; width: 18px; height: 18px;
            border: 2px solid rgba(255,255,255,0.2);
            border-top-color: #fff; border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .footer-text { margin-top: 20px; font-size: 12px; color: var(--text-dim); opacity: 0.7; }
        .footer-text a { color: var(--violet); }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <?php if ($exito): ?>
                <!-- ACTIVACIÓN EXITOSA + CONFIGURAR ACCESO -->
                <div class="success-box">
                    <span class="success-icon">✅</span>
                    <h2>¡Licencia Activada!</h2>
                    <p>Bienvenido <strong><?= htmlspecialchars($cliente_nombre) ?></strong>.</p>
                    <p style="font-size:14px;color:#94a3b8;margin-bottom:20px;">Configura tu acceso de administrador. Usa el <strong>mismo email y contraseña</strong> con el que te registraste en la página de suscripción.</p>
                    
                    <div class="error" id="admin-error" style="display:none;"></div>
                    <form id="form-admin-setup" onsubmit="return configurarAdmin(event)" style="text-align:left;">
                        <div class="input-group">
                            <label>📧 Email</label>
                            <input type="email" id="admin-email" placeholder="tu@email.com" required style="font-family:Inter,sans-serif;letter-spacing:0;font-size:15px;">
                        </div>
                        <div class="input-group">
                            <label>🔑 Contraseña (la misma de tu suscripción)</label>
                            <input type="password" id="admin-password" placeholder="Tu contraseña" required style="font-family:Inter,sans-serif;letter-spacing:0;font-size:15px;">
                        </div>
                        <button type="submit" class="btn btn-primary" id="btn-admin-setup">🔐 Configurar Acceso</button>
                    </form>
                    <p style="font-size:11px;color:#64748b;margin-top:12px;">Esta contraseña será tu PIN de acceso al sistema Ventrix.</p>
                    <div id="admin-ready" style="display:none;">
                        <p style="color:#5eead4;font-size:14px;">✅ Acceso configurado. ¡Bienvenido!</p>
                        <a href="index.php" class="btn btn-primary" style="margin-top:12px;">🚀 Entrar al Sistema</a>
                    </div>
                </div>
            <?php else: ?>
                <!-- FORMULARIO DE ACTIVACIÓN -->
                <span class="logo">⚡</span>
                <h1>Activar Ventrix</h1>
                <p class="subtitle">
                    Ingresa la <strong>clave de licencia</strong> que te proporcionó el vendedor.<br>
                    La encontrarás en el correo de confirmación de tu suscripción.
                </p>

                <div class="error" id="error-msg"><?= htmlspecialchars($error) ?></div>

                <form method="post" id="form-activar" onsubmit="return validarForm()">
                    <div class="input-group">
                        <label>🔑 Clave de Licencia</label>
                        <input type="text" name="license_key" id="license-input"
                               placeholder="Ventrix-XXXX-XXXXXXXXXXXX" value="<?= htmlspecialchars($prefill_key) ?>"
                               autocomplete="off" autofocus required>
                        <p class="hint">Ejemplo: Ventrix-A3F8-X7K2M9P1Q4R6</p>
                    </div>
                    <button type="submit" class="btn btn-primary" id="btn-activar">
                        🔓 Activar Licencia
                    </button>
                </form>
            <?php endif; ?>
        </div>
        <p class="footer-text">
            ⚡ Ventrix v7.2 PRO — 
            <?php if ($landing_url !== '#' && $landing_url !== 'https://tudominio.com'): ?>
                <a href="<?= htmlspecialchars($landing_url) ?>#cliente-portal" target="_blank">Portal del Cliente</a>
            <?php else: ?>
                Contacta a tu proveedor para obtener una licencia.
            <?php endif; ?>
        </p>
    </div>

    <script>
    function validarForm() {
        var input = document.getElementById('license-input');
        var key = input.value.trim();
        var btn = document.getElementById('btn-activar');
        
        if (key.length < 8) {
            document.getElementById('error-msg').textContent = 'La clave es demasiado corta.';
            document.getElementById('error-msg').style.display = 'block';
            return false;
        }
        
        // Mostrar loading
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner"></span> Verificando licencia...';
        return true;
    }
    
    async function configurarAdmin(e) {
    e.preventDefault();
    var email = document.getElementById('admin-email').value.trim();
    var password = document.getElementById('admin-password').value;
    var btn = document.getElementById('btn-admin-setup');
    var error = document.getElementById('admin-error');
    
    if (!email || !password) { error.textContent = 'Completa todos los campos'; error.style.display='block'; return false; }
    if (password.length < 6) { error.textContent = 'La contraseña debe tener al menos 6 caracteres'; error.style.display='block'; return false; }
    
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> Verificando...';
    error.style.display = 'none';
    
    try {
        var fd = new FormData();
        fd.append('email', email);
        fd.append('password', password);
        var resp = await fetch('api/admin-setup.php', { method: 'POST', body: fd });
        var data = await resp.json();
        if (data.success) {
            document.getElementById('form-admin-setup').style.display = 'none';
            document.getElementById('admin-ready').style.display = 'block';
        } else {
            error.textContent = '❌ ' + (data.message || 'Error de verificación');
            error.style.display = 'block';
            btn.disabled = false;
            btn.innerHTML = '🔐 Configurar Acceso';
        }
    } catch(err) {
        error.textContent = '❌ Error de conexión. Intenta de nuevo.';
        error.style.display = 'block';
        btn.disabled = false;
        btn.innerHTML = '🔐 Configurar Acceso';
    }
    return false;
}

// Auto-formatear: quitar espacios y convertir a mayúsculas
    document.getElementById('license-input').addEventListener('input', function(e) {
        this.value = this.value.replace(/\s/g, '').toUpperCase();
    });
    </script>
</body>
</html>
