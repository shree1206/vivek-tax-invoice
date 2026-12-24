<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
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
    $q = $pdo->prepare("
    SELECT
        ii.id AS invoice_item_id,
        ii.description,
        ii.unit,
        ii.qty,
        ii.rate,
        ii.item_type,

        COALESCE((
            SELECT isa.product_id
            FROM invoice_stock_allocations isa
            WHERE isa.invoice_item_id = ii.id
            ORDER BY isa.id DESC
            LIMIT 1
        ), 0) AS product_id,

        COALESCE((
            SELECT isa.purchase_id
            FROM invoice_stock_allocations isa
            WHERE isa.invoice_item_id = ii.id
            ORDER BY isa.id DESC
            LIMIT 1
        ), 0) AS selected_purchase_id

    FROM invoice_items ii

    WHERE ii.invoice_id = ?

    ORDER BY ii.id ASC
");

    $q->execute([$editId]);

    $initial['items'] = $q->fetchAll(PDO::FETCH_ASSOC);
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
                href="invoices.php" class="btn btn-light">Invoices</a>
                <a class="btn btn-light" href="quotations.php">Quotations</a><a
                href="stock-inventory.php" class="btn btn-light">Stock Inventory</a><a href="product_purchases.php" class="btn btn-light">Product Purchases</a><a href="reports.php"
                class="btn btn-light">Reports</a><a href="customers.php" class="btn btn-light">Customers</a><a
                href="settings.php" class="btn btn-light">Settings</a>
            <a href="profit_loss/index.php" class="btn btn-light">
                Profit & Loss
            </a>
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
        </nav>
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
                            value="<?= h($initial['customer_phone'] ?? '') ?>"></label><label class="field">Customer
                        GSTIN
                        <input name="customer_gstin" maxlength="15"
                            value="<?= h($initial['customer_gstin'] ?? '') ?>"></label><label class="field">Invoice date
                        <input type="date" name="invoice_date" required
                            value="<?= h($initial['invoice_date'] ?? date('Y-m-d')) ?>"></label><label
                        class="field">Bill
                        number <input value="<?= h($initial['bill_no'] ?? 'Generated automatically on save') ?>"
                            readonly></label><label class="field span-2">Customer address <input name="customer_address"
                            value="<?= h($initial['customer_address'] ?? '') ?>"
                            placeholder="Customer address"></label><label class="field">Place of supply <input
                            name="place_of_supply"
                            value="<?= h($initial['place_of_supply'] ?? 'Uttar Pradesh') ?>"></label></div>
            </section>
            <section class="panel">
                <div class="panel-title">
                    <div><span class="step">02</span>
                        <h2>Items / services</h2>
                    </div><button type="button" class="btn btn-primary" id="addRow">ï¼‹ Add item</button>
                </div>
                <div class="table-wrap">
                    <table class="items-table">
                        <thead>
                            <tr>
                                <th>Sr.</th>
                                <th>Description</th>
                                <th>Unit</th>
                                <th>Qty.</th>
                                <th>Rate (â‚¹)</th>
                                <th>Amount (â‚¹)</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody"></tbody>
                    </table>
                </div>
                <p class="hint">Enter the final invoice amount below. Subtotal and unit rates are calculated from it.
                </p>
            </section>
            <section class="panel">
                <div class="panel-title">
                    <div><span class="step">03</span>
                        <h2>GST & totals</h2>
                    </div>
                </div>
                <div class="tax-controls"><label class="field">GST rate<select id="gstRate" name="gst_rate">
                            <option value="0">0%</option>
                            <option value="5.00">5%</option>
                            <option value="12.00">12%</option>
                            <option value="18.00" selected>18%</option>
                            <option value="28.00">28%</option>
                        </select></label><input type="hidden" id="taxMode" name="tax_mode" value="exclusive"><label
                        class="field">Supply type<select id="taxType" name="tax_type">
                            <option value="intra">Within state â€“ CGST + SGST</option>
                            <option value="inter">Outside state â€“ IGST</option>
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
                        <div class="total-line"><span>Subtotal</span><b id="subtotalView">â‚¹0.00</b></div>
                        <div class="total-line"><span>Taxable value</span><b id="taxableView">â‚¹0.00</b></div>
                        <div class="total-line"><span>CGST <small id="halfRate">(9%)</small></span><b
                                id="cgstView">â‚¹0.00</b></div>
                        <div class="total-line"><span>SGST <small id="halfRate2">(9%)</small></span><b
                                id="sgstView">â‚¹0.00</b></div>
                        <div class="total-line"><span>IGST</span><b id="igstView">â‚¹0.00</b></div>
                        <label class="total-line grand"><span>Grand total (Rs.)</span><input style="width: 100%;
        border: 1px solid #dfe4ed;
        border-radius: 8px;
        padding: 12px 4px;

        color: var(--ink);
        outline: none;
        background: #fff;" id="grandInput" type="number" min="0" step="0.01" placeholder="Enter final amount" required
                                value="<?= h($initial['grand_total'] ?? '') ?>"></label>
                        <div class="total-words" id="wordsView">Zero Rupees Only</div>
                    </div>
                </div>
            </section>
            <div class="form-footer"><span class="muted">Invoice number is allocated securely when saved.</span>
                <div><button type="reset" class="btn btn-light" id="resetBtn">Clear</button><button type="submit"
                        class="btn btn-primary" id="saveBtn"><?= $editId ? 'Update invoice' : 'Save invoice' ?></button>
                </div>
            </div>
            <div id="message" class="message" role="status"></div>
        </form>
    </main>
    <footer class="footer"><?= h($co['business_name']) ?> Â· Billing & Accounts</footer>
    <script>
        window.INVOICE_INITIAL = <?= json_encode($initial, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    </script>
    <script src="assets/js/app.js"></script>
</body>

</html>