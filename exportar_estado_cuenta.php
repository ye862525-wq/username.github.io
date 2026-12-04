<?php
/**
 * Ventrix v8 — Exportar Estado de Cuenta (botón PDF en reportes.php)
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

$fecha  = $_GET['fecha'] ?? date('Y-m-d');
$metodo = $_GET['metodo'] ?? '';
$tasa   = function_exists('obtenerTasa') ? obtenerTasa() : 0;

try {
    $sql = "SELECT id, created_at AS fecha, cliente, metodo_pago AS metodo, total_bs, tasa_bcv 
            FROM ventas WHERE DATE(created_at) = :fecha AND anulada = 0";
    if (!empty($metodo)) $sql .= " AND metodo_pago = :metodo";
    $sql .= " ORDER BY id DESC";

    $stmt = $conexion->prepare($sql);
    $params = [':fecha' => $fecha];
    if (!empty($metodo)) $params[':metodo'] = $metodo;
    $stmt->execute($params);
    $ventas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $ventas = [];
}

class PDF_ExportarEstado extends FPDF {
    function Header() {
        $this->SetFont('Arial', 'B', 14);
        $this->Cell(0, 8, utf8_decode('VENTRIX - LIBRO DE VENTAS Y CUADRE DE CAJA'), 0, 1, 'C');
        $this->SetFont('Arial', '', 9);
        $this->Cell(0, 5, utf8_decode('Reporte Oficial de Operaciones'), 0, 1, 'C');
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

$pdf = new PDF_ExportarEstado('P', 'mm', 'A4');
$pdf->AliasNbPages();
$pdf->AddPage();

$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(35, 6, utf8_decode('Fecha de Consulta:'), 0, 0);
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(65, 6, date('d/m/Y', strtotime($fecha)), 0, 0);
$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(30, 6, utf8_decode('Metodo de Pago:'), 0, 0);
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(60, 6, utf8_decode(!empty($metodo) ? $metodo : 'Todos los metodos'), 0, 1);

if ($tasa > 0) {
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(35, 6, utf8_decode('Tasa Referencial:'), 0, 0);
    $pdf->SetFont('Arial', '', 9);
    $pdf->Cell(65, 6, 'Bs. ' . number_format($tasa, 2, ',', '.') . ' / USD', 0, 1);
}
$pdf->Ln(4);

$pdf->SetFont('Arial', 'B', 8);
$pdf->SetFillColor(241, 245, 249);
$pdf->Cell(18, 7, utf8_decode('# Reg.'), 1, 0, 'C', true);
$pdf->Cell(32, 7, utf8_decode('Hora / Fecha'), 1, 0, 'C', true);
$pdf->Cell(60, 7, utf8_decode('Cliente'), 1, 0, 'L', true);
$pdf->Cell(35, 7, utf8_decode('Metodo'), 1, 0, 'C', true);
$pdf->Cell(45, 7, utf8_decode('Monto Total'), 1, 1, 'R', true);

$pdf->SetFont('Arial', '', 8);
$totalBs  = 0;
$totalUsd = 0;

if (!empty($ventas)) {
    foreach ($ventas as $v) {
        $montoBs   = floatval($v['total_bs'] ?? 0);
        $tasaVenta = floatval($v['tasa_bcv'] ?? $tasa);
        $montoUsd  = ($tasaVenta > 0) ? ($montoBs / $tasaVenta) : 0;
        $totalBs  += $montoBs;
        $totalUsd += $montoUsd;
        $hora = (strlen($v['fecha']) > 10) ? substr($v['fecha'], 11, 8) : $v['fecha'];

        $pdf->Cell(18, 6, '#' . $v['id'], 1, 0, 'C');
        $pdf->Cell(32, 6, $hora, 1, 0, 'C');
        $pdf->Cell(60, 6, utf8_decode(substr($v['cliente'] ?? 'Publico General', 0, 32)), 1, 0, 'L');
        $pdf->Cell(35, 6, utf8_decode($v['metodo'] ?? 'Efectivo'), 1, 0, 'C');
        $pdf->Cell(45, 6, 'Bs. ' . number_format($montoBs, 2, ',', '.') . ' ($' . number_format($montoUsd, 2, '.', ',') . ')', 1, 1, 'R');
    }
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->Cell(145, 7, utf8_decode('TOTAL ACUMULADO'), 1, 0, 'R', true);
    $pdf->Cell(45, 7, 'Bs. ' . number_format($totalBs, 2, ',', '.') . ' ($' . number_format($totalUsd, 2, '.', ',') . ')', 1, 1, 'R', true);
} else {
    $pdf->Cell(190, 8, utf8_decode('No existen operaciones registradas para el filtro seleccionado.'), 1, 1, 'C');
}

ob_end_clean();
$pdf->Output('I', 'Estado_Cuenta_' . $fecha . '.pdf');
exit;
