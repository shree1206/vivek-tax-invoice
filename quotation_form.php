<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';
$co = company($pdo);
$id = (int)($_GET['id'] ?? 0);
$q = null;
$items = [];
if ($id) {
    $s = $pdo->prepare('SELECT * FROM quotations WHERE id=?');
    $s->execute([$id]);
    $q = $s->fetch(PDO::FETCH_ASSOC);
    if (!$q) {
        http_response_code(404);
        exit('Quotation not found.');
    }
    if ($q['status'] === 'converted') exit('This quotation has already been converted and cannot be edited.');
    $s = $pdo->prepare('SELECT * FROM quotation_items WHERE quotation_id=? ORDER BY id');
    $s->execute([$id]);
    $items = $s->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $id ? 'Edit' : 'Create' ?> Quotation</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .q-item {
            display: grid;
            grid-template-columns: minmax(180px, 2fr) 90px 90px 120px 120px 44px;
            gap: 8px;
            align-items: end;
            margin: 10px 0
        }

        .q-item input {
            width: 100%;
            min-width: 0
        }

        .suggest-wrap {
            position: relative
        }

        .suggestions {
            position: absolute;
            z-index: 20;
            top: 100%;
            left: 0;
            right: 0;
            background: #fff;
            border: 1px solid #dfe4ed;
            border-radius: 8px;
            box-shadow: 0 8px 24px #0002;
            max-height: 220px;
            overflow: auto
        }

        .suggestions button {
            display: block;
            width: 100%;
            padding: 9px;
            text-align: left;
            border: 0;
            background: white;
            cursor: pointer
        }

        .suggestions button:hover {
            background: #f1f5f9
        }

        .q-totals {
            max-width: 390px;
            margin-left: auto
        }

        .q-totals div {
            display: flex;
            justify-content: space-between;
            padding: 7px;
            border-bottom: 1px solid #eee
        }

        .q-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap
        }

        @media(max-width:760px) {
            .q-item {
                grid-template-columns: 1fr 1fr
            }

            .q-item .desc {
                grid-column: 1/-1
            }
        }
    </style>
</head>

<body>
    <header class="topbar"><a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Quotation management</span></div>
        <nav class="top-actions nav-links"><a class="btn btn-light" href="quotations.php">All quotations</a><a class="btn btn-light" href="index.php">New invoice</a></nav>
    </header>
    <main class="container">
        <section class="page-heading">
            <div>
                <p class="eyebrow">SALES MANAGEMENT</p>
                <h1><?= $id ? 'Edit' : 'Create' ?> quotation</h1>
                <p class="muted">Quotation prices are estimates. No stock is deducted at this stage.</p>
            </div>
        </section>
        <form id="quotationForm"><input type="hidden" name="id" value="<?= $id ?>">
            <section class="panel">
                <div class="panel-title">
                    <div><span class="step">01</span>
                        <h2>Customer & quotation details</h2>
                    </div>
                </div>
                <div class="form-grid"><input type="hidden" name="customer_id" id="customer_id" value="<?= h($q['customer_id'] ?? '') ?>"><label class="field span-2">Customer / business name<div class="suggest-wrap"><input name="bill_to" id="bill_to" autocomplete="off" required value="<?= h($q['bill_to'] ?? '') ?>">
                            <div class="suggestions" id="customerSuggestions" hidden></div>
                        </div></label><label class="field">Phone / WhatsApp<input name="customer_phone" value="<?= h($q['customer_phone'] ?? '') ?>"></label><label class="field">GSTIN<input name="customer_gstin" maxlength="15" value="<?= h($q['customer_gstin'] ?? '') ?>"></label><label class="field">Quotation date<input type="date" name="quotation_date" required value="<?= h($q['quotation_date'] ?? date('Y-m-d')) ?>"></label><label class="field">Valid until<input type="date" name="valid_until" value="<?= h($q['valid_until'] ?? date('Y-m-d', strtotime('+15 days'))) ?>"></label><label class="field span-2">Customer address<input name="customer_address" value="<?= h($q['customer_address'] ?? '') ?>"></label><label class="field">Place of supply<input name="place_of_supply" value="<?= h($q['place_of_supply'] ?? 'Uttar Pradesh') ?>"></label><label class="field">Status<select name="status">
                            <option value="draft" <?= ($q['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option>
                            <option value="sent" <?= ($q['status'] ?? '') === 'sent' ? 'selected' : '' ?>>Sent</option>
                            <option value="accepted" <?= ($q['status'] ?? '') === 'accepted' ? 'selected' : '' ?>>Accepted</option>
                            <option value="rejected" <?= ($q['status'] ?? '') === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        </select></label></div>
            </section>
            <section class="panel">
                <div class="panel-title">
                    <div><span class="step">02</span>
                        <h2>Products / items</h2>
                    </div><button class="btn btn-primary" type="button" id="addItem">＋ Add item</button>
                </div>
                <div class="muted">Search your product master or enter a custom description. You can adjust the quotation rate.</div>
                <div id="items"></div>
            </section>
            <section class="panel">
                <div class="panel-title">
                    <div><span class="step">03</span>
                        <h2>GST & totals</h2>
                    </div>
                </div>
                <div class="form-grid"><label class="field">GST rate<select name="gst_rate" id="gst_rate"><?php foreach ([0, 5, 12, 18, 28] as $v): ?><option value="<?= $v ?>" <?= ((float)($q['gst_rate'] ?? 18) === $v) ? 'selected' : '' ?>><?= $v ?>%</option><?php endforeach; ?></select></label><label class="field">Tax mode<select name="tax_mode" id="tax_mode">
                            <option value="exclusive" <?= ($q['tax_mode'] ?? 'exclusive') === 'exclusive' ? 'selected' : '' ?>>Exclusive</option>
                            <option value="inclusive" <?= ($q['tax_mode'] ?? '') === 'inclusive' ? 'selected' : '' ?>>Inclusive</option>
                        </select></label><label class="field">Supply type<select name="tax_type" id="tax_type">
                            <option value="intra" <?= ($q['tax_type'] ?? 'intra') === 'intra' ? 'selected' : '' ?>>Within state – CGST + SGST</option>
                            <option value="inter" <?= ($q['tax_type'] ?? '') === 'inter' ? 'selected' : '' ?>>Outside state – IGST</option>
                        </select></label><label class="field">GST rounding<select name="rounding_mode" id="rounding_mode">
                            <option value="up" <?= ($q['rounding_mode'] ?? 'up') === 'up' ? 'selected' : '' ?>>Round up</option>
                            <option value="nearest" <?= ($q['rounding_mode'] ?? '') === 'nearest' ? 'selected' : '' ?>>Nearest rupee</option>
                            <option value="paise" <?= ($q['rounding_mode'] ?? '') === 'paise' ? 'selected' : '' ?>>Exact paise</option>
                        </select></label><label class="field span-2">Notes / terms<textarea name="notes" rows="3"><?= h($q['notes'] ?? '') ?></textarea></label></div>
                <div class="q-totals">
                    <div><span>Subtotal</span><b id="subtotal">₹0.00</b></div>
                    <div><span>Taxable</span><b id="taxable">₹0.00</b></div>
                    <div><span>CGST</span><b id="cgst">₹0.00</b></div>
                    <div><span>SGST</span><b id="sgst">₹0.00</b></div>
                    <div><span>IGST</span><b id="igst">₹0.00</b></div>
                    <div><strong>Grand total</strong><strong id="grand">₹0.00</strong></div>
                </div>
            </section>
            <div class="q-actions"><button class="btn btn-primary" id="saveBtn" type="submit">Save quotation</button><a class="btn btn-light" href="quotations.php">Cancel</a></div>
            <div id="message" class="message"></div>
        </form>
    </main>
    <script>
        const existingItems = <?= json_encode($items, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const box = document.getElementById('items');
        const fmt = n => '₹' + Number(n || 0).toLocaleString('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        const customerInput = document.getElementById('bill_to'),
            customerList = document.getElementById('customerSuggestions');
        let customerTimer;
        customerInput.addEventListener('input', () => {
            document.getElementById('customer_id').value = '';
            clearTimeout(customerTimer);
            const term = customerInput.value.trim();
            if (term.length < 2) {
                customerList.hidden = true;
                return;
            }
            customerTimer = setTimeout(async () => {
                try {
                    const j = await fetch('api/search_customers.php?q=' + encodeURIComponent(term)).then(r => r.json());
                    customerList.innerHTML = '';
                    (j.customers || []).forEach(c => {
                        const b = document.createElement('button');
                        b.type = 'button';
                        b.textContent = c.name + (c.phone ? ' · ' + c.phone : '');
                        b.onclick = () => {
                            customerInput.value = c.name;
                            document.getElementById('customer_id').value = c.id;
                            document.querySelector('[name=customer_phone]').value = c.phone || '';
                            document.querySelector('[name=customer_gstin]').value = c.gstin || '';
                            document.querySelector('[name=customer_address]').value = c.address || '';
                            customerList.hidden = true;
                        };
                        customerList.appendChild(b)
                    });
                    customerList.hidden = !(j.customers || []).length;
                } catch (e) {
                    customerList.hidden = true
                }
            }, 200)
        });

        function addRow(it = {}) {
            const row = document.createElement('div');
            row.className = 'q-item';
            row.innerHTML = `<label class="field desc">Product / description<div class="suggest-wrap"><input class="desc-input" autocomplete="off" placeholder="Search product or type description"><div class="suggestions" hidden></div></div></label><label class="field">Unit<input class="unit" placeholder="Pcs"></label><label class="field">Qty/Ltr<input class="qty" type="number" min="0.001" step="any" value="1"></label><label class="field">Rate (₹)<input class="rate" type="number" min="0" step="any" value="0"></label><label class="field">Amount<input class="amount" readonly value="0.00"></label><button type="button" class="btn btn-light remove">×</button>`;
            box.appendChild(row);
            row.querySelector('.desc-input').value = it.description || '';
            row.querySelector('.desc-input').dataset.productId = it.product_id || '';
            row.querySelector('.unit').value = it.unit || '';
            row.querySelector('.qty').value = it.qty || 1;
            row.querySelector('.rate').value = it.rate || 0;

            if (it.product_id) {
                row.dataset.editLoading = '1';
                row.dataset.savedAmount = Number(it.amount || 0);

                row.querySelector('.amount').value =
                    Number(it.amount || 0).toFixed(2);

                fetch('api/search_products.php?id=' + encodeURIComponent(it.product_id))
                    .then(res => res.json())
                    .then(d => {
                        if (d.success && d.product) {
                            const product = d.product;

                            const isTank =
                                product.calculation_mode === 'addition' ||
                                Number(product.is_tank_only) === 1;

                            row.dataset.isTank = isTank ? '1' : '0';

                            row.dataset.tankTotalRate = isTank ?
                                Number(product.total_final_rate || product.final_rate || 0) :
                                '';
                        }
                    })
                    .catch(error => {
                        console.error('Unable to load existing product details:', error);
                    })
                    .finally(() => {
                        row.dataset.editLoading = '0';
                        calc();
                    });
            }

            row.querySelector('.remove').onclick = () => {
                row.remove();
                calc()
            };
            row.querySelectorAll('input').forEach(x => x.addEventListener('input', calc));
            const inp = row.querySelector('.desc-input'),
                list = row.querySelector('.suggestions');
            let timer;
            inp.addEventListener('input', () => {
                delete inp.dataset.productId;
                clearTimeout(timer);
                const term = inp.value.trim();
                if (term.length < 2) {
                    list.hidden = true;
                    return;
                }
                timer = setTimeout(async () => {
                    try {
                        const r = await fetch('api/search_products.php?q=' + encodeURIComponent(term));
                        const j = await r.json();
                        list.innerHTML = '';
                        (j.products || []).forEach(p => {
                            const b = document.createElement('button');
                            b.type = 'button';
                            b.textContent = p.product_name + ' · ' + p.product_date;
                            b.onclick = async () => {
                                const d = await fetch('api/search_products.php?id=' + p.id).then(x => x.json());
                                if (d.success) {
                                    inp.value = d.product.product_name;
                                    inp.dataset.productId = d.product.id;
                                    // Keep Rate as the per-litre final rate.
                                    // For tank products, Amount uses the saved total rate for the tank capacity.
                                    const isTank = d.product.calculation_mode === 'addition' || Number(d.product.is_tank_only) === 1;
                                    row.dataset.isTank = isTank ? '1' : '0';
                                    row.dataset.tankTotalRate = isTank ?
                                        (d.product.total_final_rate || d.product.final_rate || 0) :
                                        '';
                                    row.querySelector('.rate').value = d.product.final_rate || 0;
                                    row.querySelector('.unit').value = row.querySelector('.unit').value || 'Pcs';
                                }
                                list.hidden = true;
                                calc();
                            };
                            list.appendChild(b)
                        });
                        list.hidden = !j.products?.length;
                    } catch (e) {
                        list.hidden = true
                    }
                }, 220)
            });
            document.addEventListener('click', e => {
                if (!row.contains(e.target)) list.hidden = true
            }, {
                once: true
            });
            calc();
        }

        function calc() {
            let sub = 0;
            box.querySelectorAll('.q-item').forEach(r => {
                const qty = Number(r.querySelector('.qty').value) || 0;
                const rate = Number(r.querySelector('.rate').value) || 0;
                let a;

                if (r.dataset.editLoading === '1') {
                    a = Number(r.dataset.savedAmount) || 0;
                } else {
                    const amountRate = r.dataset.isTank === '1' ?
                        (Number(r.dataset.tankTotalRate) || rate) :
                        rate;

                    a = qty * amountRate;
                }

                r.querySelector('.amount').value = a.toFixed(2);
                sub += a;
            });
            sub = Math.round(sub * 100) / 100;
            let rate = Number(document.getElementById('gst_rate').value),
                mode = document.getElementById('tax_mode').value;
            let taxable = mode === 'inclusive' && rate ? sub / (1 + rate / 100) : sub;
            let tax = mode === 'inclusive' ? sub - taxable : taxable * rate / 100;
            const round = v => {
                let m = document.getElementById('rounding_mode').value;
                return m === 'up' ? Math.ceil(v - 1e-8) : m === 'nearest' ? Math.round(v) : Math.round(v * 100) / 100
            };
            let cg = 0,
                sg = 0,
                ig = 0;
            if (document.getElementById('tax_type').value === 'inter') ig = round(tax);
            else {
                cg = round(tax / 2);
                sg = round(tax / 2)
            }
            let grand = mode === 'inclusive' ? sub : sub + cg + sg + ig;
            [
                ['subtotal', sub],
                ['taxable', taxable],
                ['cgst', cg],
                ['sgst', sg],
                ['igst', ig],
                ['grand', grand]
            ].forEach(([id, v]) => document.getElementById(id).textContent = fmt(v));
        }
        document.getElementById('addItem').onclick = () => addRow();
        ['gst_rate', 'tax_mode', 'tax_type', 'rounding_mode'].forEach(id => document.getElementById(id).addEventListener('change', calc));
        if (existingItems.length) existingItems.forEach(addRow);
        else addRow();
        document.getElementById('quotationForm').addEventListener('submit', async e => {
            e.preventDefault();
            const f = e.currentTarget,
                d = Object.fromEntries(new FormData(f).entries());
            d.items = [...box.querySelectorAll('.q-item')].map(r => ({
                description: r.querySelector('.desc-input').value.trim(),
                product_id: Number(r.querySelector('.desc-input').dataset.productId || 0),
                unit: r.querySelector('.unit').value,
                qty: Number(r.querySelector('.qty').value),
                rate: Number(r.querySelector('.rate').value)
            })).filter(x => x.description);
            const btn = document.getElementById('saveBtn'),
                m = document.getElementById('message');
            btn.disabled = true;
            try {
                const res = await fetch('api/save_quotation.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(d)
                });
                const j = await res.json();
                if (!res.ok || !j.success) throw new Error(j.message || 'Unable to save quotation');
                m.className = 'message success';
                m.textContent = j.message;
                location.href = j.view_url;
            } catch (err) {
                m.className = 'message error';
                m.textContent = err.message;
                btn.disabled = false;
            }
        });
    </script>
</body>

</html>