<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';

$co = company($pdo);

$activeProductCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM products WHERE is_active=1"
)->fetchColumn();

$rows = $pdo->query("
    SELECT pp.*, p.product_name
    FROM product_purchases pp
    JOIN products p ON p.id=pp.product_id
    ORDER BY pp.purchase_date DESC, pp.id DESC
    LIMIT 200
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Product Purchases | <?= h($co['business_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .product-search-wrap {
            position: relative;
        }

        .product-suggestions {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            z-index: 1000;
            background: #fff;
            border: 1px solid #dce2ed;
            border-radius: 9px;
            margin-top: 4px;
            max-height: 280px;
            overflow-y: auto;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .10);
            display: none;
        }

        .product-suggestion {
            padding: 11px 13px;
            cursor: pointer;
            border-bottom: 1px solid #edf0f5;
        }

        .product-suggestion:last-child {
            border-bottom: none;
        }

        .product-suggestion:hover,
        .product-suggestion.active {
            background: #f2f5ff;
        }

        .product-suggestion strong {
            display: block;
            color: #202b42;
        }

        .product-suggestion small {
            display: block;
            margin-top: 4px;
            color: #788399;
        }

        .product-search-status {
            padding: 12px;
            color: #788399;
            font-size: 13px;
        }
    </style>
</head>

<body>

    <header class="topbar">
        <a class="brand-mark" href="index.php">VE</a>

        <div>
            <strong><?= h($co['business_name']) ?></strong>
            <span>Purchase entries</span>
        </div>

        <nav class="top-actions nav-links">
            <a class="btn btn-light" href="index.php">New invoice</a>
            <a class="btn btn-light" href="products.php">Product master</a>
            <a class="btn btn-light" href="customers.php">Customers</a>
            <a class="btn btn-light" href="reports.php">Reports</a>
            <a class="btn btn-light" href="settings.php">Settings</a>

            <form method="POST" action="logout.php" style="display:inline">
                <?php
                if (empty($_SESSION['logout_csrf'])) {
                    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
                }
                ?>
                <input type="hidden" name="csrf_token"
                    value="<?= h($_SESSION['logout_csrf']) ?>">
                <button class="btn btn-light" type="submit">Logout</button>
            </form>
        </nav>
    </header>

    <main class="container">

        <section class="page-heading">
            <div>
                <p class="eyebrow">PURCHASE MANAGEMENT</p>
                <h1>Record product purchase</h1>
                <p class="muted">
                    Choose a saved product, enter quantity and record the total paid to the company.
                </p>
            </div>
        </section>

        <section class="panel">

            <div class="panel-title">
                <div>
                    <span class="step">＋</span>
                    <h2>New purchase entry</h2>
                </div>
            </div>

            <?php if (!$activeProductCount): ?>
                <p class="message error">
                    No active products found. Add a product in
                    <a href="products.php">Product master</a> first.
                </p>
            <?php endif; ?>

            <form id="purchaseForm" class="form-grid">

                <label class="field">
                    Purchase date
                    <input type="date" name="purchase_date"
                        value="<?= date('Y-m-d') ?>" required>
                </label>

                <label class="field span-2">
                    Select product (search by typing)

                    <div class="product-search-wrap">
                        <input
                            type="text"
                            id="productSearchSelect"
                            placeholder="Type product name to search..."
                            autocomplete="off"
                            required>

                        <div id="productSuggestions"
                            class="product-suggestions"></div>
                    </div>

                    <input type="hidden" name="product_id" id="productId">
                </label>

                <label class="field">
                    Quantity purchased
                    <input type="number" name="quantity" id="quantity"
                        min="0.001" step="0.001" value="1" required>
                </label>

                <label class="field">
                    Net rate (₹)
                    <input id="netRate" readonly>
                </label>

                <label class="field">
                    Calculation mode
                    <input id="calculationMode" readonly>
                </label>

                <label class="field">
                    Deduction / Addition
                    <input id="deductionPct" readonly>
                </label>

                <label class="field">
                    GST rate (%)
                    <input id="gstRate" readonly>
                </label>

                <label class="field">
                    Divisor
                    <input id="divisor" readonly>
                </label>

                <label class="field">
                    Adjusted rate (₹)
                    <input id="adjustedRate" readonly>
                </label>

                <label class="field">
                    Final rate incl. GST (₹)
                    <input id="finalRate" readonly>
                </label>

                <label class="field">
                    Total purchase amount (₹)
                    <input id="totalAmount" readonly>
                </label>

                <label class="field">
                    Amount paid to company (₹)
                    <input type="number" name="amount_paid" id="amountPaid"
                        min="0" step="0.01" value="0" required>
                </label>

                <label class="field">
                    Payment method
                    <select name="payment_method">
                        <option>Cash</option>
                        <option>UPI</option>
                        <option>Bank Transfer</option>
                        <option>Cheque</option>
                        <option>Other</option>
                    </select>
                </label>

                <label class="field">
                    Reference / UTR
                    <input name="reference_no" maxlength="100">
                </label>

                <label class="field span-2">
                    Notes
                    <input name="notes" maxlength="255">
                </label>

                <div class="span-2"
                    style="background:#f7f9ff;border:1px solid #e7edff;border-radius:10px;padding:14px">

                    <b>Purchase summary</b>

                    <div class="form-grid" style="margin-top:10px">

                        <div>
                            <small class="muted">Total payable</small>
                            <h2 id="payableView">₹ 0.00</h2>
                        </div>

                        <div>
                            <small class="muted">Amount paid</small>
                            <h2 id="paidView">₹ 0.00</h2>
                        </div>

                        <div>
                            <small class="muted">Balance</small>
                            <h2 id="balanceView">₹ 0.00</h2>
                        </div>

                    </div>
                </div>

                <div>
                    <button class="btn btn-primary" type="submit"
                        id="savePurchaseBtn"
                        <?= !$activeProductCount ? 'disabled' : '' ?>>
                        Save purchase
                    </button>
                </div>

            </form>

            <div id="purchaseMsg" class="message"></div>

        </section>

        <section class="panel">

            <div class="panel-title">
                <div>
                    <span class="step">01</span>
                    <h2>Recent purchases</h2>
                </div>
            </div>

            <input class="search-input" id="purchaseSearch"
                placeholder="Search product or payment reference">

            <div class="table-wrap">

                <table class="history-table">

                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Qty</th>
                            <th>Final rate</th>
                            <th>Total amount</th>
                            <th>Details</th>
                        </tr>
                    </thead>

                    <tbody id="purchaseRows">

                        <?php foreach ($rows as $r): ?>

                            <tr data-search="<?= h(strtolower(
                                                    $r['product_name'] . ' ' . $r['reference_no']
                                                )) ?>">

                                <td>
                                    <?= h(date('d-m-Y', strtotime($r['purchase_date']))) ?>
                                </td>

                                <td>
                                    <b><?= h($r['product_name']) ?></b>
                                </td>

                                <td><?= h($r['quantity']) ?></td>

                                <td>
                                    ₹ <?= number_format(
                                            (float) $r['final_rate'],
                                            4,
                                            '.',
                                            ','
                                        ) ?>
                                </td>

                                <td>
                                    ₹ <?= money($r['total_amount']) ?>
                                </td>

                                <td>
                                    <a class="text-link"
                                        href="product_purchase_view.php?id=<?= (int) $r['id'] ?>">
                                        View
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$rows): ?>
                            <tr>
                                <td colspan="8" class="empty">
                                    No purchase entries recorded yet.
                                </td>
                            </tr>
                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

    <script>
        const API_URL = 'api/search_products.php';

        const money = n =>
            '₹ ' + Number(n || 0).toLocaleString('en-IN', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });

        let selected = null;
        let searchTimer = null;
        let searchController = null;
        let activeSuggestion = -1;
        let currentSuggestions = [];

        const searchInput = document.getElementById('productSearchSelect');
        const suggestionsBox = document.getElementById('productSuggestions');
        const productIdInput = document.getElementById('productId');


        // Clear product details
        function clearProduct() {

            selected = null;
            productIdInput.value = '';

            [
                'netRate',
                'calculationMode',
                'deductionPct',
                'gstRate',
                'divisor',
                'adjustedRate',
                'finalRate'
            ].forEach(id => {
                document.getElementById(id).value = '';
            });

            calcPurchase();
        }


        // Calculate purchase total
        function calcPurchase() {

            const qty = Number(
                document.getElementById('quantity').value
            ) || 0;

            const unitRate = selected ?
                (
                    selected.calculation_mode === 'addition' ?
                    Number(selected.total_final_rate || selected.final_rate) :
                    Number(selected.final_rate)
                ) :
                0;

            const total = Math.round(unitRate * qty * 100) / 100;

            const paid = Number(
                document.getElementById('amountPaid').value
            ) || 0;

            document.getElementById('totalAmount').value =
                total.toFixed(2);

            document.getElementById('payableView').textContent =
                money(total);

            document.getElementById('paidView').textContent =
                money(paid);

            document.getElementById('balanceView').textContent =
                money(total - paid);
        }


        // Hide suggestions
        function hideSuggestions() {
            suggestionsBox.style.display = 'none';
            activeSuggestion = -1;
        }


        // Render API search results
        function renderSuggestions(products) {

            currentSuggestions = products;
            activeSuggestion = -1;

            suggestionsBox.innerHTML = '';

            if (!products.length) {
                suggestionsBox.innerHTML =
                    '<div class="product-search-status">No matching products found.</div>';

                suggestionsBox.style.display = 'block';
                return;
            }

            products.forEach((p, index) => {

                const item = document.createElement('div');

                item.className = 'product-suggestion';

                const title = document.createElement('strong');
                title.textContent = p.product_name;

                const details = document.createElement('small');

                details.textContent =
                    'Date: ' + p.product_date +
                    ' | Product ID: #' + p.id;

                item.appendChild(title);
                item.appendChild(details);

                // Use exact product ID, not product name
                item.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    selectProduct(p.id);
                });

                item.addEventListener('mouseenter', function() {
                    setActiveSuggestion(index);
                });

                suggestionsBox.appendChild(item);

            });

            suggestionsBox.style.display = 'block';
        }


        // Highlight keyboard selection
        function setActiveSuggestion(index) {

            const items = suggestionsBox.querySelectorAll(
                '.product-suggestion'
            );

            items.forEach(item => item.classList.remove('active'));

            if (index >= 0 && index < items.length) {

                activeSuggestion = index;

                items[index].classList.add('active');

                items[index].scrollIntoView({
                    block: 'nearest'
                });
            }
        }


        // Live product search API
        async function searchProducts(query) {

            if (searchController) {
                searchController.abort();
            }

            searchController = new AbortController();

            suggestionsBox.innerHTML =
                '<div class="product-search-status">Searching latest products...</div>';

            suggestionsBox.style.display = 'block';

            try {

                const response = await fetch(
                    API_URL + '?q=' + encodeURIComponent(query), {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json'
                        },
                        signal: searchController.signal,
                        cache: 'no-store'
                    }
                );

                const result = await response.json();

                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Product search failed.');
                }

                renderSuggestions(result.products || []);

            } catch (error) {

                if (error.name === 'AbortError') {
                    return;
                }

                suggestionsBox.innerHTML =
                    '<div class="product-search-status">' +
                    error.message +
                    '</div>';

                suggestionsBox.style.display = 'block';
            }
        }


        // Search while typing
        searchInput.addEventListener('input', function() {

            const query = this.value.trim();

            // Previously selected product must be cleared
            // whenever the user changes the search text.
            clearProduct();

            productIdInput.value = '';

            clearTimeout(searchTimer);

            if (searchController) {
                searchController.abort();
            }

            currentSuggestions = [];

            if (!query) {
                hideSuggestions();
                return;
            }

            searchTimer = setTimeout(function() {
                searchProducts(query);
            }, 250);

        });


        // Fetch exact selected product by ID
        async function selectProduct(id) {

            hideSuggestions();

            suggestionsBox.innerHTML = '';

            try {

                searchInput.disabled = true;

                searchInput.value = 'Loading product...';

                clearProduct();

                const response = await fetch(
                    API_URL + '?id=' + encodeURIComponent(id), {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json'
                        },
                        cache: 'no-store'
                    }
                );

                const result = await response.json();

                if (!response.ok || !result.success || !result.product) {
                    throw new Error(result.message || 'Unable to fetch selected product.');
                }

                const p = result.product;

                // Confirm that the returned record is the requested record.
                if (Number(p.id) !== Number(id)) {
                    throw new Error('Selected product does not match.');
                }

                selected = p;

                productIdInput.value = p.id;

                // Display exact selected product
                searchInput.value =
                    p.product_name +
                    ' (ID: #' + p.id + ' | ' + p.product_date + ')';

                document.getElementById('netRate').value =
                    p.net_rate;

                document.getElementById('calculationMode').value =
                    p.calculation_mode === 'addition' ?
                    'Simple addition' :
                    'Percentage deduction';

                document.getElementById('deductionPct').value =
                    p.calculation_mode === 'addition' ?
                    '₹ ' + p.deduction_amount :
                    p.deduction_pct + '%';

                document.getElementById('gstRate').value =
                    p.gst_rate;

                document.getElementById('divisor').value =
                    p.divisor;

                document.getElementById('adjustedRate').value =
                    Number(p.adjusted_rate).toFixed(4);

                document.getElementById('finalRate').value =
                    Number(p.final_rate).toFixed(4);

                calcPurchase();

            } catch (error) {

                clearProduct();

                searchInput.value = '';

                const msg = document.getElementById('purchaseMsg');

                msg.className = 'message error';
                msg.textContent = error.message;

            } finally {

                searchInput.disabled = false;
            }
        }


        // Keyboard navigation
        searchInput.addEventListener('keydown', function(e) {

            const items = suggestionsBox.querySelectorAll(
                '.product-suggestion'
            );

            if (e.key === 'ArrowDown') {

                if (!items.length) return;

                e.preventDefault();

                setActiveSuggestion(
                    Math.min(activeSuggestion + 1, items.length - 1)
                );

            } else if (e.key === 'ArrowUp') {

                if (!items.length) return;

                e.preventDefault();

                setActiveSuggestion(
                    Math.max(activeSuggestion - 1, 0)
                );

            } else if (e.key === 'Enter' && activeSuggestion >= 0) {

                e.preventDefault();

                const product = currentSuggestions[activeSuggestion];

                if (product) {
                    selectProduct(product.id);
                }

            } else if (e.key === 'Escape') {

                hideSuggestions();
            }
        });


        // Close dropdown when clicking outside
        document.addEventListener('click', function(e) {

            if (!e.target.closest('.product-search-wrap')) {
                hideSuggestions();
            }
        });


        // Quantity and payment calculations
        ['quantity', 'amountPaid'].forEach(id => {

            document.getElementById(id).addEventListener(
                'input',
                calcPurchase
            );

        });


        // Recent purchases search
        document.getElementById('purchaseSearch')
            .addEventListener('input', function(e) {

                const value = e.target.value.toLowerCase();

                document.querySelectorAll(
                    '#purchaseRows tr[data-search]'
                ).forEach(row => {

                    row.hidden = !row.dataset.search.includes(value);

                });
            });


        // Save purchase - existing API and logic preserved
        document.getElementById('purchaseForm')
            .addEventListener('submit', async function(e) {

                e.preventDefault();

                if (!selected || !productIdInput.value) {

                    alert('Please select a valid product from the list.');

                    return;
                }

                const btn = document.getElementById('savePurchaseBtn');
                const msg = document.getElementById('purchaseMsg');

                btn.disabled = true;

                try {

                    const d = Object.fromEntries(
                        new FormData(e.target).entries()
                    );

                    const response = await fetch(
                        'api/save_product_purchase.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify(d)
                        }
                    );

                    const result = await response.json();

                    if (!response.ok || !result.success) {
                        throw new Error(
                            result.message || 'Unable to save purchase'
                        );
                    }

                    msg.className = 'message success';
                    msg.textContent = result.message;

                    setTimeout(function() {
                        location.reload();
                    }, 700);

                } catch (error) {

                    msg.className = 'message error';
                    msg.textContent = error.message;

                } finally {

                    btn.disabled = false;
                }
            });
    </script>

</body>

</html>