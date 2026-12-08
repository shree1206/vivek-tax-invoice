<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$co = company($pdo);
$products = $pdo->query("SELECT id,product_name,net_rate,deduction_pct,deduction_amount,calculation_mode,gst_rate,divisor,adjusted_rate,final_rate,product_quantity,total_final_rate FROM products WHERE is_active=1 ORDER BY product_name")->fetchAll();
$rows = $pdo->query("SELECT pp.*,p.product_name FROM product_purchases pp JOIN products p ON p.id=pp.product_id ORDER BY pp.purchase_date DESC,pp.id DESC LIMIT 200")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Product Purchases | <?= h($co['business_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Purchase entries</span></div>
        <nav class="top-actions nav-links"><a class="btn btn-light" href="index.php">New invoice</a><a
                class="btn btn-light" href="products.php">Product master</a><a class="btn btn-light"
                href="customers.php">Customers</a><a class="btn btn-light" href="reports.php">Reports</a><a
                class="btn btn-light" href="settings.php">Settings</a>
            <form method="POST" action="logout.php" style="display:inline">
                <?php if (empty($_SESSION['logout_csrf']))
                    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32)); ?><input
                    type="hidden" name="csrf_token" value="<?= h($_SESSION['logout_csrf']) ?>"><button
                    class="btn btn-light" type="submit">Logout</button></form>
        </nav>
    </header>
    <main class="container">
        <section class="page-heading">
            <div>
                <p class="eyebrow">PURCHASE MANAGEMENT</p>
                <h1>Record product purchase</h1>
                <p class="muted">Choose a saved product, enter quantity and record the total paid to the company.</p>
            </div>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">＋</span>
                    <h2>New purchase entry</h2>
                </div>
            </div>
            <?php if (!$products): ?>
                <p class="message error">No active products found. Add a product in <a href="products.php">Product
                        master</a> first.</p><?php endif; ?>
            <form id="purchaseForm" class="form-grid">
                <label class="field">Purchase date<input type="date" name="purchase_date" value="<?= date('Y-m-d') ?>"
                        required></label>
                <label class="field span-2">Select product (search by typing)<input list="productOptions"
                        id="productSearchSelect" placeholder="Type product name to search..." autocomplete="off"
                        required><datalist id="productOptions"><?php foreach ($products as $p): ?>
                            <option value="<?= h($p['product_name']) ?>" data-id="<?= (int) $p['id'] ?>"></option>
                        <?php endforeach; ?>
                    </datalist><input type="hidden" name="product_id" id="productId"></label>
                <label class="field">Quantity purchased<input type="number" name="quantity" id="quantity" min="0.001"
                        step="0.001" value="1" required></label>
                <label class="field">Net rate (₹)<input id="netRate" readonly></label>
                <label class="field">Calculation mode<input id="calculationMode" readonly></label><label
                    class="field">Deduction / Addition<input id="deductionPct" readonly></label>
                <label class="field">GST rate (%)<input id="gstRate" readonly></label>
                <label class="field">Divisor<input id="divisor" readonly></label>
                <label class="field">Adjusted rate (₹)<input id="adjustedRate" readonly></label>
                <label class="field">Final rate incl. GST (₹)<input id="finalRate" readonly></label>
                <label class="field">Total purchase amount (₹)<input id="totalAmount" readonly></label>
                <label class="field">Amount paid to company (₹)<input type="number" name="amount_paid" id="amountPaid"
                        min="0" step="0.01" value="0" required></label>
                <label class="field">Payment method<select name="payment_method">
                        <option>Cash</option>
                        <option>UPI</option>
                        <option>Bank Transfer</option>
                        <option>Cheque</option>
                        <option>Other</option>
                    </select></label>
                <label class="field">Reference / UTR<input name="reference_no" maxlength="100"></label>
                <label class="field span-2">Notes<input name="notes" maxlength="255"></label>
                <div class="span-2" style="background:#f7f9ff;border:1px solid #e7edff;border-radius:10px;padding:14px">
                    <b>Purchase summary</b>
                    <div class="form-grid" style="margin-top:10px">
                        <div><small class="muted">Total payable</small>
                            <h2 id="payableView">₹ 0.00</h2>
                        </div>
                        <div><small class="muted">Amount paid</small>
                            <h2 id="paidView">₹ 0.00</h2>
                        </div>
                        <div><small class="muted">Balance</small>
                            <h2 id="balanceView">₹ 0.00</h2>
                        </div>
                    </div>
                </div>
                <div><button class="btn btn-primary" type="submit" id="savePurchaseBtn" <?= !$products ? 'disabled' : '' ?>>Save purchase</button></div>
            </form>
            <div id="purchaseMsg" class="message"></div>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">01</span>
                    <h2>Recent purchases</h2>
                </div>
            </div><input class="search-input" id="purchaseSearch" placeholder="Search product or payment reference">
            <div class="table-wrap">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Qty</th>
                            <th>Final rate</th>
                            <th>Total amount</th>
                            <th>Paid</th>
                            <th>Balance</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody id="purchaseRows">
                        <?php foreach ($rows as $r): ?>
                            <tr data-search="<?= h(strtolower($r['product_name'] . ' ' . $r['reference_no'])) ?>">
                                <td><?= h(date('d-m-Y', strtotime($r['purchase_date']))) ?></td>
                                <td><b><?= h($r['product_name']) ?></b></td>
                                <td><?= h($r['quantity']) ?></td>
                                <td>₹ <?= number_format((float) $r['final_rate'], 4, '.', ',') ?></td>
                                <td>₹ <?= money($r['total_amount']) ?></td>
                                <td>₹ <?= money($r['amount_paid']) ?></td>
                                <td>₹ <?= money(max(0, $r['total_amount'] - $r['amount_paid'])) ?></td>
                                <td><a class="text-link" href="product_purchase_view.php?id=<?= (int) $r['id'] ?>">View</a>
                                </td>
                            </tr><?php endforeach; ?>
                        <?php if (!$rows): ?>
                            <tr>
                                <td colspan="8" class="empty">No purchase entries recorded yet.</td>
                            </tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
    <script>
        const productData = <?= json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const money = n => '₹ ' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        let selected = null;
        function calcPurchase() { const qty = Number(document.getElementById('quantity').value) || 0, unitRate = selected ? (selected.calculation_mode === 'addition' ? Number(selected.total_final_rate || selected.final_rate) : Number(selected.final_rate)) : 0, total = Math.round(unitRate * qty * 100) / 100, paid = Number(document.getElementById('amountPaid').value) || 0; document.getElementById('totalAmount').value = total.toFixed(2); document.getElementById('payableView').textContent = money(total); document.getElementById('paidView').textContent = money(paid); document.getElementById('balanceView').textContent = money(total - paid); }
        function clearProduct() { selected = null; document.getElementById('productId').value = '';['netRate', 'calculationMode', 'deductionPct', 'gstRate', 'divisor', 'adjustedRate', 'finalRate'].forEach(id => document.getElementById(id).value = ''); calcPurchase(); }
        document.getElementById('productSearchSelect').addEventListener('change', e => { const p = productData.find(x => x.product_name === e.target.value); if (!p) { clearProduct(); return; } selected = p; document.getElementById('productId').value = p.id; document.getElementById('netRate').value = p.net_rate; document.getElementById('calculationMode').value = p.calculation_mode === 'addition' ? 'Simple addition' : 'Percentage deduction'; document.getElementById('deductionPct').value = p.calculation_mode === 'addition' ? '₹ ' + p.deduction_amount : p.deduction_pct + '%'; document.getElementById('gstRate').value = p.gst_rate; document.getElementById('divisor').value = p.divisor; document.getElementById('adjustedRate').value = Number(p.adjusted_rate).toFixed(4); document.getElementById('finalRate').value = Number(p.final_rate).toFixed(4); calcPurchase(); });
        ['quantity', 'amountPaid'].forEach(id => document.getElementById(id).addEventListener('input', calcPurchase));
        document.getElementById('purchaseSearch').addEventListener('input', e => { const v = e.target.value.toLowerCase(); document.querySelectorAll('#purchaseRows tr[data-search]').forEach(r => r.hidden = !r.dataset.search.includes(v)); });
        document.getElementById('purchaseForm').addEventListener('submit', async e => { e.preventDefault(); if (!selected) { alert('Please select a valid product from the list.'); return; } const btn = document.getElementById('savePurchaseBtn'), m = document.getElementById('purchaseMsg'); btn.disabled = true; try { const d = Object.fromEntries(new FormData(e.target).entries()), r = await fetch('api/save_product_purchase.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) }), j = await r.json(); if (!r.ok || !j.success) throw Error(j.message || 'Unable to save purchase'); m.className = 'message success'; m.textContent = j.message; setTimeout(() => location.reload(), 700); } catch (err) { m.className = 'message error'; m.textContent = err.message; } finally { btn.disabled = false; } });
    </script>
</body>

</html>