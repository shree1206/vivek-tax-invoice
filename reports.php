<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$co = company($pdo);
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-t');
$q = $pdo->prepare("SELECT COUNT(*) invoice_count,COALESCE(SUM(subtotal),0) subtotal,COALESCE(SUM(taxable),0) taxable,COALESCE(SUM(cgst),0) cgst,COALESCE(SUM(sgst),0) sgst,COALESCE(SUM(igst),0) igst,COALESCE(SUM(grand_total),0) sales FROM invoices WHERE invoice_date BETWEEN ? AND ?");
$q->execute([$from, $to]);
$sum = $q->fetch();
$p = $pdo->prepare('SELECT COALESCE(SUM(amount),0) paid FROM payments WHERE payment_date BETWEEN ? AND ?');
$p->execute([$from, $to]);
$paid = (float) $p->fetchColumn();
$outstanding = (float) $pdo->query('SELECT COALESCE(SUM(i.grand_total-COALESCE(p.paid,0)),0) FROM invoices i LEFT JOIN (SELECT invoice_id,SUM(amount) paid FROM payments WHERE invoice_id IS NOT NULL GROUP BY invoice_id) p ON p.invoice_id=i.id')->fetchColumn();
$m = $pdo->prepare("SELECT DATE_FORMAT(invoice_date,'%Y-%m') month_key,DATE_FORMAT(invoice_date,'%b %Y') month_label,COUNT(*) invoices,SUM(taxable) taxable,SUM(cgst) cgst,SUM(sgst) sgst,SUM(igst) igst,SUM(grand_total) sales FROM invoices WHERE invoice_date>=DATE_SUB(CURDATE(),INTERVAL 11 MONTH) GROUP BY DATE_FORMAT(invoice_date,'%Y-%m') ORDER BY month_key");
$m->execute();
$months = $m->fetchAll();
$max = max([1, ...array_map(fn($x) => (float) $x['sales'], $months)]); ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Sales & GST Reports</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Sales & GST reports</span></div>
        <nav class="top-actions nav-links"><a class="btn btn-light" href="index.php">New invoice</a><a
                class="btn btn-light" href="invoices.php">Invoices</a><a class="btn btn-light"
                href="customers.php">Customers</a><a class="btn btn-light" href="settings.php">Settings</a>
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
                <p class="eyebrow">BUSINESS OVERVIEW</p>
                <h1>Sales & GST reports</h1>
                <p class="muted">Track sales, tax collected and receipts for a selected period.</p>
            </div>
        </section>
        <section class="panel">
            <form class="report-filter"><label class="field">From<input type="date" name="from"
                        value="<?= h($from) ?>"></label><label class="field">To<input type="date" name="to"
                        value="<?= h($to) ?>"></label>
                <div>
                    <button class="btn btn-primary">Apply filters</button>
                    <a class="btn btn-outline"
                        href="export_report.php?from=<?= h(urlencode($from)) ?>&to=<?= h(urlencode($to)) ?>">Export
                        CSV</a>
                    <a class="btn btn-outline"
                        href="sales_report_pdf.php?from=<?= h(urlencode($from)) ?>&to=<?= h(urlencode($to)) ?>">Download
                        PDF </a>
                </div>
            </form>
        </section>
        <div class="stats-grid">
            <div class="stat-card"><span>Invoices in period</span><b><?= number_format($sum['invoice_count']) ?></b>
            </div>
            <div class="stat-card"><span>Sales total</span><b>₹ <?= money($sum['sales']) ?></b></div>
            <div class="stat-card"><span>Taxable value</span><b>₹ <?= money($sum['taxable']) ?></b></div>
            <div class="stat-card"><span>Payments received in period</span><b>₹ <?= money($paid) ?></b></div>
        </div>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">01</span>
                    <h2>GST summary</h2>
                </div>
            </div>
            <div class="report-grid">
                <div class="report-metric"><span>CGST</span><b>₹ <?= money($sum['cgst']) ?></b></div>
                <div class="report-metric"><span>SGST</span><b>₹ <?= money($sum['sgst']) ?></b></div>
                <div class="report-metric"><span>IGST</span><b>₹ <?= money($sum['igst']) ?></b></div>
                <div class="report-metric"><span>Total GST</span><b>₹
                        <?= money($sum['cgst'] + $sum['sgst'] + $sum['igst']) ?></b></div>
            </div>
            <p class="rounding-note">GST totals are based on saved invoices dated within the selected period. Payments
                are reported by payment date; invoice sales and tax are reported by invoice date.</p>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">02</span>
                    <h2>Monthly sales – last 12 months</h2>
                </div>
            </div><?php if (!$months): ?>
                <p class="muted">No invoices in the last 12 months.</p><?php endif; ?><?php foreach ($months as $r): ?>
                <div class="bar-row"><span><?= h($r['month_label']) ?></span>
                    <div class="bar-track"><i style="width:<?= round((float) $r['sales'] / $max * 100, 1) ?>%"></i></div>
                    <b>₹
                        <?= money($r['sales']) ?></b>
                </div><?php endforeach; ?>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">03</span>
                    <h2>Current outstanding across all invoices</h2>
                </div>
            </div>
            <div class="big-number">₹ <?= money($outstanding) ?></div>
            <p class="muted">Outstanding is calculated from all invoices less payments allocated to each invoice.
                On-account customer receipts are not automatically allocated to invoices.</p>
        </section>
    </main>
</body>

</html>