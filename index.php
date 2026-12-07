<?php
require_once __DIR__ . '/includes/functions.php';
$co = company($pdo);
$editId = (int) ($_GET['edit'] ?? 0);
$initial = null;
if ($editId) {
    $q = $pdo->prepare('SELECT * FROM invoices WHERE id=?');
    $q->execute([$editId]);
    $initial = $q->fetch();
    if (!$initial) {
        http_response_code(404);
        exit('Invoice not found.');
    }
    $q = $pdo->prepare('SELECT description,unit,qty,rate FROM invoice_items WHERE invoice_id=? ORDER BY id');
    $q->execute([$editId]);
    $initial['items'] = $q->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $editId ? 'Edit' : 'Create' ?> Invoice | <?= h($co['business_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Billing & Accounts</span></div>
        <nav class="top-actions nav-links"><a href="index.php" class="btn btn-light">New invoice</a><a
                href="invoices.php" class="btn btn-light">Invoices</a><a href="reports.php"
                class="btn btn-light">Reports</a><a href="customers.php" class="btn btn-light">Customers</a><a
                href="settings.php" class="btn btn-light">Settings</a></nav>
    </header>
    <main class="container">
        <section class="page-heading">
            <div>
                <p class="eyebrow">BILLING WORKSPACE</p>
                <h1><?= $editId ? 'Edit invoice' : 'Create tax invoice' ?></h1>
                <p class="muted">Add products at their final GST-inclusive prices and save your invoice.</p>
            </div>
            <div class="status-pill"><i></i> Auto-calculation enabled</div>
        </section>
        <form id="invoiceForm"><input type="hidden" name="id" value="<?= $editId ?>">
            <section class="panel">
                <div class="panel-title">
                    <div><span class="step">01</span>
                        <h2>Invoice & customer details</h2>
                    </div><span class="small-muted">Company profile from settings</span>
                </div>
                <div class="business-banner">
                    <div>
                        <h3><?= h($co['business_name']) ?></h3>
                        <p><?= h($co['address']) ?></p>
                        <p><?= h($co['dealer_line']) ?></p>
                    </div>
                    <div class="business-meta">
                        <span>GSTIN</span><b><?= h($co['gstin']) ?></b><span>Mobile</span><b><?= h($co['phone']) ?></b>
                    </div>
                </div>
                <div class="form-grid customer-grid"><label class="field span-2">Bill To <input name="bill_to"
                            id="bill_to" placeholder="Customer / business name" required
                            value="<?= h($initial['bill_to'] ?? '') ?>"></label><label class="field">Customer phone /
                        WhatsApp <input name="customer_phone" id="customer_phone" placeholder="10-digit mobile (India)"
                            value="<?= h($initial['customer_phone'] ?? '') ?>"></label><label class="field">Customer GSTIN
                        <input name="customer_gstin" maxlength="15"
                            value="<?= h($initial['customer_gstin'] ?? '') ?>"></label><label class="field">Invoice date
                        <input type="date" name="invoice_date" required
                            value="<?= h($initial['invoice_date'] ?? date('Y-m-d')) ?>"></label><label class="field">Bill
                        number <input value="<?= h($initial['bill_no'] ?? 'Generated automatically on save') ?>"
                            readonly></label><label class="field span-2">Customer address <input name="customer_address"
                            value="<?= h($initial['customer_address'] ?? '') ?>"
                            placeholder="Customer address"></label><label class="field">Place of supply <input
                            name="place_of_supply"
                            value="<?= h($initial['place_of_supply'] ?? 'Uttar Pradesh (09)') ?>"></label></div>
            </section>
            <section class="panel">
                <div class="panel-title">
                    <div><span class="step">02</span>
                        <h2>Items / services</h2>
                    </div><button type="button" class="btn btn-primary" id="addRow">＋ Add item</button>
                </div>
                <div class="table-wrap">
                    <table class="items-table">
                        <thead>
                            <tr>
                                <th>Sr.</th>
                                <th>Description</th>
                                <th>Unit</th>
                                <th>Qty.</th>
                                <th>Rate (₹)</th>
                                <th>Amount (₹)</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody"></tbody>
                    </table>
                </div>
                <p class="hint">Enter the final customer price per item, including GST. Amount = Quantity � Rate; GST is extracted from this amount.</p>
            </section>
            <section class="panel">
                <div class="panel-title">
                    <div><span class="step">03</span>
                        <h2>GST & totals</h2>
                    </div>
                </div>
                <div class="tax-controls"><label class="field">GST rate<select id="gstRate" name="gst_rate">
                            <option value="0">0%</option>
                            <option value="5">5%</option>
                            <option value="12">12%</option>
                            <option value="18" selected>18%</option>
                            <option value="28">28%</option>
                        </select></label><label class="field">Tax calculation<select id="taxMode" name="tax_mode">
                            <option value="exclusive">GST added to item amount (exclusive)</option>
                            <option value="inclusive" selected>GST included in item amount (inclusive)</option>
                        </select></label><label class="field">Supply type<select id="taxType" name="tax_type">
                            <option value="intra">Within state – CGST + SGST</option>
                            <option value="inter">Outside state – IGST</option>
                        </select></label><label class="field">GST rounding<select id="roundingMode"
                            name="rounding_mode">
                            <option value="up">Round each tax component up</option>
                            <option value="nearest">Nearest rupee</option>
                            <option value="paise">Exact paise</option>
                        </select></label></div>
                <div class="totals-layout">
                    <div><label class="field">Notes / remarks<textarea name="notes" rows="3"
                                placeholder="Optional note"><?= h($initial['notes'] ?? '') ?></textarea></label>
                        <p class="rounding-note">Tax rounding is applied separately to CGST and SGST, or once to IGST.
                            Confirm statutory rounding and tax treatment with your accountant.</p>
                    </div>
                    <div class="totals-card">
                        <div class="total-line"><span>Subtotal</span><b id="subtotalView">₹0.00</b></div>
                        <div class="total-line"><span>Taxable value</span><b id="taxableView">₹0.00</b></div>
                        <div class="total-line"><span>CGST <small id="halfRate">(9%)</small></span><b
                                id="cgstView">₹0.00</b></div>
                        <div class="total-line"><span>SGST <small id="halfRate2">(9%)</small></span><b
                                id="sgstView">₹0.00</b></div>
                        <div class="total-line"><span>IGST</span><b id="igstView">₹0.00</b></div>
                        <div class="total-line grand"><span>Grand total</span><b id="grandView">₹0.00</b></div>
                        <div class="total-words" id="wordsView">Zero Rupees Only</div>
                    </div>
                </div>
            </section>
            <div class="form-footer"><span class="muted">Invoice number is allocated securely when saved.</span>
                <div><button type="reset" class="btn btn-light" id="resetBtn">Clear</button><button type="submit"
                        class="btn btn-primary" id="saveBtn"><?= $editId ? 'Update invoice' : 'Save invoice' ?></button></div>
            </div>
            <div id="message" class="message" role="status"></div>
        </form>
    </main>
    <footer class="footer"><?= h($co['business_name']) ?> · Billing & Accounts</footer>
    <script>window.INVOICE_INITIAL = <?= json_encode($initial, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;</script>
    <script src="assets/js/app.js"></script>
</body>

</html>