<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';

$co = company($pdo);

$activeProductCount = (int) $pdo->query("
    SELECT COUNT(*)
    FROM products
    WHERE is_active = 1
")->fetchColumn();

$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

$validDate = function ($date) {
    if ($date === '') {
        return true;
    }

    $d = DateTime::createFromFormat('!Y-m-d', $date);

    return $d && $d->format('Y-m-d') === $date;
};

if (!$validDate($dateFrom)) {
    $dateFrom = '';
}

if (!$validDate($dateTo)) {
    $dateTo = '';
}

if ($dateFrom && $dateTo && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}


$where = [];
$params = [];

if ($dateFrom !== '') {
    $where[] = 'pp.purchase_date >= :date_from';
    $params[':date_from'] = $dateFrom;
}

if ($dateTo !== '') {
    $where[] = 'pp.purchase_date <= :date_to';
    $params[':date_to'] = $dateTo;
}

$whereSql = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

$perPage = 25;

$page = max(1, (int) ($_GET['page'] ?? 1));

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM product_purchases pp
    JOIN products p ON p.id = pp.product_id
    $whereSql
");

$countStmt->execute($params);

$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalRecords / $perPage));

$page = min($page, $totalPages);

$offset = ($page - 1) * $perPage;

$summaryStmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(pp.quantity), 0) AS total_quantity,
        COALESCE(SUM(pp.total_amount), 0) AS total_amount
    FROM product_purchases pp
    JOIN products p ON p.id = pp.product_id
    $whereSql
");

$summaryStmt->execute($params);

$purchaseSummary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

$rowsStmt = $pdo->prepare("
    SELECT
        pp.*,
        p.product_name
    FROM product_purchases pp
    JOIN products p ON p.id = pp.product_id
    $whereSql
    ORDER BY
        pp.purchase_date DESC,
        pp.id DESC
    LIMIT :limit OFFSET :offset
");

foreach ($params as $key => $value) {
    $rowsStmt->bindValue($key, $value);
}

$rowsStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$rowsStmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$rowsStmt->execute();

$rows = $rowsStmt->fetchAll();

$paginationUrl = function ($pageNumber) use ($dateFrom, $dateTo) {
    return '?' . http_build_query([
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'page' => $pageNumber
    ]);
};

$startRecord = $totalRecords ? $offset + 1 : 0;
$endRecord = min($offset + $perPage, $totalRecords);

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

        .purchase-filter {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: end;
            margin-bottom: 20px;
        }

        .purchase-filter .field {
            flex: 1;
            min-width: 170px;
        }

        .purchase-filter-actions {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .purchase-pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 7px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        .purchase-total-row {
            background: #f7f9ff;
            font-weight: bold;
        }

        .purchase-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 12px;
        }

        .purchase-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .edit-purchase {
            cursor: pointer;
        }

        @media(max-width:600px) {
            .purchase-filter-actions {
                width: 100%;
            }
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

                <button class="btn btn-light" type="submit">
                    Logout
                </button>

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
                    <h2 id="purchaseFormTitle">New purchase entry</h2>
                </div>
            </div>
            <?php if (!$activeProductCount): ?>
                <p class="message error">
                    No active products found. Add a product in
                    <a href="products.php">Product master</a> first.
                </p>
            <?php endif; ?>
            <form id="purchaseForm" class="form-grid">
                <input type="hidden" name="purchase_id" id="purchaseId" value="">
                <label class="field">
                    Purchase date
                    <input
                        type="date"
                        name="purchase_date"
                        id="purchaseDate"
                        value="<?= date('Y-m-d') ?>"
                        required>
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
                        <div
                            id="productSuggestions"
                            class="product-suggestions">
                        </div>
                    </div>
                    <input
                        type="hidden"
                        name="product_id"
                        id="productId">
                </label>
                <label class="field">
                    Quantity purchased
                    <input
                        type="number"
                        name="quantity"
                        id="quantity"
                        min="0.001"
                        step="0.001"
                        value="1"
                        required>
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
                    <input
                        type="number"
                        name="amount_paid"
                        id="amountPaid"
                        min="0"
                        step="0.01"
                        value="0"
                        required>
                </label>
                <label class="field">
                    Payment method
                    <select name="payment_method" id="paymentMethod">
                        <option>Cash</option>
                        <option>UPI</option>
                        <option>Bank Transfer</option>
                        <option>Cheque</option>
                        <option>Other</option>
                    </select>
                </label>
                <label class="field">
                    Reference / UTR
                    <input name="reference_no" id="referenceNo" maxlength="100">
                </label>
                <label class="field span-2">
                    Notes
                    <input name="notes" id="purchaseNotes" maxlength="255">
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


                <div class="purchase-actions">

                    <button
                        class="btn btn-primary"
                        type="submit"
                        id="savePurchaseBtn"
                        <?= !$activeProductCount ? 'disabled' : '' ?>>
                        Save purchase
                    </button>

                    <button
                        class="btn btn-light"
                        type="button"
                        id="cancelEditBtn"
                        style="display:none">
                        Cancel edit
                    </button>

                </div>

            </form>


            <div id="purchaseMsg" class="message"></div>

        </section>



        <!-- RECENT PURCHASES -->

        <section class="panel">

            <div class="panel-title">

                <div>
                    <span class="step">01</span>
                    <h2>Recent purchases</h2>
                </div>

            </div>


            <!-- DATE RANGE FILTER -->

            <form method="GET" class="purchase-filter">

                <label class="field">

                    From Date

                    <input
                        type="date"
                        name="date_from"
                        value="<?= h($dateFrom) ?>">

                </label>


                <label class="field">

                    To Date

                    <input
                        type="date"
                        name="date_to"
                        value="<?= h($dateTo) ?>">

                </label>


                <div class="purchase-filter-actions">

                    <button type="submit" class="btn btn-primary">
                        Filter
                    </button>

                    <a href="product_purchases.php" class="btn btn-light">
                        Reset
                    </a>

                </div>

            </form>


            <!-- RECORD INFORMATION AND SEARCH -->

            <div class="purchase-info">

                <div class="muted">

                    Showing
                    <b><?= $startRecord ?></b>
                    -
                    <b><?= $endRecord ?></b>
                    of
                    <b><?= $totalRecords ?></b>
                    purchases

                </div>


                <input
                    class="search-input"
                    id="purchaseSearch"
                    placeholder="Search product or payment reference"
                    style="max-width:320px;">

            </div>


            <!-- PURCHASE TABLE -->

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

                            <?php
                            // Only the fields needed to populate the edit form.
                            $editData = [
                                'id' => (int) $r['id'],
                                'purchase_date' => $r['purchase_date'],
                                'product_id' => (int) $r['product_id'],
                                'quantity' => $r['quantity'],
                                'amount_paid' => $r['amount_paid'],
                                'payment_method' => $r['payment_method'],
                                'reference_no' => $r['reference_no'],
                                'notes' => $r['notes']
                            ];
                            ?>

                            <tr data-search="<?= h(strtolower(
                                                    $r['product_name'] . ' ' . ($r['reference_no'] ?? '')
                                                )) ?>">

                                <td>
                                    <?= h(date(
                                        'd-m-Y',
                                        strtotime($r['purchase_date'])
                                    )) ?>
                                </td>


                                <td>
                                    <b><?= h($r['product_name']) ?></b>
                                </td>


                                <td>
                                    <?= h($r['quantity']) ?>
                                </td>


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

                                    <div class="purchase-actions">

                                        <button
                                            type="button"
                                            class="btn btn-light edit-purchase"
                                            data-purchase="<?= h(json_encode(
                                                                $editData,
                                                                JSON_HEX_APOS |
                                                                    JSON_HEX_QUOT |
                                                                    JSON_HEX_TAG |
                                                                    JSON_HEX_AMP
                                                            )) ?>">
                                            Edit
                                        </button>

                                        <a
                                            class="text-link"
                                            href="product_purchase_view.php?id=<?= (int) $r['id'] ?>">
                                            View
                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>


                        <?php if (!$rows): ?>

                            <tr>
                                <td colspan="6" class="empty">
                                    No purchase entries found.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>


                    <!-- TOTAL ROW -->

                    <tfoot>

                        <tr class="purchase-total-row">

                            <td colspan="2">
                                TOTAL
                            </td>

                            <td>
                                <?= number_format(
                                    (float) $purchaseSummary['total_quantity'],
                                    3,
                                    '.',
                                    ','
                                ) ?>
                            </td>

                            <td></td>

                            <td>
                                ₹ <?= money($purchaseSummary['total_amount']) ?>
                            </td>

                            <td></td>

                        </tr>

                    </tfoot>

                </table>

            </div>


            <!-- PAGINATION -->

            <?php if ($totalPages > 1): ?>

                <?php
                $startPage = max(1, $page - 2);

                $endPage = min(
                    $totalPages,
                    $startPage + 4
                );

                $startPage = max(
                    1,
                    $endPage - 4
                );
                ?>


                <div class="purchase-pagination">

                    <?php if ($page > 1): ?>

                        <a
                            class="btn btn-light"
                            href="<?= h($paginationUrl($page - 1)) ?>">
                            Previous
                        </a>

                    <?php endif; ?>


                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                        <a
                            href="<?= h($paginationUrl($i)) ?>"
                            class="btn <?= $i === $page
                                            ? 'btn-primary'
                                            : 'btn-light' ?>">
                            <?= $i ?>
                        </a>

                    <?php endfor; ?>


                    <?php if ($page < $totalPages): ?>

                        <a
                            class="btn btn-light"
                            href="<?= h($paginationUrl($page + 1)) ?>">
                            Next
                        </a>

                    <?php endif; ?>

                </div>

            <?php endif; ?>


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
        const purchaseForm = document.getElementById('purchaseForm');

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

        function hideSuggestions() {

            suggestionsBox.style.display = 'none';

            activeSuggestion = -1;
        }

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

        function setActiveSuggestion(index) {

            const items = suggestionsBox.querySelectorAll(
                '.product-suggestion'
            );

            items.forEach(item => {
                item.classList.remove('active');
            });

            if (index >= 0 && index < items.length) {

                activeSuggestion = index;

                items[index].classList.add('active');

                items[index].scrollIntoView({
                    block: 'nearest'
                });

            }
        }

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
                    throw new Error(
                        result.message || 'Product search failed.'
                    );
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

        searchInput.addEventListener('input', function() {

            const query = this.value.trim();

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

                if (
                    !response.ok ||
                    !result.success ||
                    !result.product
                ) {
                    throw new Error(
                        result.message || 'Unable to fetch selected product.'
                    );
                }

                const p = result.product;

                if (Number(p.id) !== Number(id)) {
                    throw new Error('Selected product does not match.');
                }

                selected = p;

                productIdInput.value = p.id;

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

                return true;

            } catch (error) {

                clearProduct();

                searchInput.value = '';

                const msg = document.getElementById('purchaseMsg');

                msg.className = 'message error';

                msg.textContent = error.message;

                return false;

            } finally {

                searchInput.disabled = false;

            }
        }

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

            } else if (
                e.key === 'Enter' &&
                activeSuggestion >= 0
            ) {

                e.preventDefault();

                const product = currentSuggestions[activeSuggestion];

                if (product) {
                    selectProduct(product.id);
                }

            } else if (e.key === 'Escape') {

                hideSuggestions();

            }

        });

        document.addEventListener('click', function(e) {

            if (!e.target.closest('.product-search-wrap')) {
                hideSuggestions();
            }

        });

        ['quantity', 'amountPaid'].forEach(id => {

            document.getElementById(id).addEventListener(
                'input',
                calcPurchase
            );

        });


        // --------------------------------------------------
        // DYNAMIC SEARCH ACROSS ALL PURCHASE RECORDS
        // --------------------------------------------------

        let purchaseSearchTimer = null;
        let purchaseSearchController = null;

        const purchaseSearchInput =
            document.getElementById('purchaseSearch');

        const purchaseRows =
            document.getElementById('purchaseRows');

        purchaseSearchInput.addEventListener('input', function() {

            clearTimeout(purchaseSearchTimer);

            if (purchaseSearchController) {
                purchaseSearchController.abort();
            }

            const query = this.value.trim();

            purchaseSearchTimer = setTimeout(function() {

                searchAllPurchases(query);

            }, 300);

        });


        async function searchAllPurchases(query) {

            if (purchaseSearchController) {
                purchaseSearchController.abort();
            }

            purchaseSearchController = new AbortController();

            purchaseRows.innerHTML = `
        <tr>
            <td colspan="6" class="empty">
                Searching all purchase records...
            </td>
        </tr>
    `;

            try {

                const params = new URLSearchParams({
                    q: query,
                    date_from: <?= json_encode($dateFrom) ?>,
                    date_to: <?= json_encode($dateTo) ?>
                });

                const response = await fetch(
                    'api/search_product_purchases.php?' + params.toString(), {
                        headers: {
                            'Accept': 'application/json'
                        },
                        cache: 'no-store',
                        signal: purchaseSearchController.signal
                    }
                );

                const result = await response.json();

                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Search failed.');
                }

                // Update all matching rows.
                purchaseRows.innerHTML = result.html;

                // Update total summary.
                const totalRow = document.querySelector(
                    '.purchase-total-row'
                );

                if (totalRow) {

                    const cells = totalRow.querySelectorAll('td');

                    cells[1].textContent = result.total_quantity;

                    cells[3].textContent = '₹ ' + result.total_amount;

                }

                // Update record information.
                const info = document.querySelector('.purchase-info .muted');

                if (info) {

                    info.innerHTML = `
                Showing
                <b>${result.total_records ? 1 : 0}</b>
                -
                <b>${result.total_records}</b>
                of
                <b>${result.total_records}</b>
                purchases
            `;

                }

                // Hide pagination while displaying all search results.
                const pagination = document.querySelector(
                    '.purchase-pagination'
                );

                if (pagination) {
                    pagination.style.display = query ? 'none' : '';
                }

                // Reattach edit functionality to dynamically loaded rows.
                attachPurchaseEditEvents();

            } catch (error) {

                if (error.name === 'AbortError') {
                    return;
                }

                purchaseRows.innerHTML = `
            <tr>
                <td colspan="6" class="empty">
                    ${error.message}
                </td>
            </tr>
        `;

            }

        }


        // --------------------------------------------------
        // ATTACH EDIT EVENTS TO DYNAMICALLY LOADED ROWS
        // --------------------------------------------------

        function attachPurchaseEditEvents() {

            document.querySelectorAll('.edit-purchase').forEach(button => {

                if (button.dataset.editAttached === '1') {
                    return;
                }

                button.dataset.editAttached = '1';

                button.addEventListener('click', function() {

                    try {

                        const purchase = JSON.parse(
                            this.dataset.purchase
                        );

                        editPurchase(purchase);

                    } catch (error) {

                        alert('Unable to load purchase details.');

                    }

                });

            });

        }



        // --------------------------------------------------
        // RESET FORM TO NEW PURCHASE MODE
        // --------------------------------------------------

        function resetPurchaseForm() {

            purchaseForm.reset();

            document.getElementById('purchaseId').value = '';

            document.getElementById('purchaseDate').value =
                '<?= date('Y-m-d') ?>';

            document.getElementById('quantity').value = '1';

            document.getElementById('amountPaid').value = '0';

            document.getElementById('paymentMethod').value = 'Cash';

            document.getElementById('referenceNo').value = '';

            document.getElementById('purchaseNotes').value = '';

            searchInput.value = '';

            clearProduct();

            hideSuggestions();

            document.getElementById('purchaseFormTitle').textContent =
                'New purchase entry';

            document.getElementById('savePurchaseBtn').textContent =
                'Save purchase';

            document.getElementById('cancelEditBtn').style.display =
                'none';

            const msg = document.getElementById('purchaseMsg');

            msg.className = 'message';

            msg.textContent = '';
        }


        // --------------------------------------------------
        // EDIT EXISTING PURCHASE
        // --------------------------------------------------

        async function editPurchase(purchase) {

            const msg = document.getElementById('purchaseMsg');

            msg.className = 'message';

            msg.textContent = 'Loading purchase details...';

            // First fetch the exact product using its product ID.
            const loaded = await selectProduct(purchase.product_id);

            if (!loaded) {
                return;
            }

            // Load the existing purchase details into the same form.
            document.getElementById('purchaseId').value =
                purchase.id;

            document.getElementById('purchaseDate').value =
                purchase.purchase_date;

            document.getElementById('quantity').value =
                purchase.quantity;

            document.getElementById('amountPaid').value =
                purchase.amount_paid;

            document.getElementById('paymentMethod').value =
                purchase.payment_method || 'Cash';

            document.getElementById('referenceNo').value =
                purchase.reference_no || '';

            document.getElementById('purchaseNotes').value =
                purchase.notes || '';

            // Change form to edit mode.
            document.getElementById('purchaseFormTitle').textContent =
                'Edit purchase #' + purchase.id;

            document.getElementById('savePurchaseBtn').textContent =
                'Update purchase';

            document.getElementById('cancelEditBtn').style.display =
                'inline-block';

            msg.className = 'message success';

            msg.textContent =
                'Editing purchase #' + purchase.id +
                '. Make your changes and click Update purchase.';

            calcPurchase();

            // Scroll to the same entry form.
            document.getElementById('purchaseFormTitle')
                .scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });
        }


        // Attach Edit button events.
        attachPurchaseEditEvents();

        document.getElementById('cancelEditBtn')
            .addEventListener('click', resetPurchaseForm);
        purchaseForm.addEventListener('submit', async function(e) {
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
        calcPurchase();
    </script>

</body>

</html>