<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/profit_functions.php';

list($startDate, $endDate) = pl_date_range();
$summary = pl_get_summary($pdo, $startDate, $endDate);
$products = pl_get_product_summary($pdo, $startDate, $endDate);
$unallocated = pl_get_unallocated($pdo, $startDate, $endDate);
$unallocatedSales = 0;
foreach ($unallocated as $row) $unallocatedSales += (float)$row['unallocated_sales_value'];

function e($v)
{
  return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Profit &amp; Loss | Vivek Enterprises</title>
  <link rel="stylesheet" href="assets/css/profit_loss.css">
</head>

<body>
  <header class="topbar">
    <a class="brand" href="index.php">VE</a>
    <div class="brand-copy"><strong>Vivek Enterprises</strong><span>Profit &amp; Loss</span></div>
    <nav>
      <a href="index.php" class="active">P&amp;L Dashboard</a>
      <a href="expenses.php">Business Expenses</a>
      <a href="../invoices.php">Invoices</a>
      <a href="../product_purchases.php">Purchases</a>
      <a href="../index.php">Back to app</a>
    </nav>
  </header>
  <main class="container">
    <section class="heading">
      <div>
        <p class="eyebrow">FINANCIAL REPORTING</p>
        <h1>Profit &amp; Loss</h1>
        <p class="muted">Product-wise realized margin from actual purchase-batch allocations, including tank accessory components.</p>
      </div>
      <a class="button secondary" href="expenses.php">Manage expenses</a>
    </section>

    <form class="filters" method="get">
      <label>From <input type="date" name="start_date" value="<?= e($startDate) ?>"></label>
      <label>To <input type="date" name="end_date" value="<?= e($endDate) ?>"></label>
      <button class="button" type="submit">Apply filter</button>
      <a class="button secondary" href="index.php">This month</a>
    </form>

    <div class="notice">
      <strong>Cost basis:</strong> Purchase cost uses <code>product_purchases.final_rate</code> (GST-inclusive).
      Sales value includes the invoice's apportioned GST so both sides are compared on a GST-inclusive basis.
      Self Cleaning Tank stand and assembly kit allocations are included in both sales value and purchase cost at their purchase value, so they contribute zero profit/loss while the tank's gross spread remains accurate.
      This is a cash-value gross spread, not a statutory GST-adjusted accounting profit.
    </div>

    <section class="cards">
      <article class="metric"><span>Allocated sales value (incl. tank accessories at cost)</span><strong><?= pl_money($summary['sales_value']) ?></strong><small>GST-inclusive</small></article>
      <article class="metric"><span>Purchase cost of sold stock (incl. tank accessories)</span><strong><?= pl_money($summary['purchase_cost']) ?></strong><small>Using final_rate</small></article>
      <article class="metric positive"><span>Gross profit / spread</span><strong><?= pl_money($summary['gross_profit']) ?></strong><small>Before business expenses</small></article>
      <article class="metric"><span>Business expenses</span><strong><?= pl_money($summary['expenses']) ?></strong><small>Entered expenses only</small></article>
      <article class="metric <?= $summary['net_profit'] >= 0 ? 'positive' : 'negative' ?>"><span>Net operating result</span><strong><?= pl_money($summary['net_profit']) ?></strong><small>Gross spread less expenses</small></article>
      <article class="metric"><span>Gross margin</span><strong><?= number_format($summary['margin'], 2) ?>%</strong><small><?= number_format($summary['sold_qty'], 3) ?> allocated units sold</small></article>
    </section>

    <section class="panel">
      <div class="panel-heading">
        <div>
          <h2>Product-wise profit report</h2>
          <p class="muted">Select a product to see every invoice and purchase batch contributing to its profit. Tank accessory values are included at cost with zero spread.</p>
        </div>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Product</th>
              <th>Sold qty</th>
              <th>Invoices</th>
              <th>Sales incl. GST</th>
              <th>Purchase cost incl. GST</th>
              <th>Gross profit</th>
              <th>Margin</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$products): ?><tr>
                <td colspan="7" class="empty">No allocated product sales found for this period.</td>
              </tr><?php endif; ?>
            <?php foreach ($products as $p): $margin = (float)$p['sales_value'] > 0 ? ((float)$p['gross_profit'] / (float)$p['sales_value']) * 100 : 0; ?>
              <tr>
                <td><a class="product-link" href="product_profit.php?id=<?= (int)$p['product_id'] ?>&amp;start_date=<?= e($startDate) ?>&amp;end_date=<?= e($endDate) ?>"><?= e($p['product_name']) ?></a></td>
                <td><?= number_format((float)$p['sold_qty'], 3) ?></td>
                <td><?= (int)$p['invoice_count'] ?></td>
                <td><?= pl_money($p['sales_value']) ?></td>
                <td><?= pl_money($p['purchase_cost']) ?></td>
                <td class="<?= ((float)$p['gross_profit'] >= 0 ? 'good' : 'bad') ?>"><?= pl_money($p['gross_profit']) ?></td>
                <td><?= number_format($margin, 2) ?>%</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="panel">
      <div class="panel-heading">
        <div>
          <h2>Sales without purchase allocation</h2>
          <p class="muted">Historical invoices or unallocated quantities. Cost and profit are intentionally not estimated.</p>
        </div>
        <strong><?= pl_money($unallocatedSales) ?> sales value</strong>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Bill no.</th>
              <th>Date</th>
              <th>Customer</th>
              <th>Item description</th>
              <th>Invoice qty</th>
              <th>Allocated qty</th>
              <th>Cost status</th>
              <th>Unallocated sales value</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$unallocated): ?><tr>
                <td colspan="8" class="empty">All invoice quantities in this date range have allocations.</td>
              </tr><?php endif; ?>
            <?php foreach ($unallocated as $u): ?>
              <tr>
                <td><?= e($u['bill_no']) ?></td>
                <td><?= e($u['invoice_date']) ?></td>
                <td><?= e($u['bill_to']) ?></td>
                <td><?= e($u['description']) ?></td>
                <td><?= number_format((float)$u['qty'], 3) ?></td>
                <td><?= number_format((float)$u['allocated_qty'], 3) ?></td>
                <td><span class="tag warning">Cost unavailable</span></td>
                <td><?= pl_money($u['unallocated_sales_value']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <p class="footnote">Reports are based on invoice date and allocated quantities. Expenses are based on expense date. Unallocated historical sales are excluded from gross and net profit because their cost is unknown.</p>
  </main>
</body>

</html>