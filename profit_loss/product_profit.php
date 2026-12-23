<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/profit_functions.php';
function e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$productId = (int)($_GET['id'] ?? 0);
if ($productId <= 0) {
    http_response_code(400);
    exit('Invalid product.');
}
list($startDate, $endDate) = pl_date_range();

$stmt = $pdo->prepare('SELECT id, product_name FROM products WHERE id = ?');
$stmt->execute(array($productId));
$product = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$product) {
    http_response_code(404);
    exit('Product not found.');
}

$rows = pl_get_product_transactions($pdo, $productId, $startDate, $endDate);
$totals = array('qty' => 0, 'sales' => 0, 'cost' => 0, 'profit' => 0);
foreach ($rows as $r) {
    $totals['qty'] += (float)$r['allocated_qty'];
    $totals['sales'] += (float)$r['sales_value'];
    $totals['cost'] += (float)$r['purchase_cost'];
    $totals['profit'] += (float)$r['gross_profit'];
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($product['product_name']) ?> Profit | Vivek Enterprises</title>
    <link rel="stylesheet" href="assets/css/profit_loss.css">
</head>

<body>
    <header class="topbar"><a class="brand" href="index.php">VE</a>
        <div class="brand-copy"><strong>Vivek Enterprises</strong><span>Product profit details</span></div>
        <nav><a href="index.php">P&amp;L Dashboard</a><a href="expenses.php">Business Expenses</a><a href="../invoices.php">Invoices</a></nav>
    </header>
    <main class="container">
        <section class="heading">
            <div>
                <p class="eyebrow">PRODUCT PROFIT DETAIL</p>
                <h1><?= e($product['product_name']) ?></h1>
                <p class="muted">Invoice-level and purchase-batch-level calculation.</p>
            </div><a class="button secondary" href="index.php?start_date=<?= e($startDate) ?>&amp;end_date=<?= e($endDate) ?>">Back to P&amp;L</a>
        </section>
        <form class="filters" method="get"><input type="hidden" name="id" value="<?= $productId ?>">
            <label>From <input type="date" name="start_date" value="<?= e($startDate) ?>"></label><label>To <input type="date" name="end_date" value="<?= e($endDate) ?>"></label><button class="button">Apply filter</button>
        </form>
        <section class="cards">
            <article class="metric"><span>Quantity sold</span><strong><?= number_format($totals['qty'], 3) ?></strong></article>
            <article class="metric"><span>Sales incl. GST</span><strong><?= pl_money($totals['sales']) ?></strong></article>
            <article class="metric"><span>Purchase cost incl. GST</span><strong><?= pl_money($totals['cost']) ?></strong></article>
            <article class="metric positive"><span>Gross profit / spread</span><strong><?= pl_money($totals['profit']) ?></strong></article>
        </section>
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h2>Sale and purchase batch transactions</h2>
                    <p class="muted">Each allocation row represents quantity drawn from a specific purchase batch.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Bill no.</th>
                            <th>Sale date</th>
                            <th>Customer</th>
                            <th>Component / item</th>
                            <th>Purchase batch</th>
                            <th>Purchase date</th>
                            <th>Qty sold</th>
                            <th>Sale value incl. GST</th>
                            <th>Purchase rate incl. GST</th>
                            <th>Purchase cost</th>
                            <th>Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$rows): ?><tr>
                                <td colspan="11" class="empty">No allocated sales for this product in this period.</td>
                            </tr><?php endif; ?>
                        <?php foreach ($rows as $r): ?><tr>
                                <td><?= e($r['bill_no']) ?></td>
                                <td><?= e($r['invoice_date']) ?></td>
                                <td><?= e($r['bill_to']) ?></td>
                                <td><?= e($r['description']) ?></td>
                                <td>#<?= (int)$r['purchase_id'] ?></td>
                                <td><?= e($r['purchase_date']) ?></td>
                                <td><?= number_format((float)$r['allocated_qty'], 3) ?></td>
                                <td><?= pl_money($r['sales_value']) ?></td>
                                <td><?= pl_money($r['purchase_rate_incl_gst']) ?></td>
                                <td><?= pl_money($r['purchase_cost']) ?></td>
                                <td class="<?= ((float)$r['gross_profit'] >= 0 ? 'good' : 'bad') ?>"><?= pl_money($r['gross_profit']) ?></td>
                            </tr><?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>

</html>