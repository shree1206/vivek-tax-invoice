<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$id = (int) ($_GET['id'] ?? 0);
$q = $pdo->prepare('SELECT * FROM invoices WHERE id=?');
$q->execute([$id]);
$inv = $q->fetch();
if (!$inv) {
    http_response_code(404);
    exit('Invoice not found.');
}
$q = $pdo->prepare('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY id');
$q->execute([$id]);
$items = $q->fetchAll();
$co = company($pdo);
$paidQ = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?');
$paidQ->execute([$id]);
$paid = (float) $paidQ->fetchColumn();
$due = max(0, (float) $inv['grand_total'] - $paid);
$url = ($co['public_base_url'] ? rtrim($co['public_base_url'], '/') : ((!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/'))) . '/invoice.php?id=' . $id;
$msg = "Hello " . ($inv['bill_to']) . ",\nPlease find your tax invoice " . $inv['bill_no'] . " from " . $co['business_name'] . ".\nInvoice total: ₹" . money($inv['grand_total']) . "\nOutstanding: ₹" . money($due) . "\nView invoice: " . $url;
$waNumber = preg_replace('/\D/', '', $inv['customer_phone'] ?? '');
if (strlen($waNumber) === 10)
    $waNumber = '91' . $waNumber;
$wa = 'https://wa.me/' . $waNumber . '?text=' . rawurlencode($msg);
$waGeneric = 'https://wa.me/?text=' . rawurlencode($msg);
$waLink = !empty($waNumber) ? $wa : $waGeneric;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= h($inv['bill_no']) ?></title>
    <link rel="stylesheet" href="assets/css/invoice.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

    <script src="https://unpkg.com/jspdf@2.5.2/dist/jspdf.umd.min.js"></script>
</head>

<body>
    <div class="print-actions"><a href="invoices.php">← Invoice history</a>
        <div><a class="wa-action" href="<?= h($waLink) ?>" target="_blank" rel="noopener">Share on WhatsApp</a> <a
                href="index.php?edit=<?= $id ?>">Edit invoice</a> <button type="button" id="downloadPdfBtn">Download PDF</button>
            <?php if (isLoggedIn()): ?>

                <?php
                if (empty($_SESSION['logout_csrf'])) {
                    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
                }
                ?>

                <form method="POST" action="logout.php" style="display:inline">

                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['logout_csrf']) ?>">

                    <button type="submit" class="btn btn-light">
                        Logout
                    </button>

                </form>

            <?php endif; ?>
        </div>
    </div>
    <main class="invoice">
        <header class="inv-header">
            <div class="gstin">GSTIN : <?= h($co['gstin']) ?></div>
            <div class="tax-label">TAX INVOICE</div>
            <div class="phone">Mob. <?= h($co['phone']) ?></div>
            <h1><?= h($co['business_name']) ?></h1>
            <h3><?= h($co['address']) ?></h3>
            <div class="dealer"><?= h($co['dealer_line']) ?></div>
        </header>
        <section class="inv-meta">
            <div><b>Bill No.:</b> <?= h($inv['bill_no']) ?>
                <p><b>Bill To:</b> <?= ($inv['bill_to'] == 'N/A') ? ':....................' : h($inv['bill_to']) ?></p>
                <p><b>Address:</b> <?= h($inv['customer_address'] ?: '....................') ?></p>
                <p><b>GSTIN No.:</b> <?= h($inv['customer_gstin'] ?: '....................') ?></p>
            </div>
            <div>
                <p><b>Bill No.</b> ....................</p>
                <p><b>Date:</b> <?= h(date('d-m-Y', strtotime($inv['invoice_date']))) ?></p>
                <p><b>State:</b> <?= h($inv['place_of_supply'] ?: '—') ?><b> Code:</b> <?= h($co['state_code']) ?></p>
                <p><b>Customer Mobile:</b> <?= h($inv['customer_phone'] ?: '....................') ?></p>
            </div>
        </section>
        <table class="inv-items">
            <thead>
                <tr>
                    <th>Sr. No.</th>
                    <th>Description</th>
                    <th>Unit</th>
                    <th>Qty.</th>
                    <th>Rate</th>
                    <th>Amount (Rs.)</th>
                </tr>
            </thead>
            <tbody><?php foreach ($items as $i => $it): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= h($it['description']) ?></td>
                        <td><?= h($it['unit']) ?></td>
                        <td><?= h($it['qty']) ?></td>
                        <?php if (($it['item_type'] ?? 'product') === 'accessory'): ?>
                            <td></td><td></td>
                        <?php else: ?>
                            <td><?= money($it['rate']) ?></td><td><?= money($it['amount']) ?></td>
                        <?php endif; ?>
                    </tr><?php endforeach; ?><?php for ($i = count($items); $i < 5; $i++): ?>
                    <tr class="blank">
                        <td>&nbsp;</td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr><?php endfor; ?>
            </tbody>
        </table>
        <section class="inv-bottom">
            <div class="left-bottom">
                <div class="bank"><b>BANK DETAILS:</b><br>BANK A/C : ___________________________<br>BANK IFSC :
                    __________________________</div>
                <p class="words"><b>Total Amount in words:</b> <?= h(amountWords($inv['grand_total'])) ?></p>
                <?php if ($inv['notes']): ?>
                    <p class="words"><b>Notes:</b> <?= h($inv['notes']) ?></p><?php endif; ?>
                <div class="disclaimer">All Disputes Subject to Chandausi Jurisdiction only.<br>E. & O.E.</div>
            </div>
            <div class="right-bottom">
                <div class="sum-row"><span>Subtotal</span><b><?= money($inv['subtotal']) ?></b></div>
                <div class="sum-row"><span>Taxable value</span><b><?= money($inv['taxable']) ?></b></div>
                <?php if ($inv['tax_type'] === 'inter'): ?>
                    <div class="sum-row"><span>IGST @ <?= h($inv['gst_rate']) ?>%</span><b><?= money($inv['igst']) ?></b>
                    </div>
                <?php else: ?>
                    <div class="sum-row"><span>CGST @
                            <?= h((float) $inv['gst_rate'] / 2) ?>%</span><b><?= money($inv['cgst']) ?></b></div>
                    <div class="sum-row"><span>SGST @
                            <?= h((float) $inv['gst_rate'] / 2) ?>%</span><b><?= money($inv['sgst']) ?></b></div>
                <?php endif; ?>
                <div class="sum-row total"><span>Total Amount</span><b>₹ <?= money($inv['grand_total']) ?></b></div>
                <div class="sign"><b>For <?= h($co['business_name']) ?></b><span>Authorised Signatory</span></div>
            </div>
        </section>
        <footer>Original Copy : White, Duplicate Copy : Green, Office Copy : Yellow</footer>
    </main>
    <script>
        document.getElementById('downloadPdfBtn').addEventListener('click', async function() {

            const answer = prompt(
                'How many bills on one PDF page?\n\n1 = Portrait\n2 = Landscape (2 side by side)\n4 = Portrait (2 x 2)',
                '2'
            );

            if (answer === null) return;

            const count = Number(answer.trim());

            if (![1, 2, 4].includes(count)) {
                alert('Please select 1, 2 or 4.');
                return;
            }

            const btn = this;

            btn.disabled = true;
            btn.textContent = 'Generating PDF...';

            try {

                const jsPDF = window.jspdf?.jsPDF;

                if (!jsPDF || !window.html2canvas) {
                    throw new Error('PDF libraries are not loaded. Refresh the page and try again.');
                }

                const original = document.querySelector('main.invoice');

                if (!original) {
                    throw new Error('Invoice not found.');
                }

                // Capture original invoice once
                const canvas = await html2canvas(original, {
                    scale: 3,
                    backgroundColor: '#ffffff',
                    useCORS: true,
                    logging: false
                });

                const image = canvas.toDataURL('image/jpeg', 0.95);

                // Image dimensions
                const imageRatio = canvas.width / canvas.height;

                // A4 dimensions
                const isLandscape = count === 2;

                const pageWidth = isLandscape ? 297 : 210;
                const pageHeight = isLandscape ? 210 : 297;

                const pdf = new jsPDF({
                    orientation: isLandscape ? 'landscape' : 'portrait',
                    unit: 'mm',
                    format: 'a4'
                });

                // Layout configuration
                const margin = 5;
                const gap = 2;

                const columns = count === 1 ? 1 : 2;
                const rows = count === 4 ? 2 : 1;

                const availableWidth = pageWidth - (margin * 2) - (gap * (columns - 1));
                const availableHeight = pageHeight - (margin * 2) - (gap * (rows - 1));

                const cellWidth = availableWidth / columns;
                const cellHeight = availableHeight / rows;

                // Fit each invoice inside its cell
                const scale = Math.min(
                    cellWidth / (imageRatio * 100),
                    cellHeight / 100
                );

                const imageHeight = 100 * scale;
                const imageWidth = imageRatio * imageHeight;

                // Place all copies on the SAME PAGE
                for (let i = 0; i < count; i++) {

                    const column = i % columns;
                    const row = Math.floor(i / columns);

                    const x = margin + column * (cellWidth + gap);
                    const y = margin + row * (cellHeight + gap);

                    const centeredX = x + (cellWidth - imageWidth) / 2;
                    const centeredY = y + (cellHeight - imageHeight) / 2;

                    pdf.addImage(
                        image,
                        'JPEG',
                        centeredX,
                        centeredY,
                        imageWidth,
                        imageHeight
                    );
                }

                // Download one-page PDF
                const billNo = <?= json_encode(preg_replace('/[^A-Za-z0-9_-]/', '_', $inv['bill_no'])) ?>;

                pdf.save('Invoice-' + billNo + '-' + count + '-copies.pdf');

            } catch (error) {

                console.error(error);
                alert(error.message || 'Unable to generate PDF.');

            } finally {

                btn.disabled = false;
                btn.textContent = 'Download PDF';

            }

        });
    </script>
</body>

</html>