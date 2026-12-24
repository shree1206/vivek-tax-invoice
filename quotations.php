<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$co = company($pdo);
$q = $pdo->query("SELECT q.*,COALESCE(c.name,q.bill_to) customer_name FROM quotations q LEFT JOIN customers c ON c.id=q.customer_id ORDER BY q.quotation_date DESC,q.id DESC");
$rows = $q->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Quotations | <?= h($co['business_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Quotation management</span></div>
        <nav class="top-actions nav-links"><a class="btn btn-light" href="index.php">Home</a></nav>
    </header>
    <main class="container">
        <section class="page-heading">
            <div>
                <p class="eyebrow">SALES MANAGEMENT</p>
                <h1>Quotations / Estimates</h1>
                <p class="muted">Prepare estimates before invoicing. Quotations do not reserve or deduct inventory.</p>
            </div><a class="btn btn-primary" href="quotation_form.php">＋ Create quotation</a>
        </section>
        <section class="panel">
            <div class="panel-title">
                <div><span class="step">01</span>
                    <h2>Quotation history</h2>
                </div>
            </div><input id="quoteSearch" class="search-input" placeholder="Search quotation number / customer / status">
            <div class="table-wrap">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Quotation No.</th>
                            <th>Customer</th>
                            <th>Valid Until</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="quoteRows">
                        <?php foreach ($rows as $r): ?><tr data-search="<?= h(strtolower($r['quotation_no'] . ' ' . $r['customer_name'] . ' ' . $r['status'])) ?>">
                                <td><?= h(date('d-m-Y', strtotime($r['quotation_date']))) ?></td>
                                <td><b><?= h($r['quotation_no']) ?></b></td>
                                <td><?= h($r['customer_name']) ?></td>
                                <td><?= $r['valid_until'] ? h(date('d-m-Y', strtotime($r['valid_until']))) : '—' ?></td>
                                <td>₹ <?= money($r['grand_total']) ?></td>
                                <td><?= h(ucfirst($r['status'])) ?></td>
                                <td>
                                    <a class="text-link" href="quotation_view.php?id=<?= $r['id'] ?>">View</a>
                                    ·
                                    <?php if ($r['status'] !== 'converted'): ?>
                                        <a class="text-link" href="quotation_form.php?id=<?= $r['id'] ?>">Edit</a>
                                        ·
                                        <button
                                            type="button"
                                            class="text-link delete-quotation"
                                            data-id="<?= (int)$r['id'] ?>"
                                            style="border:0;background:none;color:#dc2626;cursor:pointer;">
                                            Delete
                                        </button>
                                    <?php else: ?>
                                        <a class="text-link" href="invoice.php?id=<?= (int)$r['converted_invoice_id'] ?>">Invoice</a>
                                    <?php endif; ?>
                                </td>
                            </tr><?php endforeach; ?>
                        <?php if (!$rows): ?><tr>
                                <td colspan="7" class="empty">No quotations yet. Create your first quotation.</td>
                            </tr><?php endif; ?></tbody>
                </table>
            </div>
        </section>
    </main>
    <script>
        document.getElementById('quoteSearch').addEventListener('input', e => {
            const v = e.target.value.toLowerCase();
            document.querySelectorAll('#quoteRows tr[data-search]').forEach(r => r.hidden = !r.dataset.search.includes(v));
        });

        document.querySelectorAll('.delete-quotation').forEach(btn => {
            btn.addEventListener('click', async function() {

                const id = this.dataset.id;

                if (!confirm('Are you sure you want to delete this quotation? This action cannot be undone.')) {
                    return;
                }

                this.disabled = true;
                this.textContent = 'Deleting...';

                try {
                    const response = await fetch('api/delete_quotation.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            id: id
                        })
                    });

                    const result = await response.json();

                    if (!response.ok || !result.success) {
                        throw new Error(result.message || 'Unable to delete quotation.');
                    }

                    this.closest('tr').remove();

                } catch (error) {
                    alert(error.message);
                    this.disabled = false;
                    this.textContent = 'Delete';
                }
            });
        });
    </script>
</body>

</html>