<?php require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$id = (int) ($_GET['id'] ?? 0);
$q = $pdo->prepare('SELECT * FROM customers WHERE id=?');
$q->execute([$id]);
$c = $q->fetch();
if (!$c) {
    http_response_code(404);
    exit('Customer not found.');
}
$q = $pdo->prepare('SELECT i.id,i.bill_no,i.invoice_date,i.grand_total,COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id=i.id),0) paid FROM invoices i WHERE i.customer_id=? ORDER BY i.invoice_date,i.id');
$q->execute([$id]);
$invoices = $q->fetchAll();
$q = $pdo->prepare('SELECT p.*,i.bill_no FROM payments p LEFT JOIN invoices i ON i.id=p.invoice_id WHERE p.customer_id=? ORDER BY p.payment_date,p.id');
$q->execute([$id]);
$payments = $q->fetchAll();
$sales = array_sum(array_column($invoices, 'grand_total'));
$received = array_sum(array_column($payments, 'amount'));
$balance = (float) $c['opening_balance'] + $sales - $received;
$co = company($pdo); ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Ledger - <?= h($c['name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Customer ledger</span></div>
        <nav class="top-actions nav-links"><a class="btn btn-light" href="customers.php">All customers</a><a
                class="btn btn-light" href="index.php">New invoice</a>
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
                <p class="eyebrow">CUSTOMER LEDGER</p>
                <h1><?= h($c['name']) ?></h1>
                <p class="muted"><?= h($c['phone']) ?> · <?= h($c['gstin']) ?></p>
            </div>
        </section>
        <div class="stats-grid">
            <div class="stat-card"><span>Opening balance</span><b>₹ <?= money($c['opening_balance']) ?></b></div>
            <div class="stat-card"><span>Total invoices</span><b>₹ <?= money($sales) ?></b></div>
            <div class="stat-card"><span>Total received</span><b>₹ <?= money($received) ?></b></div>
            <div class="stat-card"><span>Outstanding balance</span><b>₹ <?= money($balance) ?></b></div>
        </div>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">＋</span>
                    <h2>Record payment / receipt</h2>
                </div>
            </div>
            <form id="paymentForm" class="form-grid"><input type="hidden" name="customer_id" value="<?= $id ?>"><label
                    class="field">Against invoice<select name="invoice_id">
                        <option value="">Unallocated / on account</option>
                        <?php foreach ($invoices as $inv):
                            $due = max(0, (float) $inv['grand_total'] - (float) $inv['paid']);
                            if ($due > 0): ?>
                                <option value="<?= $inv['id'] ?>"><?= h($inv['bill_no']) ?> · Due ₹<?= money($due) ?></option>
                            <?php endif; endforeach; ?>
                    </select></label><label class="field">Payment date<input type="date" name="payment_date"
                        value="<?= date('Y-m-d') ?>" required></label><label class="field">Amount (₹)<input
                        type="number" name="amount" step="0.01" min="0.01" required></label><label class="field">Payment
                    method<select name="method">
                        <option>Cash</option>
                        <option>UPI</option>
                        <option>Bank Transfer</option>
                        <option>Cheque</option>
                        <option>Other</option>
                    </select></label><label class="field">Reference / UTR<input name="reference_no"></label><label
                    class="field">Notes<input name="notes"></label>
                <div><button class="btn btn-primary" type="submit">Save payment</button></div>
            </form>
            <div id="paymentMsg" class="message"></div>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">01</span>
                    <h2>Invoice history</h2>
                </div>
            </div>
            <div class="table-wrap">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Invoice</th>
                            <th>Invoice total</th>
                            <th>Received</th>
                            <th>Due</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($invoices as $v): ?>
                            <tr>
                                <td><?= h(date('d-m-Y', strtotime($v['invoice_date']))) ?></td>
                                <td><?= h($v['bill_no']) ?></td>
                                <td>₹ <?= money($v['grand_total']) ?></td>
                                <td>₹ <?= money($v['paid']) ?></td>
                                <td>₹ <?= money(max(0, $v['grand_total'] - $v['paid'])) ?></td>
                                <td><a class="text-link" href="invoice.php?id=<?= $v['id'] ?>">View</a></td>
                            </tr><?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">02</span>
                    <h2>Payment history</h2>
                </div>
            </div>
            <div class="table-wrap">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Receipt amount</th>
                            <th>Method</th>
                            <th>Against invoice</th>
                            <th>Reference</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($payments as $p): ?>
                            <tr>
                                <td><?= h(date('d-m-Y', strtotime($p['payment_date']))) ?></td>
                                <td>₹ <?= money($p['amount']) ?></td>
                                <td><?= h($p['method']) ?></td>
                                <td><?= h($p['bill_no'] ?: 'On account') ?></td>
                                <td><?= h($p['reference_no']) ?></td>
                                <td><?= h($p['notes']) ?></td>
                            </tr><?php endforeach; ?><?php if (!$payments): ?>
                            <tr>
                                <td colspan="6" class="empty">No payments recorded.</td>
                            </tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
    <script>document.getElementById('paymentForm').addEventListener('submit', async e => { e.preventDefault(); let d = Object.fromEntries(new FormData(e.target).entries()), r = await fetch('api/add_payment.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) }), j = await r.json(), m = document.getElementById('paymentMsg'); m.className = 'message ' + (j.success ? 'success' : 'error'); m.textContent = j.message; if (j.success) setTimeout(() => location.reload(), 700); });</script>
</body>

</html>