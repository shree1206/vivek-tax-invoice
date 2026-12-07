<?php

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Date filters
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-t');

// Validate dates
$isValidDate = function ($date) {
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
};

if (!$isValidDate($from) || !$isValidDate($to) || $from > $to) {
    die('Invalid date range.');
}

// Fetch invoices
$sql = "SELECT bill_no, invoice_date, taxable, cgst, sgst, grand_total
        FROM invoices
        WHERE invoice_date BETWEEN ? AND ?
        ORDER BY invoice_date, bill_no";

$stmt = $pdo->prepare($sql);
$stmt->execute([$from, $to]);

$invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$totalTaxable = 0;
$totalCGST = 0;
$totalSGST = 0;
$totalGrand = 0;

foreach ($invoices as $row) {
    $totalTaxable += (float) $row['taxable'];
    $totalCGST += (float) $row['cgst'];
    $totalSGST += (float) $row['sgst'];
    $totalGrand += (float) $row['grand_total'];
}

// Formatting helpers
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function displayDate($date)
{
    return date('d-m-Y', strtotime($date));
}

// PDF HTML
$html = '
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">

<style>
    @page {
        size: A4 portrait;
        margin: 20px;
    }

    body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 11px;
        color: #222;
    }

    .invoice-header {
        border: 3px solid #222;
        padding: 8px 10px;
        text-align: center;
        margin-bottom: 18px;
        position: relative;
    }

    .top-info {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 20px;
    }

    .top-info td {
        font-size: 12px;
        font-weight: bold;
    }

    .tax-title {
        background: #222;
        color: white;
        padding: 7px 15px;
        font-size: 13px;
        font-weight: bold;
        text-align: center;
    }

    .company-name {
        font-size: 31px;
        font-weight: bold;
        margin: 8px 0;
        letter-spacing: 1px;
    }

    .company-address {
        font-size: 17px;
        font-weight: bold;
        margin-bottom: 12px;
    }

    .dealer-line {
        border-top: 3px solid #222;
        padding-top: 10px;
        font-size: 17px;
        font-weight: bold;
    }

    .report-title {
        font-size: 17px;
        font-weight: bold;
        text-align: center;
        margin: 15px 0 5px;
    }

    .report-period {
        text-align: center;
        font-size: 11px;
        margin-bottom: 15px;
    }

    table.sales-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 10px;
    }

    .sales-table th {
        background: #252525;
        color: #fff;
        padding: 9px 5px;
        border: 1px solid #222;
        font-size: 10px;
    }

    .sales-table td {
        padding: 8px 5px;
        border: 1px solid #777;
        font-size: 10px;
    }

    .sales-table tbody tr:nth-child(even) {
        background: #f2f2f2;
    }

    .text-center {
        text-align: center;
    }

    .text-right {
        text-align: right;
    }

    .total-row {
        background: #e5e5e5 !important;
        font-weight: bold;
    }

    .footer {
        margin-top: 20px;
        text-align: right;
        font-size: 10px;
    }

</style>
</head>

<body>

<div class="invoice-header">

    <table class="top-info">
        <tr>
            <td align="left">
                GSTIN : 09ABXPC8485D1Z3
            </td>

            <td align="center">
                <span class="tax-title">TAX INVOICE</span>
            </td>

            <td align="right">
                Mob. 8630362448
            </td>
        </tr>
    </table>

    <div class="company-name">
        VIVEK ENTERPRISES
    </div>

    <div class="company-address">
        27 Kaithal Gate, Chandausi (Sambhal)
    </div>

    <div class="dealer-line">
        Authorised Exclusive Dealers : Plasto Tank &amp; Furniture
    </div>

</div>

<div class="report-title">
    SALES REPORT
</div>

<div class="report-period">
    Period: ' . e(displayDate($from)) . ' To ' . e(displayDate($to)) . '
</div>

<table class="sales-table">

<thead>
<tr>
    <th width="12%">Bill No.</th>
    <th width="15%">Date</th>
    <th width="17%">Taxable Value</th>
    <th width="14%">CGST</th>
    <th width="14%">SGST</th>
    <th width="18%">Grand Total</th>
</tr>
</thead>

<tbody>
';

if (count($invoices) > 0) {

    foreach ($invoices as $row) {

        $html .= '
        <tr>
            <td class="text-center">' . e($row['bill_no']) . '</td>

            <td class="text-center">' .
            e(displayDate($row['invoice_date'])) .
            '</td>

            <td class="text-right">' .
            money($row['taxable']) .
            '</td>

            <td class="text-right">' .
            money($row['cgst']) .
            '</td>

            <td class="text-right">' .
            money($row['sgst']) .
            '</td>

            <td class="text-right">' .
            money($row['grand_total']) .
            '</td>
        </tr>';
    }

    // Grand totals
    $html .= '
    <tr class="total-row">
        <td colspan="2" class="text-center">TOTAL</td>

        <td class="text-right">' . money($totalTaxable) . '</td>

        <td class="text-right">' . money($totalCGST) . '</td>

        <td class="text-right">' . money($totalSGST) . '</td>

        <td class="text-right">' . money($totalGrand) . '</td>
    </tr>';

} else {

    $html .= '
    <tr>
        <td colspan="6" class="text-center">
            No sales records found for the selected period.
        </td>
    </tr>';
}

$html .= '
</tbody>
</table>

<div class="footer">
    Generated on: ' . date('d-m-Y h:i A') . '
</div>

</body>
</html>
';

// Dompdf configuration
$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);

$dompdf->loadHtml($html);

$dompdf->setPaper('A4', 'portrait');

$dompdf->render();

// Download PDF
$dompdf->stream(
    'vivek-sales-report-' . $from . '-' . $to . '.pdf',
    ['Attachment' => true]
);

exit;