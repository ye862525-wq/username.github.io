<?php
$page_title = '🎤 Búsqueda por Voz · Ventrix';
session_start(); 
require_once 'conexion.php';

if (!isset($_SESSION['uid'])) { 
    header('Location: index.php'); 
    exit; 
}
?>

<?php include __DIR__ . '/sidebar.php'; ?>

<style>
/* Estilos para el botón de voz interactivo y resultados */
.voice-container {
    text-align: center;
    padding: 30px 20px;
}

.voice-btn {
    width: 90px;
    height: 90px;
    border-radius: 50%;
    background: #2563eb;
    color: #ffffff;
    border: none;
    font-size: 38px;
    cursor: pointer;
    box-shadow: 0 4px 15px rgba(37, 99, 235, 0.3);
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 15px;
    outline: none;
}

.voice-btn:hover {
    transform: scale(1.05);
    background: #1d4ed8;
}

.voice-btn.listening {
    background: #ef4444;
    box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7);
    animation: pulse-ring 1.2s infinite cubic-bezier(0.66, 0, 0, 1);
}

@keyframes pulse-ring {
    to {
        box-shadow: 0 0 0 25px rgba(239, 68, 68, 0);
    }
}

.result-item {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 12px 16px;
    margin-top: 8px;
    text-align: left;
    cursor: pointer;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: all 0.2s;
}

.result-item:hover {
    background: #f1f5f9;
    border-color: #cbd5e1;
}

.voice-badge {
    background: #e0e7ff;
    color: #3730a3;
    padding: 4px 8px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}
</style>

<div class="contenedor" style="max-width:100%">
    <!-- Encabezado -->
    <div class="flex-between mb-20">
        <h2 style="border-bottom:3px solid #ddd; padding-bottom:8px">🎤 Búsqueda y Control por Voz</h2>
        <a href="index.php" class="btn">← Volver a Caja</a>
    </div>

    <!-- Panel de Actuación por Voz -->
    <div class="stat-card voice-container mb-20">
        <h3 style="margin-top:0; color:#1e293b;">🗣️ Di el nombre de un producto o comando</h3>
        
        <button id="voice-btn" class="voice-btn" onclick="toggleListen()" title="Haga clic para hablar">
            🎤
        </button>

        <div id="voice-status" style="color:#64748b; font-size:15px; font-weight:500; margin:10px 0;">
            Presiona el micrófono y habla...
        </div>

        <div id="voice-results" style="max-width:600px; margin:20px auto 0 auto;"></div>
    </div>

    <!-- Comandos Soportados -->
    <div class="stat-card" style="padding:25px;">
        <h3 style="margin-top:0; margin-bottom:15px; border-bottom:1px solid #eee; padding-bottom:10px; color:#1e293b;">
            💡 Comandos de Voz Disponibles
        </h3>
        
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:15px;">
            <div style="background:#f8fafc; padding:12px; border-radius:8px; border:1px solid #e2e8f0;">
                <span class="voice-badge">🔍 Buscar</span>
                <p style="margin:8px 0 0 0; font-size:13px; color:#475569;">
                    <b>"Buscar [nombre o código]"</b><br>
                    Muestra resultados de productos en tiempo real.
                </p>
            </div>

            <div style="background:#f8fafc; padding:12px; border-radius:8px; border:1px solid #e2e8f0;">
                <span class="voice-badge">🚀 Navegación</span>
                <p style="margin:8px 0 0 0; font-size:13px; color:#475569;">
                    <b>"Ir a [módulo]"</b> o <b>"[módulo]"</b><br>
                    Navega a: caja, productos, clientes, reportes, usuarios...
                </p>
            </div>

            <div style="background:#f8fafc; padding:12px; border-radius:8px; border:1px solid #e2e8f0;">
                <span class="voice-badge">💳 Acciones</span>
                <p style="margin:8px 0 0 0; font-size:13px; color:#475569;">
                    <b>"Cobrar"</b> o <b>"Nuevo cliente"</b><br>
                    Abre accesos o funciones directas en el sistema.
                </p>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script>
var recognition = null;
var listening = false;

function toggleListen() {
    if (!('webkitSpeechRecognition' in window) && !('SpeechRecognition' in window)) {
        alert('Tu navegador no soporta el reconocimiento por voz. Se recomienda usar Google Chrome.');
        return;
    }

    if (!recognition) {
        var SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
        recognition = new SpeechRecognition();
        recognition.lang = 'es-VE';
        recognition.continuous = false;
        recognition.interimResults = false;

        recognition.onresult = function(e) {
            var text = e.results[0][0].transcript.trim();
            $('#voice-status').html('🗣️ Escuchado: <b>"' + text + '"</b>');
            procesarComando(text);
        };

        recognition.onerror = function(e) {
            stopListen();
            $('#voice-status').text('❌ No se logró comprender el audio. Intenta de nuevo.');
        };

        recognition.onend = function() {
            stopListen();
        };
    }

    if (listening) {
        stopListen();
    } else {
        recognition.start();
        listening = true;
        $('#voice-btn').addClass('listening');
        $('#voice-status').text('🎤 Escuchando... Habla ahora');
    }
}

function stopListen() {
    listening = false;
    $('#voice-btn').removeClass('listening');
    if ($('#voice-status').text().includes('Escuchando')) {
        $('#voice-status').text('Presiona el micrófono y habla...');
    }
}

function procesarComando(text) {
    var t = text.toLowerCase();
    var resultDiv = $('#voice-results');
    resultDiv.empty();

    // Tabla de rutas para navegación rápida
    var rutas = {
        'caja': 'index.php',
        'productos': 'productos.php',
        'clientes': 'clientes.php',
        'proveedores': 'proveedores.php',
        'compras': 'compras.php',
        'reportes': 'reportes.php',
        'dashboard': 'dashboard.php',
        'creditos': 'creditos.php',
        'cierre': 'cierre_caja.php',
        'cotizaciones': 'cotizaciones.php',
        'devoluciones': 'devoluciones.php',
        'ajustes': 'ajustes.php',
        'usuarios': 'usuarios.php',
        'gastos': 'gastos.php'
    };

    // 1. Detección de Navegación por Voz
    for (var k in rutas) {
        if (t.includes(k)) {
            resultDiv.html('<p style="color:#2563eb; font-weight:bold;">🚀 Redirigiendo a ' + k + '...</p>');
            setTimeout(function() {
                window.location.href = rutas[k];
            }, 600);
            return;
        }
    }

    // 2. Detección de Búsqueda de Productos
    if (t.includes('buscar ')) {
        var q = t.replace('buscar ', '').trim();
        resultDiv.html('<p style="color:#64748b;">🔍 Buscando "' + q + '"...</p>');

        $.getJSON('buscar_producto.php?term=' + encodeURIComponent(q), function(data) {
            var html = '<h4 style="text-align:left; margin-bottom:10px; color:#1e293b;">Resultados encontrados:</h4>';
            if (data && data.length > 0) {
                $.each(data, function(i, p) {
                    var precio = parseFloat(p.precio_bs || 0).toFixed(2);
                    html += '<div class="result-item" onclick="seleccionarProducto(' + p.id + ', \'' + p.nombre + '\')">';
                    html += '  <div><b>' + p.nombre + '</b> <br><small style="color:#64748b">Stock: ' + p.stock + '</small></div>';
                    html += '  <div style="font-weight:bold; color:#16a34a;">Bs. ' + precio + '</div>';
                    html += '</div>';
                });
            } else {
                html = '<p style="color:#ef4444; font-weight:500;">❌ No se encontraron productos coincidentes.</p>';
            }
            resultDiv.html(html);
        }).fail(function() {
            resultDiv.html('<p style="color:#ef4444;">Ocurrió un error al consultar el catálogo.</p>');
        });
    } 
    else if (t.includes('nuevo cliente')) {
        window.location.href = 'clientes.php?action=nuevo';
    } 
    else if (t.includes('cobrar')) {
        alert('Para realizar un cobro por voz, ingresa al módulo de Caja principal.');
    } 
    else {
        resultDiv.html(`
            <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:12px; color:#991b1b; text-align:left; font-size:14px;">
                <b>Comando no reconocido:</b> "${text}"<br>
                Prueba diciendo: <i>"Buscar refresco"</i> o <i>"Ir a inventario"</i>.
            </div>
        `);
    }
}

function seleccionarProducto(id, nombre) {
    if (window.opener) {
        window.opener.agregarProducto(id);
        alert('Producto ' + nombre + ' enviado a la caja.');
    } else {
        alert('Producto seleccionado: ' + nombre + ' (ID: ' + id + ')');
    }
}
</script>

<?php include __DIR__ . '/footer.php'; ?>