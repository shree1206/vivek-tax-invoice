<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json; charset=utf-8');
try {
    $d = jsonInput();
    $id = (int)($d['id'] ?? 0);
    $name = trim($d['bill_to'] ?? '');
    $date = trim($d['quotation_date'] ?? '');
    $valid = trim($d['valid_until'] ?? '');
    if ($name === '') throw new RuntimeException('Customer name is required.');
    foreach ([$date, $valid] as $dt) if ($dt !== '') {
        $x = DateTime::createFromFormat('!Y-m-d', $dt);
        if (!$x || $x->format('Y-m-d') !== $dt) throw new RuntimeException('Invalid quotation date.');
    }
    if ($date === '') throw new RuntimeException('Quotation date is required.');
    $items = $d['items'] ?? [];
    if (!is_array($items) || !$items) throw new RuntimeException('Add at least one quotation item.');
    $clean = [];
    foreach ($items as $i => $it) {
        $desc = trim($it['description'] ?? '');
        $qty = (float)($it['qty'] ?? 0);
        $rate = (float)($it['rate'] ?? 0);
        if ($desc === '' || !is_finite($qty) || $qty <= 0 || !is_finite($rate) || $rate < 0) continue;
        $pid = (int)($it['product_id'] ?? 0);
        $tankCapacity = 0;
        if ($pid > 0) {
            $p = $pdo->prepare("
            SELECT id, product_quantity
            FROM products
            WHERE id = ? AND is_active = 1
        ");
            $p->execute([$pid]);
            $product = $p->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                $pid = 0;
            } else {
                $capacity = (int)$product['product_quantity'];

                if (in_array($capacity, [100, 200, 300, 500, 750, 1000, 1500, 2000, 2500], true)) {
                    $tankCapacity = $capacity;
                }
            }
        }

        $amount = $tankCapacity > 0
            ? round($qty * $tankCapacity * $rate, 2)
            : round($qty * $rate, 2);

        $clean[] = [
            'product_id' => $pid ?: null,
            'description' => $desc,
            'unit' => trim($it['unit'] ?? '') ?: null,
            'qty' => $qty,
            'rate' => $rate,
            'amount' => $amount
        ];
    }

    if (!$clean) throw new RuntimeException('No valid quotation items found.');
    $gst = (float)($d['gst_rate'] ?? 18);
    if (!in_array($gst, [0.0, 5.0, 12.0, 18.0, 28.0], true)) throw new RuntimeException('Invalid GST rate.');
    $taxMode = $d['tax_mode'] ?? 'exclusive';
    if (!in_array($taxMode, ['exclusive', 'inclusive'], true)) throw new RuntimeException('Invalid tax mode.');
    $round = $d['rounding_mode'] ?? 'up';
    if (!in_array($round, ['up', 'nearest', 'paise'], true)) throw new RuntimeException('Invalid rounding mode.');
    $taxType = $d['tax_type'] ?? 'intra';
    if (!in_array($taxType, ['intra', 'inter'], true)) throw new RuntimeException('Invalid supply type.');

    $tot = calculateInvoiceForQuotation(
        $clean,
        $gst,
        $taxMode,
        $round,
        $taxType
    );

    $customerId = (int)($d['customer_id'] ?? 0);
    if ($customerId > 0) {
        $c = $pdo->prepare('SELECT id,name FROM customers WHERE id=?');
        $c->execute([$customerId]);
        $customer = $c->fetch(PDO::FETCH_ASSOC);
        if (!$customer || strtolower(trim($customer['name'])) !== strtolower($name)) throw new RuntimeException('Selected customer does not match the customer name. Please select the customer again.');
    } else {
        $customerId = null;
    }
    $status = $d['status'] ?? 'draft';
    if (!in_array($status, ['draft', 'sent', 'accepted', 'rejected'], true)) $status = 'draft';
    $pdo->beginTransaction();
    $params = [$customerId, $name, trim($d['customer_phone'] ?? '') ?: null, trim($d['customer_gstin'] ?? '') ?: null, trim($d['customer_address'] ?? '') ?: null, $date, $valid ?: null, trim($d['place_of_supply'] ?? '') ?: null, $gst, $taxMode, $round, $taxType, $tot['subtotal'], $tot['taxable'], $tot['cgst'], $tot['sgst'], $tot['igst'], $tot['grand'], trim($d['notes'] ?? '') ?: null, $status];
    // print_r($params);
    // echo "\n";
    // exit;
    if ($id) {
        $q = $pdo->prepare("SELECT status FROM quotations WHERE id=? FOR UPDATE");
        $q->execute([$id]);
        $old = $q->fetchColumn();
        if (!$old) throw new RuntimeException('Quotation not found.');
        if ($old === 'converted') throw new RuntimeException('A converted quotation cannot be edited.');
        $s = $pdo->prepare("UPDATE quotations SET customer_id=?,bill_to=?,customer_phone=?,customer_gstin=?,customer_address=?,quotation_date=?,valid_until=?,place_of_supply=?,gst_rate=?,tax_mode=?,rounding_mode=?,tax_type=?,subtotal=?,taxable=?,cgst=?,sgst=?,igst=?,grand_total=?,notes=?,status=? WHERE id=?");
        $s->execute([...$params, $id]);
        $pdo->prepare('DELETE FROM quotation_items WHERE quotation_id=?')->execute([$id]);
        $quoteNo = $pdo->query('SELECT quotation_no FROM quotations WHERE id=' . (int)$id)->fetchColumn();
    } else {
        $pdo->query('INSERT IGNORE INTO quotation_sequences(id,last_number) VALUES(1,0)');
        $pdo->query('SELECT last_number FROM quotation_sequences WHERE id=1 FOR UPDATE');
        $pdo->exec('UPDATE quotation_sequences SET last_number=last_number+1 WHERE id=1');
        $seq = (int)$pdo->query('SELECT last_number FROM quotation_sequences WHERE id=1')->fetchColumn();
        $co = company($pdo);
        $fyStart = (int)date('n') >= 4 ? (int)date('Y') : (int)date('Y') - 1;
        $fy = $fyStart . '-' . substr((string)($fyStart + 1), -2);
        $quoteNo = ($co['invoice_prefix'] ?? 'VE') . '/Q/' . $fy . '/' . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
        $s = $pdo->prepare("INSERT INTO quotations(quotation_no,customer_id,bill_to,customer_phone,customer_gstin,customer_address,quotation_date,valid_until,place_of_supply,gst_rate,tax_mode,rounding_mode,tax_type,subtotal,taxable,cgst,sgst,igst,grand_total,notes,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $s->execute([$quoteNo, ...$params]);
        $id = (int)$pdo->lastInsertId();
    }
    $ins = $pdo->prepare('INSERT INTO quotation_items(quotation_id,product_id,description,unit,qty,rate,amount) VALUES(?,?,?,?,?,?,?)');
    foreach ($clean as $it) $ins->execute([$id, $it['product_id'], $it['description'], $it['unit'], $it['qty'], $it['rate'], $it['amount']]);
    $pdo->commit();
    jsonOut(['success' => true, 'message' => 'Quotation saved successfully.', 'id' => $id, 'quotation_no' => $quoteNo, 'view_url' => 'quotation_view.php?id=' . $id]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonOut(['success' => false, 'message' => $e->getMessage()], 400);
}
