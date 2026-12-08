<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM product_purchases WHERE id=?");
$stmt->execute([$id]);
$p = $stmt->fetch();
if (!$p) { http_response_code(404); exit('Purchase record not found.'); }
$co = company($pdo);
$balance = (float)$p['total_amount'] - (float)$p['amount_paid'];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Purchase details</title><link rel="stylesheet" href="assets/css/style.css"></head><body>
<header class="topbar"><a class="brand-mark" href="index.php">VE</a><div><strong><?= h($co['business_name']) ?></strong><span>Product purchase details</span></div><nav class="top-actions nav-links"><a class="btn btn-light" href="product_purchases.php">All purchases</a><a class="btn btn-light" href="products.php">Products</a></nav></header>
<main class="container"><section class="page-heading"><div><p class="eyebrow">PURCHASE RECORD #<?= (int)$p['id'] ?></p><h1><?= h($p['product_name_snapshot']) ?></h1><p class="muted">Purchase date: <?= h(date('d-m-Y',strtotime($p['purchase_date']))) ?></p></div><button class="btn btn-primary" onclick="window.print()">Print details</button></section>
<section class="panel"><div class="form-grid">
<div><small class="muted">Quantity</small><h2><?= h($p['quantity']) ?></h2></div>
<div><small class="muted">Net rate</small><h2>₹ <?= h($p['net_rate']) ?></h2></div>
<div><small class="muted">Calculation mode</small><h2><?= ($p['calculation_mode'] ?? 'deduction') === 'addition' ? 'Simple addition' : 'Percentage deduction' ?></h2></div>
<div><small class="muted">Deduction / Addition</small><h2><?= ($p['calculation_mode'] ?? 'deduction') === 'addition' ? '₹ '.h($p['deduction_amount'] ?? '0.0000') : h($p['deduction_pct']).'%' ?></h2></div>
<div><small class="muted">Divisor</small><h2><?= h($p['divisor']) ?></h2></div>
<div><small class="muted">Adjusted rate</small><h2>₹ <?= number_format((float)$p['adjusted_rate'], 4, '.', ',') ?></h2></div>
<div><small class="muted">GST</small><h2><?= h($p['gst_rate']) ?>%</h2></div>
<div><small class="muted">Final rate including GST</small><h2>₹ <?= number_format((float)$p['final_rate'], 4, '.', ',') ?></h2></div>
<div><small class="muted">Total amount</small><h2>₹ <?= money($p['total_amount']) ?></h2></div>
<div><small class="muted">Amount paid</small><h2>₹ <?= money($p['amount_paid']) ?></h2></div>
<div><small class="muted">Balance</small><h2 style="color:#315eea">₹ <?= money($balance) ?></h2></div>
<div><small class="muted">Payment method</small><h2><?= h($p['payment_method']) ?></h2></div>
<div><small class="muted">Reference</small><h2><?= h($p['reference_no'] ?: '—') ?></h2></div>
<div class="span-2"><small class="muted">Notes</small><p><?= nl2br(h($p['notes'] ?: '—')) ?></p></div>
</div></section></main></body></html>
