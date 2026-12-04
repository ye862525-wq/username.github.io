<?php
/**
 * Ventrix v8 — Ticket Térmico (80mm)
 */
ob_start();

include __DIR__ . '/conexion.php';
include __DIR__ . '/lib/fpdf.php';

if (!isset($_SESSION['uid']) && !isset($_SESSION['usuario_id'])) {
    ob_end_clean();
    header('Location: index.php');
    exit;
}

$idVenta = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($idVenta <= 0) {
    $page_title = "Ticket Termico";
    include __DIR__ . "/sidebar.php";
    echo '<div class="contenedor">';
    echo '<h2>Ticket Termico</h2>';
    echo '<div class="tarjeta" style="max-width:500px; margin:40px auto; text-align:center; padding:40px;">';
    echo '<p style="font-size:16px; color:#64748b;">Ingrese el numero de venta para generar el ticket termico.</p>';
    echo '<form method="get" style="margin-top:20px;">';
    echo '<input type="number" name="id" class="form-control" placeholder="Numero de Venta" required style="width:200px; display:inline-block;"> ';
    echo '<button type="submit" class="btn btn-blue">Generar Ticket</button>';
    echo '</form></div></div>';
    include __DIR__ . "/footer.php";
    exit;
}

if (!isset($conexion)) {
    ob_end_clean();
    die('Error: No hay conexion a la base de datos.');
}

try {
    $stmt = $conexion->prepare("SELECT * FROM ventas WHERE id = :id AND anulada = 0 LIMIT 1");
    $stmt->execute([':id' => $idVenta]);
    $venta = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$venta) { ob_end_clean(); die('Venta no encontrada o anulada.'); }

    $stmtItems = $conexion->prepare("SELECT * FROM ventas_items WHERE venta_id = :vid");
    $stmtItems->execute([':vid' => $idVenta]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    ob_end_clean();
    die('Error: ' . $e->getMessage());
}

class PDF_Ticket extends FPDF {
    function __construct() {
        parent::__construct('P', 'mm', array(80, 297));
        $this->SetAutoPageBreak(true, 10);
    }
    function Header() {
        $this->SetFont('Arial', 'B', 10);
        $this->Cell(0, 5, 'VENTRIX POS', 0, 1, 'C');
        $this->SetFont('Arial', '', 7);
        $this->Cell(0, 4, 'Sistema de Punto de Venta', 0, 1, 'C');
        $this->Cell(0, 4, date('d/m/Y h:i A'), 0, 1, 'C');
        $this->Ln(2);
        $this->Line(5, $this->GetY(), 75, $this->GetY());
        $this->Ln(2);
    }
    function Footer() {
        $this->SetY(-18);
        $this->SetFont('Arial', 'I', 6);
        $this->Cell(0, 4, 'Gracias por su compra!', 0, 1, 'C');
        $this->Cell(0, 4, 'Ventrix System', 0, 1, 'C');
    }
}

$pdf = new PDF_Ticket();
$pdf->AddPage();

$pdf->SetFont('Arial', 'B', 8);
$pdf->Cell(0, 5, 'FACTURA #' . str_pad($idVenta, 6, '0', STR_PAD_LEFT), 0, 1, 'C');
$pdf->Ln(1);
$pdf->SetFont('Arial', '', 7);
$pdf->Cell(18, 4, 'Cliente:', 0, 0);
$pdf->Cell(0, 4, utf8_decode(substr($venta['cliente'] ?? 'Publico General', 0, 28)), 0, 1);
$pdf->Cell(18, 4, 'Fecha:', 0, 0);
$pdf->Cell(0, 4, date('d/m/Y H:i', strtotime($venta['created_at'])), 0, 1);
$pdf->Ln(2);
$pdf->Line(5, $pdf->GetY(), 75, $pdf->GetY());
$pdf->Ln(2);

$pdf->SetFont('Arial', 'B', 7);
$pdf->Cell(38, 4, 'Producto', 0, 0, 'L');
$pdf->Cell(12, 4, 'Cant', 0, 0, 'C');
$pdf->Cell(20, 4, 'Total Bs.', 0, 1, 'R');
$pdf->Line(5, $pdf->GetY(), 75, $pdf->GetY());
$pdf->Ln(1);

$pdf->SetFont('Arial', '', 7);
$totalBs = 0;
foreach ($items as $it) {
    $cant = floatval($it['cantidad'] ?? 0);
    $subTotal = floatval($it['total_bs'] ?? 0);
    $totalBs += $subTotal;
    $nombre = $it['producto_nombre'] ?? ('Prod. #' . ($it['producto_id'] ?? '?'));
    $pdf->Cell(38, 4, utf8_decode(substr($nombre, 0, 24)), 0, 0, 'L');
    $pdf->Cell(12, 4, number_format($cant, 1, ',', '.'), 0, 0, 'C');
    $pdf->Cell(20, 4, number_format($subTotal, 2, ',', '.'), 0, 1, 'R');
}

$pdf->Ln(2);
$pdf->Line(5, $pdf->GetY(), 75, $pdf->GetY());
$pdf->Ln(2);
$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(30, 5, 'TOTAL:', 0, 0, 'R');
$pdf->Cell(40, 5, 'Bs. ' . number_format($totalBs, 2, ',', '.'), 0, 1, 'R');

$metodoPago = $venta['metodo_pago'] ?? 'Efectivo';
$pdf->SetFont('Arial', '', 7);
$pdf->Cell(30, 4, 'Metodo:', 0, 0, 'R');
$pdf->Cell(40, 4, utf8_decode($metodoPago), 0, 1, 'R');

ob_end_clean();
$pdf->Output('I', 'Ticket_' . str_pad($idVenta, 6, '0', STR_PAD_LEFT) . '.pdf');
exit;
