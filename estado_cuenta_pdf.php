<?php
/**
 * Ventrix v8 — Estado de Cuenta PDF (por período)
 */
ob_start();

include __DIR__ . '/conexion.php';
include __DIR__ . '/lib/fpdf.php';

if (!isset($_SESSION['uid']) && !isset($_SESSION['usuario_id'])) {
    ob_end_clean();
    header('Location: index.php');
    exit;
}

if (!isset($conexion)) {
    ob_end_clean();
    header('Content-Type: text/html; charset=utf-8');
    die('Error: No hay conexion a la base de datos.');
}

$desde = $_GET['desde'] ?? date('Y-m-d');
$hasta = $_GET['hasta'] ?? date('Y-m-d');
$tasa  = function_exists('obtenerTasa') ? obtenerTasa() : 0;

try {
    $stmt = $conexion->prepare("SELECT * FROM ventas WHERE DATE(created_at) BETWEEN :d AND :h ORDER BY id DESC LIMIT 500");
    $stmt->execute([':d' => $desde, ':h' => $hasta]);
    $ventas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $ventas = [];
}

class PDF_EstadoCuenta extends FPDF {
    function Header() {
        $this->SetFont('Arial', 'B', 14);
        $this->Cell(0, 8, utf8_decode('VENTRIX - ESTADO DE CUENTA'), 0, 1, 'C');
        $this->SetFont('Arial', '', 9);
        $this->Cell(0, 5, utf8_decode('Reporte de Ventas y Movimientos'), 0, 1, 'C');
        $this->Ln(4);
        $this->Line(10, $this->GetY(), 200, $this->GetY());
        $this->Ln(5);
    }
    function Footer() {
        $this->SetY(-15);
        $this->SetFont('Arial', 'I', 8);
        $this->Cell(0, 10, utf8_decode('Pagina ') . $this->PageNo() . '/{nb} - Ventrix System', 0, 0, 'C');
    }
}

$pdf = new PDF_EstadoCuenta('P', 'mm', 'A4');
$pdf->AliasNbPages();
$pdf->AddPage();

$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(25, 6, utf8_decode('Periodo:'), 0, 0);
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(165, 6, date('d/m/Y', strtotime($desde)) . ' - ' . date('d/m/Y', strtotime($hasta)), 0, 1);

if ($tasa > 0) {
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(25, 6, utf8_decode('Tasa BCV:'), 0, 0);
    $pdf->SetFont('Arial', '', 9);
    $pdf->Cell(165, 6, 'Bs. ' . number_format($tasa, 2, ',', '.') . ' / USD', 0, 1);
}
$pdf->Ln(6);

$totalBs = 0;
$totalVentas = 0;
$totalAnuladas = 0;
foreach ($ventas as $v) {
    if ($v['anulada']) { $totalAnuladas++; }
    else { $totalVentas++; $totalBs += floatval($v['total_bs'] ?? 0); }
}
$totalUsd = ($tasa > 0) ? ($totalBs / $tasa) : 0;

$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(0, 7, utf8_decode('RESUMEN DEL PERIODO'), 0, 1, 'L');
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(60, 6, utf8_decode('Total de Transacciones:'), 0, 0);
$pdf->Cell(40, 6, count($ventas), 0, 1);
$pdf->Cell(60, 6, utf8_decode('Ventas Activas:'), 0, 0);
$pdf->Cell(40, 6, $totalVentas, 0, 1);
$pdf->Cell(60, 6, utf8_decode('Ventas Anuladas:'), 0, 0);
$pdf->Cell(40, 6, $totalAnuladas, 0, 1);
$pdf->Cell(60, 6, utf8_decode('Total Recaudado (Bs.):'), 0, 0);
$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(40, 6, 'Bs. ' . number_format($totalBs, 2, ',', '.'), 0, 1);
$pdf->Cell(60, 6, utf8_decode('Total USD (aprox):'), 0, 0);
$pdf->Cell(40, 6, '$ ' . number_format($totalUsd, 2, '.', ','), 0, 1);

$pdf->Ln(5);

$pdf->SetFont('Arial', 'B', 8);
$pdf->SetFillColor(241, 245, 249);
$pdf->Cell(18, 7, '# Venta', 1, 0, 'C', true);
$pdf->Cell(30, 7, 'Fecha', 1, 0, 'C', true);
$pdf->Cell(55, 7, 'Cliente', 1, 0, 'L', true);
$pdf->Cell(30, 7, 'Metodo Pago', 1, 0, 'C', true);
$pdf->Cell(28, 7, 'Total Bs.', 1, 0, 'R', true);
$pdf->Cell(29, 7, 'Estado', 1, 1, 'C', true);

$pdf->SetFont('Arial', '', 8);

if (!empty($ventas)) {
    foreach ($ventas as $v) {
        $montoBs = floatval($v['total_bs'] ?? 0);
        $anulada = $v['anulada'] ?? 0;
        $metodoPago = $v['metodo_pago'] ?? 'Efectivo';
        $estado = $anulada ? 'ANULADA' : 'ACTIVA';
        
        if ($anulada) $pdf->SetTextColor(150, 150, 150);

        $pdf->Cell(18, 6, '#' . $v['id'], 1, 0, 'C');
        $pdf->Cell(30, 6, date('d/m/Y', strtotime($v['created_at'])), 1, 0, 'C');
        $pdf->Cell(55, 6, utf8_decode(substr($v['cliente'] ?? 'General', 0, 28)), 1, 0, 'L');
        $pdf->Cell(30, 6, utf8_decode($metodoPago), 1, 0, 'C');
        $pdf->Cell(28, 6, 'Bs. ' . number_format($montoBs, 2, ',', '.'), 1, 0, 'R');
        
        if ($anulada) {
            $pdf->SetTextColor(220, 38, 38);
            $pdf->Cell(29, 6, $estado, 1, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);
        } else {
            $pdf->SetTextColor(22, 163, 74);
            $pdf->Cell(29, 6, $estado, 1, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }
    }
} else {
    $pdf->Cell(190, 8, utf8_decode('No hay ventas registradas en este periodo.'), 1, 1, 'C');
}

ob_end_clean();
$pdf->Output('I', 'Estado_Cuenta_' . $desde . '_al_' . $hasta . '.pdf');
exit;
