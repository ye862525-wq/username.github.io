<?php
error_reporting(0); ini_set('display_errors', 0);
include 'conexion.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/lib/fpdf.php';
if (!verificarAuth(false)) { http_response_code(401); exit('Sesión expirada.'); }
$tasa = obtenerTasa();
$cfg = $conexion->query("SELECT * FROM config LIMIT 1")->fetch();
$recargo_activo = intval($cfg['recargo_activo'] ?? 0);
$porcentaje_recargo = $recargo_activo ? floatval($cfg['recargo_pct'] ?? 0) : 0;

$pdf = new FPDF('L', 'mm', 'A4');
$pdf->AddPage();
$pdf->SetFont('Helvetica', 'B', 14);
$pdf->Cell(0, 10, 'Inventario de Productos', 0, 1, 'C');
$pdf->SetFont('Helvetica', '', 10);
$pdf->Cell(0, 6, 'Fecha: ' . date('d/m/Y H:i'), 0, 1, 'C');
if ($recargo_activo) $pdf->Cell(0, 6, 'Recargo Activo: ' . number_format($porcentaje_recargo, 2, ',', '.') . '%', 0, 1, 'C');
$pdf->Ln(5);

$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetFillColor(50, 50, 50); $pdf->SetTextColor(255);
$pdf->Cell(12, 7, 'ID', 1, 0, 'C', true);
$pdf->Cell(65, 7, 'Nombre', 1, 0, 'C', true);
$pdf->Cell(22, 7, 'Costo Bs.', 1, 0, 'C', true);
$pdf->Cell(22, 7, 'Costo USD', 1, 0, 'C', true);
$pdf->Cell(22, 7, 'Venta Bs.', 1, 0, 'C', true);
$pdf->Cell(22, 7, 'Venta USD', 1, 0, 'C', true);
if ($recargo_activo) $pdf->Cell(22, 7, 'Vta+Rec Bs.', 1, 0, 'C', true);
$pdf->Cell(20, 7, 'Margen Bs.', 1, 0, 'C', true);
$pdf->Cell(12, 7, '%', 1, 0, 'C', true);
$pdf->Cell(12, 7, 'Stock', 1, 0, 'C', true);
$pdf->Cell(22, 7, 'Val.Inv.Bs.', 1, 0, 'C', true);
$pdf->Cell(22, 7, 'Gan.Pot.Bs.', 1, 1, 'C', true);

$pdf->SetTextColor(0); $pdf->SetFont('Helvetica', '', 8);
$prods = $conexion->query("SELECT * FROM productos ORDER BY nombre")->fetchAll();

foreach ($prods as $p) {
    $ct = floatval($p['costo_bs'] ?? 0); $cu = floatval($p['costo_usd'] ?? 0);
    $pv = floatval($p['precio_bs'] ?? 0); $pu = floatval($p['precio_usd'] ?? 0);
    $pvR = $recargo_activo ? $pv * (1 + $porcentaje_recargo/100) : $pv;
    $mg = $pv - $ct; $pc = $ct > 0 ? ($mg / $ct) * 100 : 0;
    $st = intval($p['stock']); $vi = $ct * $st; $gp = $mg * $st;

    $pdf->Cell(12, 6, $p['id'], 1, 0, 'C');
    $pdf->Cell(65, 6, mb_substr($p['nombre'], 0, 40), 1);
    $pdf->Cell(22, 6, 'Bs.' . number_format($ct, 2, ',', '.'), 1, 0, 'R');
    $pdf->Cell(22, 6, $cu > 0 ? '$' . number_format($cu, 2, ',', '.') : '-', 1, 0, 'R');
    $pdf->Cell(22, 6, 'Bs.' . number_format($pv, 2, ',', '.'), 1, 0, 'R');
    $pdf->Cell(22, 6, $pu > 0 ? '$' . number_format($pu, 2, ',', '.') : '-', 1, 0, 'R');
    if ($recargo_activo) $pdf->Cell(22, 6, 'Bs.' . number_format($pvR, 2, ',', '.'), 1, 0, 'R');
    $pdf->Cell(20, 6, ($mg >= 0 ? '+' : '') . 'Bs.' . number_format($mg, 2, ',', '.'), 1, 0, 'R');
    $pdf->Cell(12, 6, number_format($pc, 1, ',', '.') . '%', 1, 0, 'R');
    $pdf->Cell(12, 6, $st, 1, 0, 'C');
    $pdf->Cell(22, 6, 'Bs.' . number_format($vi, 2, ',', '.'), 1, 0, 'R');
    $pdf->Cell(22, 6, 'Bs.' . number_format($gp, 2, ',', '.'), 1, 1, 'R');
}
$pdf->Output('I', 'inventario.pdf');
