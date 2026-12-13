<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

require_once __DIR__ . '/includes/functions.php';

$co = company($pdo);

/*
|--------------------------------------------------------------------------
| Configuration
|--------------------------------------------------------------------------
*/

$perPage = 25;

// Stock threshold for the optional low-stock status.
$lowStockLimit = 5;


/*
|--------------------------------------------------------------------------
| Read filters
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');

$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

$status = trim($_GET['status'] ?? 'all');

$page = max(1, (int)($_GET['page'] ?? 1));

$allowedStatuses = ['all', 'in_stock', 'out_of_stock', 'low_stock'];

if (!in_array($status, $allowedStatuses, true)) {
    $status = 'all';
}

// Validate dates strictly in YYYY-MM-DD format.
function validDate($date)
{
    if ($date === '') {
        return true;
    }

    $d = DateTime::createFromFormat('!Y-m-d', $date);

    return $d && $d->format('Y-m-d') === $date;
}

if (!validDate($dateFrom)) {
    $dateFrom = '';
}

if (!validDate($dateTo)) {
    $dateTo = '';
}

// Prevent an invalid date range.
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}


/*
|--------------------------------------------------------------------------
| Base stock query
|--------------------------------------------------------------------------
|
| Original purchase quantity remains unchanged.
|
| Remaining = Purchased - Allocated
|
*/

$baseSql = "
    SELECT
        p.id AS product_id,
        p.product_name,

        pp.id AS purchase_id,
        pp.purchase_date,

        pp.quantity AS purchase_quantity,

        COALESCE(alloc.allocated_quantity, 0) AS allocated_quantity,

        GREATEST(
            0,
            pp.quantity - COALESCE(alloc.allocated_quantity, 0)
        ) AS available_quantity

    FROM products p

    INNER JOIN product_purchases pp
        ON pp.product_id = p.id

    LEFT JOIN (
        SELECT
            product_id,
            purchase_id,
            SUM(quantity) AS allocated_quantity
        FROM invoice_stock_allocations
        GROUP BY product_id, purchase_id
    ) alloc
        ON alloc.product_id = pp.product_id
        AND alloc.purchase_id = pp.id

    WHERE p.is_active = 1
";


/*
|--------------------------------------------------------------------------
| Build filters
|--------------------------------------------------------------------------
*/

$params = [];

if ($search !== '') {
    $baseSql .= " AND p.product_name LIKE ?";
    $params[] = '%' . $search . '%';
}

if ($dateFrom !== '') {
    $baseSql .= " AND pp.purchase_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo !== '') {
    $baseSql .= " AND pp.purchase_date <= ?";
    $params[] = $dateTo;
}


/*
|--------------------------------------------------------------------------
| Apply stock status filter
|--------------------------------------------------------------------------
*/

$filteredSql = "
    SELECT *
    FROM ($baseSql) AS stock_rows
    WHERE 1 = 1
";

if ($status === 'in_stock') {
    $filteredSql .= " AND available_quantity > 0";
} elseif ($status === 'out_of_stock') {
    $filteredSql .= " AND available_quantity <= 0";
} elseif ($status === 'low_stock') {
    $filteredSql .= " AND available_quantity > 0
                      AND available_quantity <= " . (float)$lowStockLimit;
}


/*
|--------------------------------------------------------------------------
| Summary calculations
|--------------------------------------------------------------------------
|
| These totals use all filtered records, not only the current page.
|
*/

$summarySql = "
    SELECT
        COUNT(*) AS total_batches,

        COUNT(DISTINCT product_id) AS total_products,

        COALESCE(SUM(purchase_quantity), 0) AS total_purchased,

        COALESCE(SUM(allocated_quantity), 0) AS total_allocated,

        COALESCE(SUM(available_quantity), 0) AS total_available

    FROM ($filteredSql) AS summary_rows
";

$summaryStmt = $pdo->prepare($summarySql);
$summaryStmt->execute($params);

$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

$totalBatches = (int)$summary['total_batches'];
$productCount = (int)$summary['total_products'];

$totalPurchased = (float)$summary['total_purchased'];
$totalAllocated = (float)$summary['total_allocated'];
$totalAvailable = (float)$summary['total_available'];


/*
|--------------------------------------------------------------------------
| Pagination calculations
|--------------------------------------------------------------------------
*/

$totalPages = max(1, (int)ceil($totalBatches / $perPage));

$page = min($page, $totalPages);

$offset = ($page - 1) * $perPage;


/*
|--------------------------------------------------------------------------
| Fetch current page records
|--------------------------------------------------------------------------
*/

$dataSql = "
    $filteredSql

    ORDER BY
        product_name ASC,
        purchase_date ASC,
        purchase_id ASC

    LIMIT ? OFFSET ?
";

$dataStmt = $pdo->prepare($dataSql);

$paramIndex = 1;

foreach ($params as $param) {
    $dataStmt->bindValue($paramIndex++, $param, PDO::PARAM_STR);
}

$dataStmt->bindValue($paramIndex++, $perPage, PDO::PARAM_INT);
$dataStmt->bindValue($paramIndex++, $offset, PDO::PARAM_INT);

$dataStmt->execute();

$stocks = $dataStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Helper functions
|--------------------------------------------------------------------------
*/

function stockNumber($value)
{
    return number_format((float)$value, 3, '.', ',');
}

function inventoryQueryUrl($newPage)
{
    $filters = $_GET;

    $filters['page'] = $newPage;

    return 'stock-inventory.php?' . http_build_query($filters);
}

$startRecord = $totalBatches > 0 ? $offset + 1 : 0;
$endRecord = min($offset + $perPage, $totalBatches);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Stock Inventory | <?= h($co['business_name']) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .inventory-summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .inventory-card {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .035);
        }

        .inventory-card .card-label {
            color: #64748b;
            font-size: 13px;
            margin-bottom: 9px;
        }

        .inventory-card .card-value {
            font-size: 25px;
            font-weight: 750;
            color: #172554;
        }

        .inventory-card .card-description {
            color: #94a3b8;
            font-size: 12px;
            margin-top: 6px;
        }

        .inventory-filters {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto auto;
            gap: 12px;
            align-items: end;
            margin-bottom: 20px;
        }

        .inventory-filter-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .inventory-filter-group label {
            font-size: 12px;
            color: #475569;
            font-weight: 650;
        }

        .inventory-filter-group input,
        .inventory-filter-group select {
            width: 100%;
            min-height: 42px;
            padding: 9px 11px;
            border: 1px solid #dbe2ea;
            border-radius: 8px;
            background: #fff;
            color: #172554;
        }

        .inventory-filter-actions {
            display: flex;
            gap: 8px;
        }

        .inventory-table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .inventory-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 760px;
        }

        .inventory-table th,
        .inventory-table td {
            padding: 13px 14px;
            border-bottom: 1px solid #edf0f4;
            text-align: left;
            font-size: 13px;
        }

        .inventory-table th {
            background: #f8fafc;
            color: #475569;
            font-weight: 700;
            white-space: nowrap;
        }

        .inventory-table td.number,
        .inventory-table th.number {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }

        .inventory-table tfoot th {
            background: #f1f5f9;
            font-weight: 750;
        }

        .stock-status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .stock-in {
            background: #dcfce7;
            color: #166534;
        }

        .stock-low {
            background: #fef3c7;
            color: #92400e;
        }

        .stock-out {
            background: #fee2e2;
            color: #991b1b;
        }

        .inventory-empty {
            padding: 35px 15px;
            text-align: center !important;
            color: #64748b;
        }

        .inventory-pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .pagination-info {
            color: #64748b;
            font-size: 13px;
        }

        .pagination-links {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .pagination-links a,
        .pagination-links span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            height: 36px;
            padding: 0 10px;
            border: 1px solid #dbe2ea;
            border-radius: 7px;
            color: #334155;
            text-decoration: none;
            font-size: 13px;
            background: #fff;
        }

        .pagination-links a:hover {
            background: #f1f5f9;
        }

        .pagination-links .active {
            background: #172554;
            border-color: #172554;
            color: #fff;
        }

        .pagination-links .disabled {
            opacity: .4;
            pointer-events: none;
        }

        .inventory-filter-note {
            color: #64748b;
            font-size: 12px;
            margin: -8px 0 15px;
        }

        @media(max-width: 1050px) {
            .inventory-filters {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media(max-width: 850px) {
            .inventory-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width: 550px) {
            .inventory-filters {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .inventory-filter-group.search-group {
                grid-column: 1 / -1;
            }

            .inventory-filter-actions {
                grid-column: 1 / -1;
            }

            .inventory-filter-actions button,
            .inventory-filter-actions a {
                flex: 1;
                text-align: center;
            }

            .inventory-card {
                padding: 13px;
            }

            .inventory-card .card-value {
                font-size: 19px;
            }

            .inventory-pagination {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>

</head>

<body>

    <header class="topbar">

        <a class="brand-mark" href="index.php">VE</a>

        <div>
            <strong><?= h($co['business_name']) ?></strong>
            <span>Billing & Accounts</span>
        </div>

        <nav class="top-actions nav-links">

            <a href="index.php" class="btn btn-light">New Invoice</a>

            <a href="invoices.php" class="btn btn-light">Invoices</a>

            <a href="product_purchases.php" class="btn btn-light">
                Product Purchases
            </a>

            <a href="stock-inventory.php" class="btn btn-light">
                Stock Inventory
            </a>

            <a href="reports.php" class="btn btn-light">Reports</a>

            <a href="customers.php" class="btn btn-light">Customers</a>

            <a href="settings.php" class="btn btn-light">Settings</a>

            <?php if (isLoggedIn()): ?>

                <?php
                if (empty($_SESSION['logout_csrf'])) {
                    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
                }
                ?>

                <form method="POST" action="logout.php" style="display:inline">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= h($_SESSION['logout_csrf']) ?>">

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

                <p class="eyebrow">INVENTORY MANAGEMENT</p>

                <h1>Stock Inventory</h1>

                <p class="muted">
                    View purchased, allocated and remaining stock for every product.
                </p>

            </div>

            <div class="status-pill">
                <i></i> Live stock calculation
            </div>

        </section>


        <!-- SUMMARY CARDS -->

        <section class="inventory-summary">

            <div class="inventory-card">

                <div class="card-label">Total Products</div>

                <div class="card-value">
                    <?= number_format($productCount) ?>
                </div>

                <div class="card-description">
                    Products matching current filters
                </div>

            </div>


            <div class="inventory-card">

                <div class="card-label">Total Purchased</div>

                <div class="card-value">
                    <?= number_format($totalPurchased) ?>
                </div>

                <div class="card-description">
                    Original purchased quantity
                </div>

            </div>


            <div class="inventory-card">

                <div class="card-label">Total Allocated</div>

                <div class="card-value">
                    <?= number_format($totalAllocated) ?>
                </div>

                <div class="card-description">
                    Quantity allocated to invoices
                </div>

            </div>


            <div class="inventory-card">

                <div class="card-label">Remaining Stock</div>

                <div class="card-value">
                    <?= number_format($totalAvailable) ?>
                </div>

                <div class="card-description">
                    Currently available quantity
                </div>

            </div>

        </section>


        <!-- INVENTORY TABLE -->

        <section class="panel">

            <div class="panel-title">

                <div>
                    <h2>Product Stock Details</h2>
                </div>

                <span class="small-muted">
                    <?= number_format($totalBatches) ?> matching purchase batches
                </span>

            </div>


            <!-- FILTER FORM -->

            <form method="GET" action="stock-inventory.php" class="inventory-filters">

                <div class="inventory-filter-group search-group">

                    <label for="search">Product Name</label>

                    <input
                        type="search"
                        id="search"
                        name="search"
                        placeholder="Search product..."
                        value="<?= h($search) ?>">

                </div>


                <div class="inventory-filter-group">

                    <label for="date_from">Purchase Date From</label>

                    <input
                        type="date"
                        id="date_from"
                        name="date_from"
                        value="<?= h($dateFrom) ?>">

                </div>


                <div class="inventory-filter-group">

                    <label for="date_to">Purchase Date To</label>

                    <input
                        type="date"
                        id="date_to"
                        name="date_to"
                        value="<?= h($dateTo) ?>">

                </div>


                <div class="inventory-filter-group">

                    <label for="status">Stock Status</label>

                    <select name="status" id="status">

                        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>
                            All Stock
                        </option>

                        <option value="in_stock" <?= $status === 'in_stock' ? 'selected' : '' ?>>
                            In Stock
                        </option>

                        <option value="out_of_stock" <?= $status === 'out_of_stock' ? 'selected' : '' ?>>
                            Out of Stock
                        </option>

                        <option value="low_stock" <?= $status === 'low_stock' ? 'selected' : '' ?>>
                            Low Stock (1–5)
                        </option>

                    </select>

                </div>


                <div class="inventory-filter-actions">

                    <button type="submit" class="btn btn-primary">
                        Apply
                    </button>

                    <a href="stock-inventory.php" class="btn btn-light">
                        Reset
                    </a>

                </div>

            </form>


            <p class="inventory-filter-note">
                Date filtering is based on the purchase date. Low stock means
                remaining quantity is greater than zero and up to
                <?= stockNumber($lowStockLimit) ?> units.
            </p>


            <!-- STOCK TABLE -->

            <div class="inventory-table-wrap">

                <table class="inventory-table">

                    <thead>

                        <tr>

                            <th>Sr. No.</th>

                            <th>Product Name</th>

                            <th>Purchase Date</th>

                            <th class="number">Purchased Qty</th>

                            <th class="number">Allocated Qty</th>

                            <th class="number">Remaining Qty</th>

                            <th>Status</th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php if (!$stocks): ?>

                            <tr>

                                <td colspan="7" class="inventory-empty">

                                    No stock records found for the selected filters.

                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($stocks as $index => $stock): ?>

                                <?php

                                $available = (float)$stock['available_quantity'];

                                if ($available <= 0) {

                                    $stockStatus = 'Out of Stock';
                                    $statusClass = 'stock-out';
                                } elseif ($available <= $lowStockLimit) {

                                    $stockStatus = 'Low Stock';
                                    $statusClass = 'stock-low';
                                } else {

                                    $stockStatus = 'In Stock';
                                    $statusClass = 'stock-in';
                                }

                                ?>

                                <tr>

                                    <td>
                                        <?= $offset + $index + 1 ?>
                                    </td>


                                    <td>

                                        <strong>
                                            <?= h($stock['product_name']) ?>
                                        </strong>

                                    </td>


                                    <td>
                                        <?= h($stock['purchase_date']) ?>
                                    </td>


                                    <td class="number">

                                        <?= stockNumber($stock['purchase_quantity']) ?>

                                    </td>


                                    <td class="number">

                                        <?= stockNumber($stock['allocated_quantity']) ?>

                                    </td>


                                    <td class="number">

                                        <strong>
                                            <?= stockNumber($available) ?>
                                        </strong>

                                    </td>


                                    <td>

                                        <span class="stock-status <?= $statusClass ?>">
                                            <?= h($stockStatus) ?>
                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>


                    <?php if ($stocks): ?>

                        <tfoot>

                            <tr>

                                <th colspan="3">
                                    Filtered Total
                                </th>

                                <th class="number">
                                    <?= stockNumber($totalPurchased) ?>
                                </th>

                                <th class="number">
                                    <?= stockNumber($totalAllocated) ?>
                                </th>

                                <th class="number">
                                    <?= stockNumber($totalAvailable) ?>
                                </th>

                                <th></th>

                            </tr>

                        </tfoot>

                    <?php endif; ?>

                </table>

            </div>


            <!-- PAGINATION -->

            <div class="inventory-pagination">

                <div class="pagination-info">

                    Showing
                    <strong><?= number_format($startRecord) ?></strong>
                    to
                    <strong><?= number_format($endRecord) ?></strong>
                    of
                    <strong><?= number_format($totalBatches) ?></strong>
                    records

                </div>


                <?php if ($totalPages > 1): ?>

                    <div class="pagination-links">

                        <a
                            href="<?= h(inventoryQueryUrl(1)) ?>"
                            class="<?= $page <= 1 ? 'disabled' : '' ?>">
                            First
                        </a>


                        <a
                            href="<?= h(inventoryQueryUrl(max(1, $page - 1))) ?>"
                            class="<?= $page <= 1 ? 'disabled' : '' ?>">
                            Previous
                        </a>


                        <?php

                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);

                        ?>


                        <?php if ($startPage > 1): ?>

                            <span>...</span>

                        <?php endif; ?>


                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                            <?php if ($i === $page): ?>

                                <span class="active">
                                    <?= $i ?>
                                </span>

                            <?php else: ?>

                                <a href="<?= h(inventoryQueryUrl($i)) ?>">
                                    <?= $i ?>
                                </a>

                            <?php endif; ?>

                        <?php endfor; ?>


                        <?php if ($endPage < $totalPages): ?>

                            <span>...</span>

                        <?php endif; ?>


                        <a
                            href="<?= h(inventoryQueryUrl(min($totalPages, $page + 1))) ?>"
                            class="<?= $page >= $totalPages ? 'disabled' : '' ?>">
                            Next
                        </a>


                        <a
                            href="<?= h(inventoryQueryUrl($totalPages)) ?>"
                            class="<?= $page >= $totalPages ? 'disabled' : '' ?>">
                            Last
                        </a>

                    </div>

                <?php endif; ?>

            </div>

        </section>

    </main>

</body>

</html>