<?php require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-t');
$s = $pdo->prepare('SELECT bill_no,bill_to,invoice_date,subtotal,taxable,cgst,sgst,igst,grand_total FROM invoices WHERE invoice_date BETWEEN ? AND ? ORDER BY invoice_date,bill_no');
$s->execute([$from, $to]);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="vivek-sales-report-' . $from . '-' . $to . '.csv"');
$o = fopen('php://output', 'w');
fputcsv($o, ['Bill No', 'Customer', 'Invoice Date', 'Subtotal', 'Taxable Value', 'CGST', 'SGST', 'IGST', 'Grand Total']);
while ($r = $s->fetch())
    fputcsv($o, $r);
fclose($o);
