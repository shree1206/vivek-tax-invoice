
<?php

require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/inventory.php';

try {
    $d = jsonInput();

    if (!is_array($d)) {
        throw new RuntimeException('Invalid invoice request.');
    }

    $name = trim($d['bill_to'] ?? '');
    $date = trim($d['invoice_date'] ?? '');

    if ($name === '' || $date === '') {
        throw new RuntimeException(
            'Customer name and invoice date are required.'
        );
    }

    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);

    if (
        !$dateObject ||
        $dateObject->format('Y-m-d') !== $date
    ) {
        throw new RuntimeException('Invalid invoice date.');
    }

    $rawItems = $d['items'] ?? [];

    if (!is_array($rawItems) || empty($rawItems)) {
        throw new RuntimeException(
            'At least one invoice item is required.'
        );
    }

    $items = normalizeItems($rawItems);

    if (!is_array($items) || empty($items)) {
        throw new RuntimeException(
            'No valid invoice items found.'
        );
    }

    foreach ($items as $index => &$it) {

        $productId = (int) ($it['product_id'] ?? 0);

        $purchaseId = (int) (
            $it['selected_purchase_id'] ?? 0
        );

        if ($productId <= 0) {
            throw new RuntimeException(
                'Invalid product selected in invoice row ' .
                    ($index + 1) .
                    '. Please select the product from the suggestions.'
            );
        }

        if ($purchaseId < 0) {
            throw new RuntimeException(
                'Invalid purchase batch in invoice row ' .
                    ($index + 1) . '.'
            );
        }

        $qty = (float) ($it['qty'] ?? 0);

        if (!is_finite($qty) || $qty <= 0) {
            throw new RuntimeException(
                'Invalid quantity in invoice row ' .
                    ($index + 1) . '.'
            );
        }

        $it['product_id'] = $productId;
        $it['selected_purchase_id'] = $purchaseId;
    }

    unset($it);

    $rate = (float) ($d['gst_rate'] ?? 18);

    if (!in_array(
        $rate,
        [0.0, 5.0, 12.0, 18.0, 28.0],
        true
    )) {
        throw new RuntimeException('Invalid GST rate.');
    }

    $mode = $d['tax_mode'] ?? 'exclusive';

    if (!in_array($mode, ['inclusive', 'exclusive'], true)) {
        throw new RuntimeException('Invalid tax mode.');
    }

    $round = $d['rounding_mode'] ?? 'up';

    if (!in_array(
        $round,
        ['up', 'nearest', 'paise'],
        true
    )) {
        throw new RuntimeException('Invalid rounding mode.');
    }

    $taxType = $d['tax_type'] ?? 'intra';

    if (!in_array($taxType, ['intra', 'inter'], true)) {
        throw new RuntimeException('Invalid tax type.');
    }

    $billableItems = array_values(array_filter($items, fn($it) => ($it['item_type'] ?? 'product') !== 'accessory'));
    if (!$billableItems) throw new RuntimeException('At least one billable invoice item is required.');

    $tot = calculateInvoice(
        $billableItems,
        $rate,
        $mode,
        $round,
        $taxType
    );

    if (
        isset($d['final_total']) &&
        $d['final_total'] !== ''
    ) {

        if (
            !is_numeric($d['final_total']) ||
            !is_finite((float) $d['final_total']) ||
            (float) $d['final_total'] < 0
        ) {
            throw new RuntimeException(
                'Invalid final invoice amount.'
            );
        }

        $tot = calculateInvoiceFromTotal(
            $billableItems,
            (float) $d['final_total'],
            $rate,
            $round,
            $taxType
        );

        $mode = 'exclusive';
    }

    // Copy the recalculated billable line values back without changing accessory purchase rates.
    $billableIndexes = [];
    foreach ($items as $itemIndex => $itemValue) {
        if (($itemValue['item_type'] ?? 'product') !== 'accessory') $billableIndexes[] = $itemIndex;
    }
    foreach ($billableItems as $billableIndex => $billableItem) {
        if (isset($billableIndexes[$billableIndex])) {
            $items[$billableIndexes[$billableIndex]]['rate'] = $billableItem['rate'];
            $items[$billableIndexes[$billableIndex]]['amount'] = $billableItem['amount'];
        }
    }

    $pdo->beginTransaction();

    $pdo->exec("
        INSERT IGNORE INTO invoice_sequences (
            id,
            last_number
        )
        VALUES (1, 0)
    ");

    $stmt = $pdo->query("
        SELECT last_number
        FROM invoice_sequences
        WHERE id = 1
        FOR UPDATE
    ");

    $lastNumber = (int) $stmt->fetchColumn();

    $seq = $lastNumber + 1;

    $stmt = $pdo->prepare("
        UPDATE invoice_sequences
        SET last_number = ?
        WHERE id = 1
    ");

    $stmt->execute([$seq]);

    $bill = (string) $seq;

    $phone = trim($d['customer_phone'] ?? '');
    $gstin = trim($d['customer_gstin'] ?? '');
    $address = trim($d['customer_address'] ?? '');

    $customerId = saveCustomer(
        $pdo,
        $name,
        $phone,
        $gstin,
        $address
    );

    $s = $pdo->prepare("
        INSERT INTO invoices (
            bill_no,
            customer_id,
            bill_to,
            customer_phone,
            customer_gstin,
            customer_address,
            invoice_date,
            place_of_supply,
            tax_type,
            gst_rate,
            tax_mode,
            rounding_mode,
            subtotal,
            taxable,
            cgst,
            sgst,
            igst,
            grand_total,
            notes
        )
        VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?, ?, ?
        )
    ");

    $s->execute([
        $bill,
        $customerId,
        $name,
        $phone,
        $gstin,
        $address,
        $date,
        trim($d['place_of_supply'] ?? ''),
        $taxType,
        $rate,
        $mode,
        $round,
        $tot['subtotal'],
        $tot['taxable'],
        $tot['cgst'],
        $tot['sgst'],
        $tot['igst'],
        $tot['grand'],
        trim($d['notes'] ?? '')
    ]);

    $id = (int) $pdo->lastInsertId();

    $is = $pdo->prepare("
        INSERT INTO invoice_items (
            invoice_id,
            description,
            unit,
            qty,
            rate,
            amount,
            item_type
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($items as $it) {

        $productId = (int) $it['product_id'];

        $selectedPurchaseId = (int) (
            $it['selected_purchase_id']
        );

        $is->execute([
            $id,
            $it['description'],
            $it['unit'],
            $it['qty'],
            $it['rate'],
            $it['amount'],
            $it['item_type'] ?? 'product'
        ]);

        $invoiceItemId = (int) $pdo->lastInsertId();

        deductInvoiceItemStock(
            $pdo,
            $id,
            $invoiceItemId,
            $it['description'],
            (float) $it['qty'],
            $selectedPurchaseId,
            $productId
        );
    }

    $pdo->commit();

    jsonOut([
        'success' => true,
        'message' => 'Invoice saved and stock updated successfully.',
        'invoice_id' => $id,
        'bill_no' => $bill,
        'print_url' => 'invoice.php?id=' . $id
    ]);
} catch (Throwable $e) {

    if (
        isset($pdo) &&
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    error_log(
        'Save Invoice Error: ' . $e->getMessage()
    );

    jsonOut([
        'success' => false,
        'message' => $e instanceof PDOException
            ? 'Could not save invoice. Please check database settings and try again.'
            : $e->getMessage()
    ], $e instanceof PDOException ? 500 : 400);
}
