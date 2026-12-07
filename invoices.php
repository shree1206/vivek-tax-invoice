<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';

// Pagination settings
$perPage = 25;
$page = max(1, (int) ($_GET['page'] ?? 1));

// Get total invoice count
$totalInvoices = (int) $pdo->query("SELECT COUNT(*) FROM invoices")->fetchColumn();

$totalPages = (int) ceil($totalInvoices / $perPage);

// Prevent invalid page numbers
if ($totalPages > 0 && $page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

// Fetch only current page invoices
$sql = "SELECT i.*,
        COALESCE(
            (SELECT SUM(p.amount)
             FROM payments p
             WHERE p.invoice_id = i.id), 0
        ) paid
        FROM invoices i
        ORDER BY i.id DESC
        LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$rows = $stmt->fetchAll();

$co = company($pdo);

// Pagination range
$startRecord = $totalInvoices > 0 ? $offset + 1 : 0;
$endRecord = min($offset + $perPage, $totalInvoices);

// Helper for pagination links
function paginationUrl($page)
{
    return '?' . http_build_query(['page' => $page]);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <title>Invoices | <?= h($co['business_name']) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .pagination {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 20px;
        }

        .pagination-info {
            font-size: 13px;
            color: #666;
        }

        .pagination-links {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
        }

        .pagination-links a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            height: 36px;
            padding: 0 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            text-decoration: none;
            color: #333;
            font-size: 13px;
            background: #fff;
        }

        .pagination-links a.active {
            background: #222;
            color: #fff;
            border-color: #222;
        }

        .pagination-links a.disabled {
            pointer-events: none;
            opacity: 0.4;
        }

        .pagination-links a:hover:not(.active):not(.disabled) {
            background: #f2f2f2;
        }

        @media(max-width: 600px) {
            .pagination {
                justify-content: center;
            }

            .pagination-info {
                width: 100%;
                text-align: center;
            }

            .pagination-links {
                justify-content: center;
            }
        }
    </style>
</head>

<body>

    <header class="topbar">

        <a class="brand-mark" href="index.php">VE</a>

        <div>
            <strong><?= h($co['business_name']) ?></strong>
            <span>Invoice management</span>
        </div>

        <nav class="top-actions nav-links">

            <a class="btn btn-light" href="index.php">New invoice</a>

            <a class="btn btn-light" href="reports.php">Reports</a>

            <a class="btn btn-light" href="customers.php">Customers</a>

            <a class="btn btn-light" href="settings.php">Settings</a>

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
                <p class="eyebrow">BILLING RECORDS</p>

                <h1>Saved invoices</h1>

                <p class="muted">
                    Search, edit, share or delete invoices.
                </p>
            </div>

        </section>

        <section class="panel">

            <input id="invoiceSearch" class="search-input" placeholder="Search bill number or customer…">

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

                            $due = max(
                                0,
                                (float) $r['grand_total'] - (float) $r['paid']
                            );

                            ?>

                            <tr data-search="<?= h(strtolower($r['bill_no'] . ' ' . $r['bill_to'])) ?>">

                                <td>
                                    <b><?= h($r['bill_no']) ?></b>
                                </td>

                                <td><?= h($r['bill_to']) ?></td>

                                <td>
                                    <?= h(date('d-m-Y', strtotime($r['invoice_date']))) ?>
                                </td>

                                <td>₹ <?= money($r['grand_total']) ?></td>

                                <td>₹ <?= money($r['paid']) ?></td>

                                <td>₹ <?= money($due) ?></td>

                                <td class="action-cell">

                                    <a class="text-link" href="invoice.php?id=<?= $r['id'] ?>">
                                        View
                                    </a>

                                    <a class="text-link" href="index.php?edit=<?= $r['id'] ?>">
                                        Edit
                                    </a>

                                    <!-- <button class="link-danger delete-invoice" data-id="<?= $r['id'] ?>">
                                        Delete
                                    </button> -->

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$rows): ?>

                            <tr>
                                <td colspan="7" class="empty">
                                    No invoices found.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- Pagination -->

            <?php if ($totalInvoices > 0): ?>

                <div class="pagination">

                    <div class="pagination-info">

                        Showing
                        <strong><?= $startRecord ?></strong>
                        -
                        <strong><?= $endRecord ?></strong>
                        of
                        <strong><?= $totalInvoices ?></strong>
                        invoices

                    </div>

                    <div class="pagination-links">

                        <!-- Previous -->

                        <a href="<?= h(paginationUrl(max(1, $page - 1))) ?>" class="<?= $page <= 1 ? 'disabled' : '' ?>">
                            &laquo; Prev
                        </a>

                        <!-- Page Numbers -->

                        <?php

                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);

                        if ($startPage > 1):

                            ?>

                            <a href="<?= h(paginationUrl(1)) ?>">1</a>

                            <?php if ($startPage > 2): ?>
                                <span>...</span>
                            <?php endif; ?>

                        <?php endif; ?>

                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                            <a href="<?= h(paginationUrl($i)) ?>" class="<?= $page == $i ? 'active' : '' ?>">
                                <?= $i ?>
                            </a>

                        <?php endfor; ?>

                        <?php if ($endPage < $totalPages): ?>

                            <?php if ($endPage < $totalPages - 1): ?>
                                <span>...</span>
                            <?php endif; ?>

                            <a href="<?= h(paginationUrl($totalPages)) ?>">
                                <?= $totalPages ?>
                            </a>

                        <?php endif; ?>

                        <!-- Next -->

                        <a href="<?= h(paginationUrl(min($totalPages, $page + 1))) ?>"
                            class="<?= $page >= $totalPages ? 'disabled' : '' ?>">
                            Next &raquo;
                        </a>

                    </div>

                </div>

            <?php endif; ?>

        </section>

    </main>

    <script>

        // Existing invoice search functionality
        document.getElementById('invoiceSearch').addEventListener('input', e => {

            let v = e.target.value.toLowerCase();

            document.querySelectorAll('#invoiceRows tr[data-search]').forEach(r => {
                r.hidden = !r.dataset.search.includes(v);
            });

        });

        // Existing delete invoice functionality
        document.querySelectorAll('.delete-invoice').forEach(b =>

            b.addEventListener('click', async () => {

                if (!confirm('Delete this invoice? This cannot be undone.')) return;

                let r = await fetch('api/delete_invoice.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        id: b.dataset.id
                    })
                });

                let j = await r.json();

                if (!r.ok || !j.success) {
                    alert(j.message || 'Delete failed');
                    return;
                }

                b.closest('tr').remove();

            })

        );

    </script>

</body>

</html>