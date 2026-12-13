
<?php

require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/inventory.php';

try {

    $d = jsonInput();

    $id = (int) ($d['id'] ?? 0);

    if ($id <= 0) {
        throw new RuntimeException('Invalid invoice.');
    }

    $name = trim($d['bill_to'] ?? '');
    $date = trim($d['invoice_date'] ?? '');

    if ($name === '' || $date === '') {
        throw new RuntimeException(
            'Customer name and invoice date are required.'
        );
    }

    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);

    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
        throw new RuntimeException('Invalid invoice date.');
    }

    $rawItems = $d['items'] ?? [];

    if (!is_array($rawItems) || empty($rawItems)) {
        throw new RuntimeException('Please add at least one invoice item.');
    }

    $items = normalizeItems($rawItems);

    if (empty($items)) {
        throw new RuntimeException('No valid invoice items found.');
    }

    foreach ($items as $index => $it) {

        $productId = (int) ($it['product_id'] ?? 0);

        $selectedPurchaseId = (int) (
            $it['selected_purchase_id'] ?? 0
        );

        $qty = (float) ($it['qty'] ?? 0);

        if ($qty <= 0) {
            throw new RuntimeException(
                'Invalid quantity in invoice item ' . ($index + 1) . '.'
            );
        }

        if ($productId <= 0) {
            throw new RuntimeException(
                'Please select a valid product for invoice item ' .
                    ($index + 1) . '.'
            );
        }

        if ($selectedPurchaseId <= 0) {
            throw new RuntimeException(
                'Please select a valid purchase batch for invoice item ' .
                    ($index + 1) . '.'
            );
        }
    }

    $rate = (float) ($d['gst_rate'] ?? 18);

    if (!in_array($rate, [0.0, 5.0, 12.0, 18.0, 28.0], true)) {
        throw new RuntimeException('Invalid GST rate.');
    }

    $mode = ($d['tax_mode'] ?? 'exclusive') === 'inclusive'
        ? 'inclusive'
        : 'exclusive';

    $round = $d['rounding_mode'] ?? 'up';

    if (!in_array($round, ['up', 'nearest', 'paise'], true)) {
        throw new RuntimeException('Invalid rounding mode.');
    }

    $taxType = ($d['tax_type'] ?? 'intra') === 'inter'
        ? 'inter'
        : 'intra';

    $tot = calculateInvoice(
        $items,
        $rate,
        $mode,
        $round,
        $taxType
    );

    if (
        isset($d['final_total']) &&
        $d['final_total'] !== ''
    ) {

        $finalTotal = filter_var(
            $d['final_total'],
            FILTER_VALIDATE_FLOAT
        );

        if ($finalTotal === false || $finalTotal < 0) {
            throw new RuntimeException('Invalid final invoice total.');
        }

        $tot = calculateInvoiceFromTotal(
            $items,
            (float) $finalTotal,
            $rate,
            $round,
            $taxType
        );

        $mode = 'exclusive';
    }

    $pdo->beginTransaction();

    $q = $pdo->prepare("
        SELECT id
        FROM invoices
        WHERE id = ?
        FOR UPDATE
    ");

    $q->execute([$id]);

    if (!$q->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException('Invoice not found.');
    }

    $p = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0)
        FROM payments
        WHERE invoice_id = ?
    ");

    $p->execute([$id]);

    $paidAmount = (float) $p->fetchColumn();

    if ($paidAmount > ((float) $tot['grand'] + 0.001)) {
        throw new RuntimeException(
            'The updated invoice total cannot be lower than payments already recorded against it.'
        );
    }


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

    $pdo->prepare("
        UPDATE payments
        SET customer_id = ?
        WHERE invoice_id = ?
    ")->execute([
        $customerId,
        $id
    ]);

    $u = $pdo->prepare("
        UPDATE invoices SET
            customer_id = ?,
            bill_to = ?,
            customer_phone = ?,
            customer_gstin = ?,
            customer_address = ?,
            invoice_date = ?,
            place_of_supply = ?,
            tax_type = ?,
            gst_rate = ?,
            tax_mode = ?,
            rounding_mode = ?,
            subtotal = ?,
            taxable = ?,
            cgst = ?,
            sgst = ?,
            igst = ?,
            grand_total = ?,
            notes = ?
        WHERE id = ?
    ");

    $u->execute([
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
        trim($d['notes'] ?? ''),
        $id
    ]);

    $deleteAllocations = $pdo->prepare("
        DELETE FROM invoice_stock_allocations
        WHERE invoice_id = ?
    ");

    $deleteAllocations->execute([$id]);

    $deleteItems = $pdo->prepare("
        DELETE FROM invoice_items
        WHERE invoice_id = ?
    ");

    $deleteItems->execute([$id]);

    $insertItem = $pdo->prepare("
        INSERT INTO invoice_items (
            invoice_id,
            description,
            unit,
            qty,
            rate,
            amount
        )
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $insertAllocation = $pdo->prepare("
        INSERT INTO invoice_stock_allocations (
            invoice_id,
            invoice_item_id,
            product_id,
            purchase_id,
            quantity,
            created_at
        )
        VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
    ");

    foreach ($items as $it) {

        $productId = (int) $it['product_id'];

        $selectedPurchaseId = (int) (
            $it['selected_purchase_id'] ?? 0
        );

        $qty = round((float) $it['qty'], 3);

        $checkPurchase = $pdo->prepare("
            SELECT id
            FROM product_purchases
            WHERE id = ?
              AND product_id = ?
            FOR UPDATE
        ");

        $checkPurchase->execute([
            $selectedPurchaseId,
            $productId
        ]);

        if (!$checkPurchase->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException(
                "Selected purchase batch does not belong to product: " .
                    $it['description']
            );
        }

        $insertItem->execute([
            $id,
            $it['description'],
            $it['unit'],
            $qty,
            $it['rate'],
            $it['amount']
        ]);

        $invoiceItemId = (int) $pdo->lastInsertId();

        if ($invoiceItemId <= 0) {
            throw new RuntimeException(
                'Unable to create invoice item.'
            );
        }

        $insertAllocation->execute([
            $id,
            $invoiceItemId,
            $productId,
            $selectedPurchaseId,
            $qty
        ]);
    }

    $pdo->commit();

    jsonOut([
        'success' => true,
        'message' => 'Invoice updated and stock allocations saved successfully.',
        'invoice_id' => $id,
        'print_url' => 'invoice.php?id=' . $id
    ]);
} catch (Throwable $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Update Invoice Error: ' . $e->getMessage()
    );

    jsonOut([
        'success' => false,
        'message' => $e instanceof PDOException
            ? 'Unable to update invoice. Please check database settings and try again.'
            : $e->getMessage()
    ], $e instanceof PDOException ? 500 : 400);
}
