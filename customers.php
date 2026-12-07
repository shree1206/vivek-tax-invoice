<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$co = company($pdo);
$rows = $pdo->query("SELECT c.*,COALESCE((SELECT SUM(i.grand_total) FROM invoices i WHERE i.customer_id=c.id),0) sales,COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.customer_id=c.id),0) received FROM customers c ORDER BY c.name")->fetchAll(); ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Customers & Ledger</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Customers & ledger</span></div>
        <nav class="top-actions nav-links"><a class="btn btn-light" href="index.php">New invoice</a><a
                class="btn btn-light" href="invoices.php">Invoices</a><a class="btn btn-light"
                href="reports.php">Reports</a><a class="btn btn-light" href="settings.php">Settings</a>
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
                <p class="eyebrow">CUSTOMER ACCOUNTS</p>
                <h1>Customers & outstanding</h1>
                <p class="muted">Each customer ledger shows invoices, receipts and running balance.</p>
            </div>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">＋</span>
                    <h2>Add customer / opening balance</h2>
                </div>
            </div>
            <form id="customerForm" class="form-grid"><label class="field">Customer name<input name="name"
                        required></label><label class="field">Phone / WhatsApp<input name="phone"></label><label
                    class="field">GSTIN<input name="gstin" maxlength="15"></label><label
                    class="field span-2">Address<input name="address"></label><label class="field">Opening balance
                    (₹)<input name="opening_balance" type="number" step="0.01" value="0"></label>
                <div><button class="btn btn-primary" type="submit">Save customer</button></div>
            </form>
            <div id="customerMsg" class="message"></div>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">01</span>
                    <h2>Customer list</h2>
                </div>
            </div><input id="customerSearch" class="search-input" placeholder="Search customer / phone">
            <div class="table-wrap">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Phone</th>
                            <th>Opening</th>
                            <th>Invoices</th>
                            <th>Payments</th>
                            <th>Balance due</th>
                            <th>Ledger</th>
                        </tr>
                    </thead>
                    <tbody id="customerRows">
                        <?php foreach ($rows as $r):
                            $balance = (float) $r['opening_balance'] + (float) $r['sales'] - (float) $r['received']; ?>
                            <tr data-search="<?= h(strtolower($r['name'] . ' ' . $r['phone'])) ?>">
                                <td><b><?= h($r['name']) ?></b></td>
                                <td><?= h($r['phone']) ?></td>
                                <td>₹ <?= money($r['opening_balance']) ?></td>
                                <td>₹ <?= money($r['sales']) ?></td>
                                <td>₹ <?= money($r['received']) ?></td>
                                <td><b>₹ <?= money($balance) ?></b></td>
                                <td><a class="text-link" href="customer.php?id=<?= $r['id'] ?>">Open ledger ↗</a></td>
                            </tr><?php endforeach; ?><?php if (!$rows): ?>
                            <tr>
                                <td colspan="7" class="empty">No customers yet. They will also be added automatically when
                                    invoices are created.</td>
                            </tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
    <script>
        document.getElementById('customerSearch').addEventListener('input', e => { let v = e.target.value.toLowerCase(); document.querySelectorAll('#customerRows tr[data-search]').forEach(r => r.hidden = !r.dataset.search.includes(v)); }); document.getElementById('customerForm').addEventListener('submit', async e => { e.preventDefault(); let d = Object.fromEntries(new FormData(e.target).entries()), r = await fetch('api/save_customer.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) }), j = await r.json(); let m = document.getElementById('customerMsg'); m.className = 'message ' + (j.success ? 'success' : 'error'); m.textContent = j.message; if (j.success) setTimeout(() => location.reload(), 700); });</script>
</body>

</html>