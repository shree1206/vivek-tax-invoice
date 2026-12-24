<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$co = company($pdo);
$id = (int)($_GET['id'] ?? 0);
$s = $pdo->prepare('SELECT * FROM quotations WHERE id=?');
$s->execute([$id]);
$q = $s->fetch(PDO::FETCH_ASSOC);
if (!$q) {
    http_response_code(404);
    exit('Quotation not found.');
}
$s = $pdo->prepare('SELECT * FROM quotation_items WHERE quotation_id=? ORDER BY id');
$s->execute([$id]);
$items = $s->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= h($q['quotation_no']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .quote-paper {
            background: #fff;
            padding: 28px;
            border: 1px solid #e5e7eb;
            border-radius: 12px
        }

        .quote-head {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            border-bottom: 2px solid #222;
            padding-bottom: 18px
        }

        .quote-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 24px
        }

        .quote-table th,
        .quote-table td {
            border: 1px solid #ddd;
            padding: 10px;
            text-align: left
        }

        .quote-table th {
            background: #f5f6f8
        }

        .quote-total {
            max-width: 360px;
            margin: 20px 0 0 auto
        }

        .quote-total div {
            display: flex;
            justify-content: space-between;
            padding: 6px
        }

        .print-only {
            display: none
        }

        @media print {

            .topbar,
            .page-heading,
            .no-print {
                display: none !important
            }

            body {
                background: white
            }

            .container {
                max-width: none;
                margin: 0;
                padding: 0
            }

            .quote-paper {
                border: 0;
                border-radius: 0;
                padding: 0
            }

            .print-only {
                display: block
            }
        }
    </style>
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Quotation</span></div>
        <nav class="top-actions nav-links"><a class="btn btn-light" href="quotations.php">All quotations</a><a class="btn btn-light" href="quotation_form.php?id=<?= $id ?>">Edit</a><button class="btn btn-light" onclick="window.print()">Print / PDF</button></nav>
    </header>
    <main class="container">
        <section class="page-heading">
            <div>
                <p class="eyebrow">QUOTATION</p>
                <h1><?= h($q['quotation_no']) ?></h1>
                <p class="muted">Status: <?= h(ucfirst($q['status'])) ?></p>
            </div>
        </section>

        <!-- Private internal estimate: excluded from quotation print/PDF. -->
        <section class="no-print" style="margin:0 0 18px">
            <button type="button" class="btn btn-primary" id="calculateQuotationProfit">
                Calculate Profit
            </button>
            <span id="quotationProfitStatus" style="margin-left:10px;color:#64748b"></span>
            <div id="quotationProfitResult" hidden style="margin-top:14px;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:18px">
                <h3 style="margin:0 0 14px">Internal profit estimate</h3>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
                    <div><small style="display:block;color:#64748b">Quotation grand total</small><strong id="qpSales" style="font-size:1.2rem"></strong></div>
                    <div><small style="display:block;color:#64748b">Product cost (Total final rate)</small><strong id="qpCost" style="font-size:1.2rem"></strong></div>
                    <div><small style="display:block;color:#64748b">Estimated profit</small><strong id="qpProfit" style="font-size:1.2rem"></strong></div>
                    <div><small style="display:block;color:#64748b">Profit margin</small><strong id="qpMargin" style="font-size:1.2rem"></strong></div>
                </div>
                <div id="qpWarnings" style="margin-top:12px;color:#92400e"></div>
                <div style="margin-top:14px;overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr>
                            <th style="text-align:left;padding:8px;border-bottom:1px solid #ddd">Product</th>
                            <th style="text-align:right;padding:8px;border-bottom:1px solid #ddd">Qty</th>
                            <th style="text-align:right;padding:8px;border-bottom:1px solid #ddd">Cost per unit</th>
                            <th style="text-align:right;padding:8px;border-bottom:1px solid #ddd">Total cost</th>
                        </tr></thead>
                        <tbody id="qpBreakdown"></tbody>
                    </table>
                </div>
                <small style="display:block;color:#64748b;margin-top:10px">Internal estimate only. This is not shown on the quotation print/PDF. Cost uses the product master value displayed in Products → Total final rate (for regular products, Final rate).</small>
            </div>
        </section>

        <section class="quote-paper">
            <div class="quote-head">
                <div>
                    <h2><?= h($co['business_name']) ?></h2>
                    <p><?= h($co['address']) ?></p>
                    <p>GSTIN: <?= h($co['gstin']) ?> · Phone: <?= h($co['phone']) ?></p>
                </div>
                <div>
                    <h2>QUOTATION</h2>
                    <p><b>No:</b> <?= h($q['quotation_no']) ?></p>
                    <p><b>Date:</b> <?= h(date('d-m-Y', strtotime($q['quotation_date']))) ?></p>
                    <p><b>Valid until:</b> <?= $q['valid_until'] ? h(date('d-m-Y', strtotime($q['valid_until']))) : '—' ?></p>
                </div>
            </div>
            <div style="margin-top:22px"><b>Quotation To</b>
                <p><?= h($q['bill_to']) ?></p>
                <p><?= h($q['customer_address']) ?></p>
                <p><?= h($q['customer_phone']) ?> · <?= h($q['customer_gstin']) ?></p>
            </div>
            <div class="table-wrap">
                <table class="quote-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Description</th>
                            <th>Unit</th>
                            <th>Qty</th>
                            <th>Rate</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($items as $i => $it): ?><tr>
                                <td><?= $i + 1 ?></td>
                                <td><?= h($it['description']) ?></td>
                                <td><?= h($it['unit']) ?></td>
                                <td><?= h($it['qty']) ?></td>
                                <td>₹ <?= money($it['rate']) ?></td>
                                <td>₹ <?= money($it['amount']) ?></td>
                            </tr><?php endforeach; ?></tbody>
                </table>
            </div>
            <div class="quote-total">
                <div><span>Subtotal</span><b>₹ <?= money($q['subtotal']) ?></b></div>
                <div><span>Taxable</span><b>₹ <?= money($q['taxable']) ?></b></div><?php if ($q['tax_type'] === 'inter'): ?><div><span>IGST (<?= $q['gst_rate'] ?>%)</span><b>₹ <?= money($q['igst']) ?></b></div><?php else: ?><div><span>CGST (<?= number_format($q['gst_rate'] / 2, 2) ?>%)</span><b>₹ <?= money($q['cgst']) ?></b></div>
                    <div><span>SGST (<?= number_format($q['gst_rate'] / 2, 2) ?>%)</span><b>₹ <?= money($q['sgst']) ?></b></div><?php endif; ?><div style="border-top:2px solid #222;font-size:1.15em"><strong>Grand total</strong><strong>₹ <?= money($q['grand_total']) ?></strong></div>
            </div><?php if ($q['notes']): ?><div style="margin-top:28px"><b>Notes / Terms</b>
                    <p><?= nl2br(h($q['notes'])) ?></p>
                </div><?php endif; ?><p style="margin-top:30px;color:#666;font-size:12px">This is a quotation / estimate, not a tax invoice. Prices and availability are subject to confirmation. Stock is not reserved by this quotation.</p>
        </section>
    </main>
    <script>
        (() => {
            const button = document.getElementById('calculateQuotationProfit');
            if (!button) return;
            const quoteId = <?= (int)$id ?>;
            const fmt = value => '₹' + Number(value || 0).toLocaleString('en-IN', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
            button.addEventListener('click', async () => {
                const status = document.getElementById('quotationProfitStatus');
                const result = document.getElementById('quotationProfitResult');
                button.disabled = true;
                status.textContent = 'Calculating…';
                try {
                    const response = await fetch('api/quotation_profit.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({quotation_id: quoteId})
                    });
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message || 'Unable to calculate profit.');
                    document.getElementById('qpSales').textContent = fmt(data.sales_value);
                    document.getElementById('qpCost').textContent = fmt(data.purchase_cost);
                    document.getElementById('qpProfit').textContent = fmt(data.profit);
                    document.getElementById('qpProfit').style.color = Number(data.profit) >= 0 ? '#15803d' : '#b91c1c';
                    document.getElementById('qpMargin').textContent = Number(data.margin).toFixed(2) + '%';
                    const warnings = document.getElementById('qpWarnings');
                    warnings.textContent = (data.warnings || []).join(' ');
                    const tbody = document.getElementById('qpBreakdown');
                    tbody.replaceChildren();
                    (data.items || []).forEach(item => {
                        const tr = document.createElement('tr');
                        [item.description, Number(item.qty).toLocaleString('en-IN'), fmt(item.unit_cost), fmt(item.total_cost)].forEach((value, index) => {
                            const td = document.createElement('td');
                            td.textContent = value;
                            td.style.padding = '8px';
                            td.style.borderBottom = '1px solid #eee';
                            if (index > 0) td.style.textAlign = 'right';
                            tr.appendChild(td);
                        });
                        tbody.appendChild(tr);
                    });
                    result.hidden = false;
                    status.textContent = 'Profit calculated.';
                } catch (error) {
                    status.textContent = error.message;
                    result.hidden = true;
                } finally {
                    button.disabled = false;
                }
            });
        })();
    </script>
</body>

</html>