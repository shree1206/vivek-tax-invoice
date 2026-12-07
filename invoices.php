<?php require_once __DIR__ . '/includes/functions.php';
$rows = $pdo->query("SELECT i.*,COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id=i.id),0) paid FROM invoices i ORDER BY i.id DESC LIMIT 500")->fetchAll();
$co = company($pdo); ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Invoices | <?= h($co['business_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Invoice management</span></div>
        <nav class="top-actions nav-links"><a class="btn btn-light" href="index.php">New invoice</a><a
                class="btn btn-light" href="reports.php">Reports</a><a class="btn btn-light"
                href="customers.php">Customers</a><a class="btn btn-light" href="settings.php">Settings</a></nav>
    </header>
    <main class="container">
        <section class="page-heading">
            <div>
                <p class="eyebrow">BILLING RECORDS</p>
                <h1>Saved invoices</h1>
                <p class="muted">Search, edit, share or delete invoices.</p>
            </div>
        </section>
        <section class="panel"><input id="invoiceSearch" class="search-input"
                placeholder="Search bill number or customer…">
            <div class="table-wrap">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Bill No.</th>
                            <th>Customer</th>
                            <th>Date</th>
                            <th>Total</th>
                            <th>Paid</th>
                            <th>Due</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="invoiceRows">
                        <?php foreach ($rows as $r):
                            $due = max(0, (float) $r['grand_total'] - (float) $r['paid']); ?>
                            <tr data-search="<?= h(strtolower($r['bill_no'] . ' ' . $r['bill_to'])) ?>">
                                <td><b><?= h($r['bill_no']) ?></b></td>
                                <td><?= h($r['bill_to']) ?></td>
                                <td><?= h(date('d-m-Y', strtotime($r['invoice_date']))) ?></td>
                                <td>₹ <?= money($r['grand_total']) ?></td>
                                <td>₹ <?= money($r['paid']) ?></td>
                                <td>₹ <?= money($due) ?></td>
                                <td class="action-cell"><a class="text-link" href="invoice.php?id=<?= $r['id'] ?>">View</a><a
                                        class="text-link" href="index.php?edit=<?= $r['id'] ?>">Edit</a><button
                                        class="link-danger delete-invoice" data-id="<?= $r['id'] ?>">Delete</button></td>
                            </tr><?php endforeach; ?><?php if (!$rows): ?>
                            <tr>
                                <td colspan="7" class="empty">No invoices found.</td>
                            </tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
    <script>
        document.getElementById('invoiceSearch').addEventListener('input', e => { let v = e.target.value.toLowerCase(); document.querySelectorAll('#invoiceRows tr[data-search]').forEach(r => r.hidden = !r.dataset.search.includes(v)); }); document.querySelectorAll('.delete-invoice').forEach(b => b.addEventListener('click', async () => { if (!confirm('Delete this invoice? This cannot be undone.')) return; let r = await fetch('api/delete_invoice.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: b.dataset.id }) }), j = await r.json(); if (!r.ok || !j.success) { alert(j.message || 'Delete failed'); return; } b.closest('tr').remove(); }));</script>
</body>

</html>