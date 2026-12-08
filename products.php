<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';

$co = company($pdo);
$rows = $pdo->query("SELECT * FROM products ORDER BY id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Product Master | <?= h($co['business_name']) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topbar">
<a class="brand-mark" href="index.php">VE</a>
<div><strong><?= h($co['business_name']) ?></strong><span>Product master & purchase costing</span></div>
<nav class="top-actions nav-links">
<a class="btn btn-light" href="index.php">New invoice</a>
<a class="btn btn-light" href="product_purchases.php">Product purchases</a>
<a class="btn btn-light" href="customers.php">Customers</a>
<a class="btn btn-light" href="reports.php">Reports</a>
<a class="btn btn-light" href="settings.php">Settings</a>
<form method="POST" action="logout.php" style="display:inline">
<?php if (empty($_SESSION['logout_csrf'])) $_SESSION['logout_csrf'] = bin2hex(random_bytes(32)); ?>
<input type="hidden" name="csrf_token" value="<?= h($_SESSION['logout_csrf']) ?>">
<button class="btn btn-light" type="submit">Logout</button></form>
</nav></header>
<main class="container">
<section class="page-heading"><div><p class="eyebrow">INVENTORY COSTING</p><h1>Product master</h1>
<p class="muted">Save each product's net rate, deduction percentage and GST rate. The calculated final rate is retained with the product.</p></div></section>
<section class="panel">
<div class="panel-title"><div><span class="step">＋</span><h2>Add product details</h2></div></div>
<form id="productForm" class="form-grid">
<label class="field">Product date<input type="date" name="product_date" value="<?= date('Y-m-d') ?>" required></label>
<label class="field span-2">Product name<input name="product_name" maxlength="180" placeholder="Enter product name" required></label>
<label class="field">Net rate (₹)<input id="netRate" name="net_rate" type="number" min="0.0001" step="0.0001" placeholder="103.7285" required></label>
<label class="field span-2" style="display:flex;align-items:center;gap:10px"><input type="checkbox" id="additionMode" name="addition_mode" value="1" style="width:auto"> Enable simple addition (disable percentage deduction)</label><label class="field" id="productQuantityField" hidden>Number / Quantity<input id="productQuantity" name="product_quantity" type="number" min="0.001" step="0.001" value="1"><small>Final rate including GST will be multiplied by this number.</small></label><label class="field"><span id="deductionLabel">Deduction rate (%)</span><input id="deductionPct" name="deduction_pct" type="number" min="0" max="99.999" step="0.001" value="3.5" required><small id="deductionHelp">Example: 3.5 means divisor 0.965</small></label>
<label class="field">GST rate (%)<select id="gstRate" name="gst_rate"><option value="0">0%</option><option value="5">5%</option><option value="12">12%</option><option value="18" selected>18%</option><option value="28">28%</option></select></label>
<div class="span-2" style="background:#f7f9ff;border:1px solid #e7edff;border-radius:10px;padding:15px">
<div class="form-grid">
<div><small class="muted" id="divisorLabel">Divisor</small><h2 id="divisorView">0.96500000</h2></div>
<div><small class="muted">Adjusted rate</small><h2 id="adjustedView">₹ 0.00</h2></div>
<div><small class="muted">Final rate including GST (per unit)</small><h2 id="finalView" style="color:#315eea">₹ 0.00</h2></div><div id="totalFinalWrap" hidden><small class="muted">Total final rate including GST</small><h2 id="totalFinalView" style="color:#16804a">₹ 0.00</h2></div>
</div>
<p class="hint">Default: Net rate ÷ ((100 − deduction %) ÷ 100), then GST. When simple addition is enabled: (Net rate + additional amount) × (1 + GST%). Rates are truncated to 4 decimal places.</p>
</div>
<div><button class="btn btn-primary" type="submit" id="saveProductBtn">Save product</button></div>
</form><div id="productMsg" class="message"></div>
</section>
<section class="panel">
<div class="panel-title"><div><span class="step">01</span><h2>Saved products</h2></div></div>
<input class="search-input" id="productSearch" placeholder="Search product name">
<div class="table-wrap"><table class="history-table"><thead><tr><th>Date</th><th>Product</th><th>Net rate</th><th>Calculation</th><th>Deduction / Addition</th><th>Divisor</th><th>GST</th><th>Final rate</th><th>Number / Qty</th><th>Total final rate</th></tr></thead><tbody id="productRows">
<?php foreach ($rows as $p): ?><tr data-search="<?= h(strtolower($p['product_name'])) ?>">
<td><?= h(date('d-m-Y',strtotime($p['product_date']))) ?></td><td><b><?= h($p['product_name']) ?></b></td>
<td>₹ <?= h($p['net_rate']) ?></td><td><?= ($p['calculation_mode'] ?? 'deduction') === 'addition' ? 'Simple addition' : 'Percentage deduction' ?></td><td><?= ($p['calculation_mode'] ?? 'deduction') === 'addition' ? '₹ '.h($p['deduction_amount'] ?? '0.0000') : h($p['deduction_pct']).'%' ?></td><td><?= h($p['divisor']) ?></td><td><?= h($p['gst_rate']) ?>%</td><td><b>₹ <?= number_format((float)$p['final_rate'], 4, '.', ',') ?></b></td><td><?= ($p['calculation_mode'] ?? 'deduction') === 'addition' ? h($p['product_quantity'] ?? '1.000') : '—' ?></td><td><b><?= ($p['calculation_mode'] ?? 'deduction') === 'addition' ? '₹ '.number_format((float)($p['total_final_rate'] ?? $p['final_rate']), 4, '.', ',') : '—' ?></b></td>
</tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="10" class="empty">No products added yet.</td></tr><?php endif; ?>
</tbody></table></div></section></main>
<script>
const money4=n=>'₹ '+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:4,maximumFractionDigits:4});
const truncate4=n=>Math.floor((n+1e-10)*10000)/10000;
function updateMode(){const add=document.getElementById('additionMode').checked;document.getElementById('productQuantityField').hidden=!add;document.getElementById('totalFinalWrap').hidden=!add;document.getElementById('productQuantity').required=add;document.getElementById('deductionLabel').textContent=add?'Additional amount (₹)':'Deduction rate (%)';document.getElementById('deductionHelp').textContent=add?'Enter amount to add, e.g. 0.95':'Example: 3.5 means divisor 0.965';document.getElementById('deductionPct').max=add?'999999999':'99.999';document.getElementById('deductionPct').step=add?'0.0001':'0.001';document.getElementById('divisorLabel').textContent=add?'Addition':'Divisor';}
function calculateProduct(){const net=Number(document.getElementById('netRate').value)||0,d=Number(document.getElementById('deductionPct').value)||0,g=Number(document.getElementById('gstRate').value)||0,add=document.getElementById('additionMode').checked;const divisor=add?1:(100-d)/100;const adjusted=add?truncate4(net+d):(divisor>0?truncate4(net/divisor):0);const final=truncate4(adjusted*(1+g/100));document.getElementById('divisorView').textContent=add?money4(d):divisor.toFixed(8);document.getElementById('adjustedView').textContent=money4(adjusted);document.getElementById('finalView').textContent=money4(final);const qty=Number(document.getElementById('productQuantity').value)||0;document.getElementById('totalFinalView').textContent=money4(truncate4(final*qty));}
['netRate','deductionPct','gstRate','productQuantity'].forEach(id=>document.getElementById(id).addEventListener('input',calculateProduct));document.getElementById('additionMode').addEventListener('change',()=>{updateMode();calculateProduct();});updateMode();calculateProduct();
document.getElementById('productSearch').addEventListener('input',e=>{const v=e.target.value.toLowerCase();document.querySelectorAll('#productRows tr[data-search]').forEach(r=>r.hidden=!r.dataset.search.includes(v));});
document.getElementById('productForm').addEventListener('submit',async e=>{e.preventDefault();const btn=document.getElementById('saveProductBtn'),m=document.getElementById('productMsg');btn.disabled=true;try{const r=await fetch('api/save_product.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(Object.fromEntries(new FormData(e.target).entries()))});const j=await r.json();if(!r.ok||!j.success)throw Error(j.message||'Unable to save product');m.className='message success';m.textContent=j.message;setTimeout(()=>location.reload(),600);}catch(err){m.className='message error';m.textContent=err.message;}finally{btn.disabled=false;}});
</script></body></html>
