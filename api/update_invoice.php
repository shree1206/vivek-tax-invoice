<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';
try {
    $d = jsonInput();
    $id = (int) ($d['id'] ?? 0);
    if (!$id)
        throw new RuntimeException('Invalid invoice.');
    $name = trim($d['bill_to'] ?? '');
    $date = $d['invoice_date'] ?? '';
    if (!$name || !$date)
        throw new RuntimeException('Customer name and invoice date are required.');
    $items = normalizeItems($d['items'] ?? []);
    $rate = (float) ($d['gst_rate'] ?? 18);
    if (!in_array($rate, [0, 5, 12, 18, 28], true) && !in_array($rate, [0.0, 5.0, 12.0, 18.0, 28.0], true))
        throw new RuntimeException('Invalid GST rate.');
    $mode = ($d['tax_mode'] ?? 'exclusive') === 'inclusive' ? 'inclusive' : 'exclusive';
    $round = in_array($d['rounding_mode'] ?? '', ['up', 'nearest', 'paise'], true) ? $d['rounding_mode'] : 'up';
    $taxType = ($d['tax_type'] ?? 'intra') === 'inter' ? 'inter' : 'intra';
    $tot = calculateInvoice($items, $rate, $mode, $round, $taxType);
    if (isset($d['final_total']) && $d['final_total'] !== '') {
        $tot = calculateInvoiceFromTotal($items, (float) $d['final_total'], $rate, $round, $taxType);
        $mode = 'exclusive';
    }
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT id FROM invoices WHERE id=? FOR UPDATE');
    $q->execute([$id]);
    if (!$q->fetch())
        throw new RuntimeException('Invoice not found.');
    $p = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?');
    $p->execute([$id]);
    if ((float) $p->fetchColumn() > $tot['grand'] + 0.001)
        throw new RuntimeException('The updated invoice total cannot be lower than payments already recorded against it.');
    $customerId = saveCustomer($pdo, $name, trim($d['customer_phone'] ?? ''), trim($d['customer_gstin'] ?? ''), trim($d['customer_address'] ?? ''));
    $pdo->prepare('UPDATE payments SET customer_id=? WHERE invoice_id=?')->execute([$customerId, $id]);
    $u = $pdo->prepare('UPDATE invoices SET customer_id=?,bill_to=?,customer_phone=?,customer_gstin=?,customer_address=?,invoice_date=?,place_of_supply=?,tax_type=?,gst_rate=?,tax_mode=?,rounding_mode=?,subtotal=?,taxable=?,cgst=?,sgst=?,igst=?,grand_total=?,notes=? WHERE id=?');
    $u->execute([$customerId, $name, trim($d['customer_phone'] ?? ''), trim($d['customer_gstin'] ?? ''), trim($d['customer_address'] ?? ''), $date, trim($d['place_of_supply'] ?? ''), $taxType, $rate, $mode, $round, $tot['subtotal'], $tot['taxable'], $tot['cgst'], $tot['sgst'], $tot['igst'], $tot['grand'], trim($d['notes'] ?? ''), $id]);
    $pdo->prepare('DELETE FROM invoice_items WHERE invoice_id=?')->execute([$id]);
    $is = $pdo->prepare('INSERT INTO invoice_items(invoice_id,description,unit,qty,rate,amount) VALUES(?,?,?,?,?,?)');
    foreach ($items as $it)
        $is->execute([$id, $it['description'], $it['unit'], $it['qty'], $it['rate'], $it['amount']]);
    $pdo->commit();
    jsonOut(['success' => true, 'message' => 'Invoice updated successfully.', 'print_url' => 'invoice.php?id=' . $id]);
} catch (Throwable $e) {
    if ($pdo->inTransaction())
        $pdo->rollBack();
    jsonOut(['success' => false, 'message' => $e instanceof PDOException ? 'Unable to update invoice.' : $e->getMessage()], 400);
}
