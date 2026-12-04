<?php
error_reporting(0); header("Content-Type:application/json;charset=utf-8");
include "conexion.php";
require_once __DIR__ . '/helpers.php';
if (!verificarAuth(false)) { http_response_code(401); exit; }

// Endpoint rápido para notificaciones popup
if (isset($_GET['t']) && $_GET['t'] === 'notifs') {
    $uid = intval($_SESSION['uid'] ?? 0);
    $alertas = [];
    try {
        $sc = obtenerStockCritico();
        // Stock bajo
        $bajo = $conexion->prepare("SELECT COUNT(*) as cnt, GROUP_CONCAT(CONCAT(nombre,' (',stock,')') SEPARATOR '|') as prods FROM productos WHERE stock > 0 AND stock <= ?");
        $bajo->execute([$sc]);
        $r = $bajo->fetch();
        if ($r && intval($r['cnt']) > 0) {
            $alertas[] = ['titulo'=>'📦 Stock Bajo','msg'=>intval($r['cnt']).' producto(s): '.str_replace('|',', ',$r['prods']),'urgente'=>true];
        }
        // Agotados
        $agot = $conexion->query("SELECT COUNT(*) FROM productos WHERE stock <= 0")->fetchColumn();
        if (intval($agot) > 0) {
            $alertas[] = ['titulo'=>'🚫 Agotados','msg'=>intval($agot).' producto(s) sin stock','urgente'=>true];
        }
        // Créditos vencidos
        $cred = $conexion->query("SELECT COUNT(*) FROM creditos WHERE estado='pendiente' AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
        if (intval($cred) > 0) {
            $alertas[] = ['titulo'=>'⚠️ Créditos Vencidos','msg'=>intval($cred).' crédito(s) con +30 días','urgente'=>true];
        }
        // Notificaciones no leídas
        $noLeidas = $conexion->prepare("SELECT titulo, mensaje FROM notificaciones WHERE (usuario_id IS NULL OR usuario_id=?) AND leida=0 ORDER BY created_at DESC LIMIT 3");
        $noLeidas->execute([$uid]);
        foreach ($noLeidas->fetchAll() as $nl) {
            $alertas[] = ['titulo'=>'🔔 '.$nl['titulo'],'msg'=>$nl['mensaje'],'urgente'=>false];
        }
    } catch (Exception $e) {}
    echo json_encode(['success'=>true,'alertas'=>$alertas], JSON_UNESCAPED_UNICODE);
    exit;
}

$tasa = obtenerTasa();
$resp = ["success"=>false, "metricas"=>[], "alertas"=>["stock"=>[], "deudas"=>[]], "graficos"=>[]];
try {
    $mes = date("Y-m-01 00:00:00");
    $sc = obtenerStockCritico();
    $qS = $conexion->prepare("SELECT id,nombre,stock FROM productos WHERE stock<=:c ORDER BY stock ASC");
    $qS->execute([":c"=>$sc]);
    $resp["alertas"]["stock"] = $qS->fetchAll();
    $resp["alertas"]["deudas"] = $conexion->query("SELECT id,cliente,monto_bs,abonado_bs,created_at,DATEDIFF(NOW(),created_at) as dias FROM creditos WHERE estado IN('pendiente','parcial') AND DATEDIFF(NOW(),created_at)>=7 ORDER BY dias DESC")->fetchAll();

    $qM = $conexion->prepare("SELECT COALESCE(SUM(total_bs),0) as tb,COUNT(id) as tt FROM ventas WHERE created_at>=:d AND anulada=0");
    $qM->execute([":d"=>$mes]); $rM = $qM->fetch();
    $cD = $conexion->query("SELECT COUNT(DISTINCT cliente) FROM creditos WHERE estado IN('pendiente','parcial')")->fetchColumn();

    $qC = $conexion->prepare("SELECT COALESCE(SUM(vi.cantidad*COALESCE(p.costo_bs,0)),0) FROM ventas_items vi INNER JOIN ventas v ON vi.venta_id=v.id LEFT JOIN productos p ON vi.producto_id=p.id WHERE v.created_at>=:d AND v.anulada=0");
    // Nota: el CMV usa costo_bs que ya fue calculado al momento de la venta.
    // Para productos con costo_usd, el costo_bs se recalcula en guardar_producto.php y editar_eliminar_producto.php.
    $qC->execute([":d"=>$mes]); $costo = floatval($qC->fetchColumn());

    $mM = $conexion->prepare("SELECT COALESCE(SUM(perdida_bs),0) FROM mermas WHERE created_at>=:d");
    $mM->execute([":d"=>$mes]); $mMes = floatval($mM->fetchColumn());

    $gM = $conexion->prepare("SELECT COALESCE(SUM(monto_bs),0) FROM gastos WHERE created_at>=:d");
    $gM->execute([":d"=>$mes]); $gastosMes = floatval($gM->fetchColumn());

    $gananciaBruta = floatval($rM["tb"]); // Total vendido SIN restar costo
    $gananciaNeta = $gananciaBruta - $costo - $mMes - $gastosMes;

    $resp["metricas"] = [
        "mes_bs"=>floatval($rM["tb"]), "transacciones"=>intval($rM["tt"]),
        "deudores"=>intval($cD), "costo_bs"=>$costo, "mermas_bs"=>$mMes, "gastos_bs"=>$gastosMes,
        "ganancia_bruta_bs"=>$gananciaBruta, "ganancia_neta_bs"=>$gananciaNeta
    ];

    for ($i=6;$i>=0;$i--) {
        $dia = date("Y-m-d", strtotime("-$i days"));
        $diaNext = date("Y-m-d", strtotime($dia . ' +1 day'));
        $qD = $conexion->prepare("SELECT COALESCE(SUM(total_bs),0) FROM ventas WHERE created_at >= :d1 AND created_at < :d2 AND anulada=0");
        $qD->execute([":d1"=>$dia, ":d2"=>$diaNext]);
        $resp["graficos"]["ventas_semana"][] = ["fecha"=>date("d/m", strtotime($dia)), "total_bs"=>floatval($qD->fetchColumn())];
    }

    // Métodos de pago desde ventas_pagos
    $qMet = $conexion->prepare("SELECT REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(vp.metodo),'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u') as met_norm, COUNT(DISTINCT vp.venta_id) as cantidad, COALESCE(SUM(vp.monto_bs),0) as total_bs FROM ventas_pagos vp INNER JOIN ventas v ON vp.venta_id=v.id WHERE v.created_at>=:d GROUP BY met_norm ORDER BY cantidad DESC");
    $qMet->execute([":d"=>$mes]);
    $resp["graficos"]["metodos_pago"] = $qMet->fetchAll();
    // Mapear nombres normalizados: credit→Crédito, efectivo→Efectivo, etc
    $nombresBonitos = ['credito'=>'Crédito','efectivo'=>'Efectivo','tarjeta'=>'Tarjeta','pago movil'=>'Pago Móvil'];
    foreach ($resp["graficos"]["metodos_pago"] as &$mp) {
        $mp['metodo'] = $nombresBonitos[$mp['met_norm']] ?? ucfirst($mp['met_norm']);
        unset($mp['met_norm']);
    }

    $qTop = $conexion->prepare("SELECT producto_nombre,SUM(cantidad) as total FROM ventas_items vi INNER JOIN ventas v ON vi.venta_id=v.id WHERE v.created_at>=:d GROUP BY producto_nombre ORDER BY total DESC LIMIT 5");
    $qTop->execute([":d"=>$mes]);
    $resp["graficos"]["productos_top"] = $qTop->fetchAll();

    $resp["success"] = true;
} catch (Exception $e) { $resp["message"] = $e->getMessage(); }
echo json_encode($resp, JSON_UNESCAPED_UNICODE);
