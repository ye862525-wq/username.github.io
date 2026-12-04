<?php
require_once 'conexion.php';

$id = intval($_GET['id'] ?? 0);

$stmt = $conexion->prepare("SELECT d.*, v.cliente, v.total_bs FROM delivery d LEFT JOIN ventas v ON d.venta_id = v.id WHERE d.id = :id");
$stmt->execute([':id' => $id]);
$envio = $stmt->fetch();

$statusIcon = ['pendiente' => '⏳', 'en_camino' => '🛵', 'entregado' => '✅', 'cancelado' => '❌'];
$statusText = [
    'pendiente' => 'Pendiente de Salida',
    'en_camino' => 'En Camino',
    'entregado' => 'Entregado Exitosamente',
    'cancelado' => 'Pedido Cancelado'
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Seguimiento de Envío #<?=$id?> · Ventrix</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Inter', sans-serif;
            background: #f1f5f9;
            margin: 0;
            padding: 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            color: #1e293b;
        }
        .container {
            width: 100%;
            max-width: 480px;
        }
        .card {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.05);
            padding: 30px;
            border-top: 6px solid #2563eb;
        }
        .header {
            text-align: center;
            margin-bottom: 24px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 16px;
        }
        .header h2 {
            margin: 0 0 6px 0;
            font-size: 22px;
            color: #0f172a;
        }
        .header span {
            font-size: 13px;
            color: #64748b;
        }
        .status-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            margin-bottom: 24px;
        }
        .status-label {
            font-size: 12px;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .badge-pendiente { background: #fef3c7; color: #92400e; }
        .badge-en_camino { background: #dbeafe; color: #1e40af; }
        .badge-entregado { background: #d1fae5; color: #065f46; }
        .badge-cancelado { background: #fee2e2; color: #991b1b; }

        .details-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .detail-item {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
            padding-bottom: 10px;
            border-bottom: 1px dashed #f1f5f9;
        }
        .detail-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }
        .detail-title {
            color: #64748b;
            font-weight: 500;
        }
        .detail-value {
            color: #1e293b;
            font-weight: 600;
            text-align: right;
        }
        .error-card {
            text-align: center;
            padding: 20px 0;
            color: #ef4444;
            font-weight: 500;
        }
        .footer-brand {
            text-align: center;
            margin-top: 20px;
            font-size: 12px;
            color: #94a3b8;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <?php if ($envio): ?>
                <div class="header">
                    <h2>📦 Estado de tu Pedido</h2>
                    <span>Envío ID: #<?=$envio['id']?></span>
                </div>

                <div class="status-box">
                    <div class="status-label">Estado Actual</div>
                    <div class="badge badge-<?=$envio['estado']?>">
                        <span><?=$statusIcon[$envio['estado']] ?? ''?></span>
                        <span><?=$statusText[$envio['estado']] ?? ucfirst($envio['estado'])?></span>
                    </div>
                </div>

                <div class="details-list">
                    <div class="detail-item">
                        <span class="detail-title">Cliente</span>
                        <span class="detail-value"><?=htmlspecialchars($envio['cliente'] ?? 'Estimado Cliente')?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-title">Dirección de Entrega</span>
                        <span class="detail-value"><?=htmlspecialchars($envio['direccion_entrega'])?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-title">Zona</span>
                        <span class="detail-value"><?=htmlspecialchars(ucfirst($envio['zona']))?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-title">Repartidor Asignado</span>
                        <span class="detail-value"><?=htmlspecialchars($envio['repartidor'] ?: 'Por asignar')?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-title">Fecha de Registro</span>
                        <span class="detail-value"><?=date('d/m/Y h:i A', strtotime($envio['created_at']))?></span>
                    </div>
                </div>
            <?php else: ?>
                <div class="header">
                    <h2>❌ Pedido No Encontrado</h2>
                </div>
                <div class="error-card">
                    Lo sentimos, el enlace de seguimiento no es válido o el pedido ya no se encuentra disponible.
                </div>
            <?php endif; ?>
        </div>
        <div class="footer-brand">
            Powered by Ventrix Delivery
        </div>
    </div>
</body>
</html>