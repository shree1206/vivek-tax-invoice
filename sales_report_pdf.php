<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/vendor/autoload.php';

use Mpdf\Mpdf;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;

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
$sql = "SELECT bill_no, invoice_date, taxable, cgst, sgst, grand_total, customer_gstin
        FROM invoices
        WHERE invoice_date BETWEEN ? AND ?
        ORDER BY CAST(bill_no AS UNSIGNED) ASC";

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

// Get default mPDF font directories
$defaultConfig = (new ConfigVariables())->getDefaults();
$defaultFontConfig = (new FontVariables())->getDefaults();

// Register custom Hindi font
$fontDirs = $defaultConfig['fontDir'];

$fontData = $defaultFontConfig['fontdata'];

$fontData['notosansdevanagari'] = [
    'R' => 'NotoSansDevanagari-Regular.ttf',
    'B' => 'NotoSansDevanagari-Bold.ttf',
];

// Create mPDF instance
$mpdf = new Mpdf([
    'mode' => 'utf-8',
    'format' => 'A4',
    'orientation' => 'P',

    'margin_left' => 15,
    'margin_right' => 15,
    'margin_top' => 15,
    'margin_bottom' => 15,

    'fontDir' => array_merge($fontDirs, [
        __DIR__ . '/fonts'
    ]),

    'fontdata' => $fontData,

    'default_font' => 'notosansdevanagari',
]);

// Enable Hindi language and script handling
$mpdf->autoScriptToLang = true;
$mpdf->autoLangToFont = true;

// PDF HTML
$html = '
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">

<style>

    body {
        font-family: notosansdevanagari, sans-serif;
        font-size: 11px;
        color: #222;
    }

    .hindi-heading {
        font-family: notosansdevanagari;
        font-size: 10px;
        font-weight: bold;
        text-align: center;
        margin-bottom: 12px;
    }

    .invoice-header {
        border: 3px solid #222;
        padding: 4px 5px;
        text-align: center;
        margin-bottom: 14px;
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
        padding: 7px 15px;
        font-size: 13px;
        font-weight: bold;
    }

    .company-name {
        font-family: sans-serif;
        font-size: 25px;
        font-weight: bold;
        margin: 8px 0;
        letter-spacing: 1px;
    }

    .company-address {
        font-family: sans-serif;
        font-size: 14px;
        font-weight: bold;
        margin-bottom: 12px;
    }

    .dealer-line {
        font-family: sans-serif;
        border-top: 3px solid #222;
        padding-top: 10px;
        font-size: 14px;
        font-weight: bold;
    }

    .report-title {
        font-family: sans-serif;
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

    <div class="hindi-heading" lang="hi">
        श्री दाऊजी सदा सहाय करें
    </div>

    <table class="top-info">
        <tr>
            <td align="left">
                GSTIN : 09ABXPC8485D1Z3
            </td>

            <td>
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
        Authorised Dealers : R C Plasto Tank &amp; Pipes Pvt. Ltd.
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
    <th width="17%">GST NO.</th>
    <th width="17%">Taxable Value</th>
    <th width="14%">CGST</th>
    <th width="14%">SGST</th>
    <th width="18%">Grand Total</th>
</tr>
</thead>

<tbody>
';

// Invoice records
if (count($invoices) > 0) {

    foreach ($invoices as $row) {

        $html .= '
        <tr>
            <td class="text-center">' . e($row['bill_no']) . '</td>

            <td class="text-center">' .
            e(displayDate($row['invoice_date'])) .
            '</td>

            <td class="text-right">' .
            e($row['customer_gstin']) .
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
        <td colspan="3" class="text-center"><b>TOTAL</b></td>

        <td class="text-right"><b>' . money($totalTaxable) . '</b></td>

        <td class="text-right"><b>' . money($totalCGST) . '</b></td>

        <td class="text-right"><b>' . money($totalSGST) . '</b></td>

        <td class="text-right"><b>' . money($totalGrand) . '</b></td>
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

// Generate PDF
$mpdf->WriteHTML($html);

// Download PDF
$mpdf->Output(
    'vivek-sales-report-' . $from . '-' . $to . '.pdf',
    \Mpdf\Output\Destination::DOWNLOAD
);

exit;
