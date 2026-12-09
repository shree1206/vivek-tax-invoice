<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';

$co = company($pdo);

// Saved-products filters and pagination.
$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');
$search = trim($_GET['search'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($perPage, [10, 25, 50], true))
    $perPage = 10;

$dateValid = static function (string $value): bool {
    if ($value === '')
        return true;
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};
if (!$dateValid($fromDate))
    $fromDate = '';
if (!$dateValid($toDate))
    $toDate = '';
if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    [$fromDate, $toDate] = [$toDate, $fromDate];
}

$where = [];
$params = [];
if ($fromDate !== '') {
    $where[] = 'product_date >= ?';
    $params[] = $fromDate;
}
if ($toDate !== '') {
    $where[] = 'product_date <= ?';
    $params[] = $toDate;
}
if ($search !== '') {
    $where[] = 'product_name LIKE ?';
    $params[] = '%' . $search . '%';
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM products' . $whereSql);
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$listStmt = $pdo->prepare('SELECT * FROM products' . $whereSql . ' ORDER BY id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset);
$listStmt->execute($params);
$rows = $listStmt->fetchAll();
$firstSerial = $totalRows ? $offset + 1 : 0;
$queryBase = ['from_date' => $fromDate, 'to_date' => $toDate, 'search' => $search, 'per_page' => $perPage];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Product Master | <?= h($co['business_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .product-filter {
            display: grid;
            grid-template-columns: repeat(4, minmax(140px, 1fr));
            gap: 12px;
            align-items: end;
            margin: 8px 0 18px
        }

        .product-filter label {
            display: grid;
            gap: 6px;
            font-size: 13px;
            font-weight: 600
        }

        .product-filter input,
        .product-filter select {
            width: 100%;
            min-width: 0
        }

        .product-actions {
            display: flex;
            gap: 7px;
            white-space: nowrap
        }

        .btn-small {
            padding: 7px 10px;
            font-size: 12px
        }

        .pagination {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 16px
        }

        .pagination-links {
            display: flex;
            gap: 6px;
            align-items: center;
            flex-wrap: wrap
        }

        .pagination-links a,
        .pagination-links span {
            padding: 7px 10px;
            border: 1px solid #dce2ed;
            border-radius: 7px;
            text-decoration: none;
            color: #26334a;
            font-size: 13px
        }

        .pagination-links .current {
            background: #315eea;
            color: #fff;
            border-color: #315eea
        }

        .pagination-links .disabled {
            opacity: .4
        }

        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(13, 24, 45, .55);
            z-index: 1000;
            padding: 20px;
            overflow: auto
        }

        .modal-backdrop.open {
            display: flex;
            align-items: flex-start;
            justify-content: center
        }

        .product-modal {
            background: #fff;
            width: min(760px, 100%);
            margin: 25px auto;
            border-radius: 14px;
            padding: 22px;
            box-shadow: 0 18px 60px rgba(0, 0, 0, .2)
        }

        .modal-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 16px
        }

        .modal-head h2 {
            margin: 0
        }

        .modal-close {
            border: 0;
            background: #eef1f7;
            border-radius: 8px;
            padding: 8px 12px;
            cursor: pointer
        }

        .product-detail-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 13px
        }

        .product-detail {
            padding: 11px;
            background: #f7f9fc;
            border-radius: 8px
        }

        .product-detail small {
            display: block;
            color: #68758a;
            margin-bottom: 4px
        }

        .modal-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px
        }

        .modal-form-grid .field {
            display: grid;
            gap: 6px
        }

        @media(max-width:760px) {
            .product-filter {
                grid-template-columns: repeat(2, minmax(0, 1fr))
            }

            .table-wrap {
                overflow-x: auto
            }

            .product-detail-grid,
            .modal-form-grid {
                grid-template-columns: 1fr
            }
        }

        @media(max-width:420px) {
            .product-filter {
                grid-template-columns: 1fr
            }
        }

        .field[hidden] {
            display: none !important;
        }
    </style>
</head>

<body>
    <header class="topbar">
        <a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Product master & purchase costing</span></div>
        <nav class="top-actions nav-links">
            <a class="btn btn-light" href="index.php">New invoice</a>
            <a class="btn btn-light" href="product_purchases.php">Product purchases</a>
            <a class="btn btn-light" href="customers.php">Customers</a>
            <a class="btn btn-light" href="reports.php">Reports</a>
            <a class="btn btn-light" href="settings.php">Settings</a>
            <form method="POST" action="logout.php" style="display:inline">
                <?php if (empty($_SESSION['logout_csrf']))
                    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32)); ?>
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['logout_csrf']) ?>">
                <button class="btn btn-light" type="submit">Logout</button>
            </form>
        </nav>
    </header>
    <main class="container">
        <section class="page-heading">
            <div>
                <p class="eyebrow">INVENTORY COSTING</p>
                <h1>Product master</h1>
                <p class="muted">Save each product's net rate, deduction percentage and GST rate. The calculated final
                    rate is retained with the product.</p>
            </div>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">＋</span>
                    <h2>Add product details</h2>
                </div>
            </div>
            <form id="productForm" class="form-grid">
                <label class="field">Product date<input type="date" name="product_date" value="<?= date('Y-m-d') ?>"
                        required></label>
                <label class="field span-2">Product name<input name="product_name" maxlength="180"
                        placeholder="Enter product name" required></label>
                <label class="field">Net rate (₹)<input id="netRate" name="net_rate" type="number" min="0.0001"
                        step="0.0001" placeholder="103.7285" required></label>
                <label class="field span-2" style="display:flex;align-items:center;gap:10px"><input type="checkbox"
                        id="additionMode" name="addition_mode" value="1" style="width:auto"> For Tank Only</label>
                <label class="field" id="productQuantityField" hidden>Liter<input id="productQuantity"
                        name="product_quantity" type="number" min="0.001" step="0.001" value="1"><small>Final rate
                        including GST will be multiplied by the entered liters.</small></label>
                <label class="field"><span id="deductionLabel">Deduction rate (%)</span><input id="deductionPct"
                        name="deduction_pct" type="number" min="0" max="99.999" step="0.001" value="3.5" required><small
                        id="deductionHelp">Example: 3.5 means divisor 0.965</small></label>
                <label class="field">GST rate (%)<select id="gstRate" name="gst_rate">
                        <option value="0">0%</option>
                        <option value="5">5%</option>
                        <option value="12">12%</option>
                        <option value="18" selected>18%</option>
                        <option value="28">28%</option>
                    </select></label>
                <div class="span-2" style="background:#f7f9ff;border:1px solid #e7edff;border-radius:10px;padding:15px">
                    <div class="form-grid">
                        <div><small class="muted" id="divisorLabel">Divisor</small>
                            <h2 id="divisorView">0.96500000</h2>
                        </div>
                        <div><small class="muted">Adjusted rate</small>
                            <h2 id="adjustedView">₹ 0.00</h2>
                        </div>
                        <div><small class="muted">Final rate including GST (per unit)</small>
                            <h2 id="finalView" style="color:#315eea">₹ 0.00</h2>
                        </div>
                        <div id="totalFinalWrap" hidden><small class="muted">Total final rate including GST</small>
                            <h2 id="totalFinalView" style="color:#16804a">₹ 0.00</h2>
                        </div>
                    </div>
                    <p class="hint">Default: Net rate ÷ ((100 − deduction %) ÷ 100), then GST. When simple addition is
                        enabled: (Net rate + additional amount) × (1 + GST%). Rates are truncated to 4 decimal places.
                    </p>
                </div>
                <div><button class="btn btn-primary" type="submit" id="saveProductBtn">Save product</button></div>
            </form>
            <div id="productMsg" class="message"></div>
        </section>

        <section class="panel">
            <div class="panel-title">
                <div><span class="step">01</span>
                    <h2>Saved products</h2>
                </div>
            </div>
            <form method="GET" class="product-filter">
                <label>From date<input type="date" name="from_date" value="<?= h($fromDate) ?>"></label>
                <label>To date<input type="date" name="to_date" value="<?= h($toDate) ?>"></label>
                <label>Search product<input type="search" name="search" value="<?= h($search) ?>"
                        placeholder="Product name"></label>
                <label>Rows per page<select name="per_page">
                        <option value="10" <?= $perPage === 10 ? 'selected' : '' ?>>10</option>
                        <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25</option>
                        <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50</option>
                    </select></label>
                <div style="display:flex;gap:8px;grid-column:1/-1"><button class="btn btn-primary" type="submit">Apply
                        filters</button><a class="btn btn-light" href="products.php">Reset</a></div>
            </form>
            <div class="muted" style="margin-bottom:10px">Showing
                <?= $totalRows ? $offset + 1 : 0 ?>–<?= min($offset + $perPage, $totalRows) ?> of <?= $totalRows ?>
                products
            </div>
            <div class="table-wrap">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Sr. No.</th>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Net rate</th>W
                            <th>IF</th>
                            <th>Divisor</th>
                            <th>GST</th>
                            <th>Rate</th>
                            <th>Liter</th>
                            <th>Total final rate</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="productRows">
                        <?php foreach ($rows as $i => $p): ?>
                            <tr>
                                <td><?= $offset + $i + 1 ?></td>
                                <td><?= h(date('d-m-Y', strtotime($p['product_date']))) ?></td>
                                <td><b><?= h($p['product_name']) ?></b></td>
                                <td>₹ <?= h($p['net_rate']) ?></td>
                                <td><?= ($p['calculation_mode'] ?? 'deduction') === 'addition' ? '₹ ' . h($p['deduction_amount'] ?? '0.0000') : h($p['deduction_pct']) . '%' ?>
                                </td>
                                <td><?= number_format((float) $p['divisor'], 3, '.', '') ?></td>
                                <td><?= h($p['gst_rate']) ?>%</td>
                                <td><b>₹ <?= number_format((float) $p['final_rate'], 4, '.', ',') ?></b></td>
                                <td><?= ($p['calculation_mode'] ?? 'deduction') === 'addition' ? h($p['product_quantity'] ?? '1.000') : '—' ?>
                                </td>
                                <td><b><?= ($p['calculation_mode'] ?? 'deduction') === 'addition' ? '₹ ' . number_format((float) ($p['total_final_rate'] ?? $p['final_rate']), 4, '.', ',') : '₹ ' . number_format((float) $p['final_rate'], 4, '.', ',') ?></b>
                                </td>
                                <td>
                                    <div class="product-actions">
                                        <button type="button" class="btn btn-light btn-small view-product"
                                            data-product="<?= h(json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>">View</button>
                                        <button type="button" class="btn btn-primary btn-small edit-product"
                                            data-product="<?= h(json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>">Edit</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$rows): ?>
                            <tr>
                                <td colspan="12" class="empty">No products found for the selected filters.</td>
                            </tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
                <div class="pagination"><span class="muted">Page <?= $page ?> of <?= $totalPages ?></span>
                    <div class="pagination-links">
                        <?php
                        $pageUrl = static function (int $target) use ($queryBase): string {
                            return 'products.php?' . http_build_query($queryBase + ['page' => $target]);
                        };
                        ?>
                        <?php if ($page > 1): ?><a href="<?= h($pageUrl(1)) ?>">First</a><a
                                href="<?= h($pageUrl($page - 1)) ?>">Previous</a><?php else: ?><span
                                class="disabled">First</span><span class="disabled">Previous</span><?php endif; ?>
                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        for ($pno = $startPage; $pno <= $endPage; $pno++):
                        ?>
                            <?php if ($pno === $page): ?><span class="current"><?= $pno ?></span><?php else: ?><a
                                    href="<?= h($pageUrl($pno)) ?>"><?= $pno ?></a><?php endif; ?>
                        <?php endfor; ?>
                        <?php if ($page < $totalPages): ?><a href="<?= h($pageUrl($page + 1)) ?>">Next</a><a
                                href="<?= h($pageUrl($totalPages)) ?>">Last</a><?php else: ?><span
                                class="disabled">Next</span><span class="disabled">Last</span><?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <div class="modal-backdrop" id="viewModal" role="dialog" aria-modal="true" aria-labelledby="viewTitle">
        <div class="product-modal">
            <div class="modal-head">
                <h2 id="viewTitle">Product details</h2><button type="button" class="modal-close"
                    data-close="viewModal">Close</button>
            </div>
            <div class="product-detail-grid" id="viewDetails"></div>
        </div>
    </div>
    <div class="modal-backdrop" id="editModal" role="dialog" aria-modal="true" aria-labelledby="editTitle">
        <div class="product-modal">
            <div class="modal-head">
                <h2 id="editTitle">Edit product</h2><button type="button" class="modal-close"
                    data-close="editModal">Close</button>
            </div>
            <form id="editProductForm">
                <input type="hidden" name="product_id" id="editProductId">
                <div class="modal-form-grid">
                    <label class="field">Product date<input type="date" name="product_date" id="editDate"
                            required></label>
                    <label class="field">Product name<input name="product_name" id="editName" maxlength="180"
                            required></label>
                    <label class="field">Net rate (₹)<input type="number" name="net_rate" id="editNet" min="0.0001"
                            step="0.0001" required></label>
                    <label class="field" style="display:flex;align-items:center;gap:8px"><input type="checkbox"
                            name="addition_mode" id="editAddition" value="1" style="width:auto"> For Tank Only</label>
                    <label class="field"><span id="editDeductionLabel">Deduction rate (%)</span><input type="number"
                            name="deduction_pct" id="editDeduction" min="0" step="0.001" required></label>
                    <label class="field" id="editQuantityField" hidden>Liter<input type="number" name="product_quantity"
                            id="editQuantity" min="0.001" step="0.001" value="1"><small>Final rate including GST will be
                            multiplied by the entered liters.</small></label>
                    <label class="field">GST rate (%)<select name="gst_rate" id="editGst">
                            <option value="0">0%</option>
                            <option value="5.00">5%</option>
                            <option value="12.00">12%</option>
                            <option value="18.00">18%</option>
                            <option value="28.00">28%</option>
                        </select></label>
                </div>
                <div id="editProductMsg" class="message"></div>
                <div style="display:flex;gap:8px;margin-top:15px"><button class="btn btn-primary" type="submit"
                        id="updateProductBtn">Update product</button><button class="btn btn-light" type="button"
                        data-close="editModal">Cancel</button></div>
            </form>
        </div>
    </div>

    <script>
        const money4 = n => '₹ ' + Number(n || 0).toLocaleString('en-IN', {
            minimumFractionDigits: 4,
            maximumFractionDigits: 4
        });
        const truncate4 = n => Math.floor((n + 1e-10) * 10000) / 10000;

        function updateMode() {
            const add = document.getElementById('additionMode').checked;
            document.getElementById('deductionLabel').textContent = add ? 'Additional amount (₹)' : 'Deduction rate (%)';
            document.getElementById('deductionHelp').textContent = add ? 'Enter amount to add, e.g. 0.95' :
                'Example: 3.5 means divisor 0.965';
            document.getElementById('deductionPct').max = add ? '999999999' : '99.999';
            document.getElementById('deductionPct').step = add ? '0.0001' : '0.001';
            document.getElementById('divisorLabel').textContent = add ? 'Addition' : 'Divisor';
        }

        function updateQuantityField() {
            const checked = document.getElementById('additionMode').checked;
            document.getElementById('productQuantityField').hidden = !checked;
            document.getElementById('totalFinalWrap').hidden = !checked;
            document.getElementById('productQuantity').required = checked;
            if (!checked) document.getElementById('productQuantity').value = '1';
        }

        function calculateProduct() {
            const net = Number(document.getElementById('netRate').value) || 0,
                d = Number(document.getElementById('deductionPct').value) || 0,
                g = Number(document.getElementById('gstRate').value) || 0,
                add = document.getElementById('additionMode').checked;
            const divisor = add ? 1 : (100 - d) / 100;
            const adjusted = add ? truncate4(net + d) : (divisor > 0 ? truncate4(net / divisor) : 0);
            const final = truncate4(adjusted * (1 + g / 100));
            document.getElementById('divisorView').textContent = add ? money4(d) : divisor.toFixed(8);
            document.getElementById('adjustedView').textContent = money4(adjusted);
            document.getElementById('finalView').textContent = money4(final);
            const qty = add ? (Number(document.getElementById('productQuantity').value) || 1) : 1;
            document.getElementById('totalFinalView').textContent = money4(truncate4(final * qty));
        }
        ['netRate', 'deductionPct', 'gstRate', 'productQuantity'].forEach(id => document.getElementById(id)
            .addEventListener('input', calculateProduct));
        document.getElementById('additionMode').addEventListener('change', () => {
            updateMode();
            updateQuantityField();
            calculateProduct();
        });
        updateMode();
        updateQuantityField();
        calculateProduct();
        document.getElementById('productForm').addEventListener('submit', async e => {
            e.preventDefault();
            const btn = document.getElementById('saveProductBtn'),
                m = document.getElementById('productMsg');
            btn.disabled = true;
            try {
                const r = await fetch('api/save_product.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(Object.fromEntries(new FormData(e.target).entries()))
                });
                const j = await r.json();
                if (!r.ok || !j.success) throw Error(j.message || 'Unable to save product');
                m.className = 'message success';
                m.textContent = j.message;
                setTimeout(() => location.reload(), 600);
            } catch (err) {
                m.className = 'message error';
                m.textContent = err.message;
            } finally {
                btn.disabled = false;
            }
        });
        const labels = {
            product_date: 'Product date',
            product_name: 'Product name',
            net_rate: 'Net rate',
            calculation_mode: 'Calculation',
            deduction_pct: 'Deduction rate',
            deduction_amount: 'Additional amount',
            divisor: 'Divisor / addition',
            gst_rate: 'GST rate',
            adjusted_rate: 'Adjusted rate',
            final_rate: 'Final rate',
            product_quantity: 'Liter',
            total_final_rate: 'Total final rate',
            created_at: 'Created at',
            updated_at: 'Last updated'
        };

        function productFromButton(button) {
            return JSON.parse(button.dataset.product);
        }

        function showModal(id) {
            document.getElementById(id).classList.add('open');
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('open');
        }
        document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => closeModal(b.dataset
            .close)));
        document.querySelectorAll('.modal-backdrop').forEach(m => m.addEventListener('click', e => {
            if (e.target === m) closeModal(m.id);
        }));
        document.querySelectorAll('.view-product').forEach(b => b.addEventListener('click', () => {
            const p = productFromButton(b),
                wrap = document.getElementById('viewDetails');
            wrap.replaceChildren();
            Object.entries(labels).forEach(([key, label]) => {
                if ((key === 'product_quantity' || key === 'total_final_rate') && (p.calculation_mode ||
                        'deduction') !== 'addition') return;
                if (p[key] === undefined || p[key] === null || p[key] === '') return;
                const box = document.createElement('div');
                box.className = 'product-detail';
                const small = document.createElement('small');
                small.textContent = label;
                const value = document.createElement('strong');
                value.textContent = key === 'gst_rate' ? p[key] + '%' : (['net_rate',
                    'deduction_amount', 'adjusted_rate', 'final_rate', 'total_final_rate'
                ].includes(key) ? money4(p[key]) : p[key]);
                box.append(small, value);
                wrap.append(box);
            });
            showModal('viewModal');
        }));

        function setEditMode() {
            const add = document.getElementById('editAddition').checked;
            document.getElementById('editDeductionLabel').textContent = add ? 'Additional amount (₹)' :
                'Deduction rate (%)';
            document.getElementById('editDeduction').max = add ? '999999999' : '99.999';
            document.getElementById('editDeduction').step = add ? '0.0001' : '0.001';
        }

        function setEditQuantityField() {
            const checked = document.getElementById('editAddition').checked;
            document.getElementById('editQuantityField').hidden = !checked;
            document.getElementById('editQuantity').required = checked;
            if (!checked) document.getElementById('editQuantity').value = '1';
        }
        document.getElementById('editAddition').addEventListener('change', () => {
            setEditMode();
            setEditQuantityField();
        });
        document.querySelectorAll('.edit-product').forEach(b => b.addEventListener('click', () => {
            const p = productFromButton(b);
            document.getElementById('editProductId').value = p.id;
            document.getElementById('editDate').value = p.product_date;
            document.getElementById('editName').value = p.product_name;
            document.getElementById('editNet').value = p.net_rate;
            document.getElementById('editAddition').checked = (p.calculation_mode || 'deduction') ===
                'addition';
            document.getElementById('editDeduction').value = document.getElementById('editAddition').checked ? (
                p.deduction_amount || 0) : p.deduction_pct;
            document.getElementById('editQuantity').value = p.product_quantity || 1;
            document.getElementById('editGst').value = p.gst_rate;
            document.getElementById('editProductMsg').textContent = '';
            document.getElementById('editProductMsg').className = 'message';
            setEditMode();
            setEditQuantityField();
            showModal('editModal');
        }));
        document.getElementById('editProductForm').addEventListener('submit', async e => {
            e.preventDefault();
            const btn = document.getElementById('updateProductBtn'),
                m = document.getElementById('editProductMsg'),
                data = Object.fromEntries(new FormData(e.target).entries());
            if (!document.getElementById('editAddition').checked) data.product_quantity = '1';
            btn.disabled = true;
            try {
                const r = await fetch('api/update_product.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(data)
                });
                const j = await r.json();
                if (!r.ok || !j.success) throw Error(j.message || 'Unable to update product');
                m.className = 'message success';
                m.textContent = j.message;
                setTimeout(() => location.reload(), 500);
            } catch (err) {
                m.className = 'message error';
                m.textContent = err.message;
            } finally {
                btn.disabled = false;
            }
        });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') document.querySelectorAll('.modal-backdrop.open').forEach(m => closeModal(m
                .id));
        });
    </script>
</body>

</html>