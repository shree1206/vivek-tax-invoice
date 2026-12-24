<?php require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$co = company($pdo); ?><!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Company Settings</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Company settings</span></div>
        <nav class="top-actions nav-links"><a class="btn btn-light" href="index.php">New invoice</a><a
                class="btn btn-light" href="invoices.php">Invoices</a><a class="btn btn-light"
                href="reports.php">Reports</a><a class="btn btn-light" href="customers.php">Customers</a><a class="btn btn-light" href="backup.php">Database backup</a>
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
                <p class="eyebrow">CONFIGURATION</p>
                <h1>Company settings</h1>
                <p class="muted">Changes here will automatically appear on future invoice printouts.</p>
            </div>
        </section>
        <section class="panel">
            <form id="settingsForm" class="form-grid"><label class="field span-2">Business name<input
                        name="business_name" required value="<?= h($co['business_name']) ?>"></label><label
                    class="field">GSTIN<input name="gstin" maxlength="15" required
                        value="<?= h($co['gstin']) ?>"></label><label class="field span-2">Business address<input
                        name="address" required value="<?= h($co['address']) ?>"></label><label class="field">Mobile
                    number<input name="phone" required value="<?= h($co['phone']) ?>"></label><label
                    class="field span-2">Dealer / business line<input name="dealer_line"
                        value="<?= h($co['dealer_line']) ?>"></label><label class="field">State code<input
                        name="state_code" maxlength="5" value="<?= h($co['state_code']) ?>"></label><label
                    class="field">Invoice prefix<input name="invoice_prefix" maxlength="12" required
                        value="<?= h($co['invoice_prefix']) ?>"></label><label class="field span-2">Public website base
                    URL <input name="public_base_url" placeholder="https://yourdomain.com/vivek-tax-invoice"
                        value="<?= h($co['public_base_url']) ?>"><small>Set this to your live website URL for WhatsApp
                        invoice links. A localhost URL will not open for customers.</small></label>
                <div class="span-2"><button class="btn btn-primary" type="submit">Save company settings</button></div>
            </form>
            <div id="settingsMsg" class="message"></div>
        </section>
        <section class="panel">
            <h2>Automatic invoice numbering</h2>
            <p class="muted">Invoices use a sequence such as <b>VE/2026-27/0001</b>. The sequence is allocated inside a
                database transaction and the bill number has a unique database constraint to prevent duplicates.</p>
        </section>
    </main>
    <script>document.getElementById('settingsForm').addEventListener('submit', async e => { e.preventDefault(); let d = Object.fromEntries(new FormData(e.target).entries()), r = await fetch('api/save_settings.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) }), j = await r.json(), m = document.getElementById('settingsMsg'); m.className = 'message ' + (j.success ? 'success' : 'error'); m.textContent = j.message; });</script>
</body>

</html>