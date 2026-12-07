<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';

try {
    $d = jsonInput();
    $name = trim($d['bill_to'] ?? '');
    $date = $d['invoice_date'] ?? '';

    if (!$name || !$date) {
        throw new RuntimeException('Customer name and invoice date are required.');
    }
    $items = normalizeItems($d['items'] ?? []);
    $rate = (float) ($d['gst_rate'] ?? 18);

    if (!in_array($rate, [0.0, 5.0, 12.0, 18.0, 28.0], true)) {
        throw new RuntimeException('Invalid GST rate.');
    }

    $mode = ($d['tax_mode'] ?? 'exclusive') === 'inclusive'
        ? 'inclusive'
        : 'exclusive';

    $round = in_array(
        $d['rounding_mode'] ?? '',
        ['up', 'nearest', 'paise'],
        true
    ) ? $d['rounding_mode'] : 'up';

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

    if (isset($d['final_total']) && $d['final_total'] !== '') {
        $tot = calculateInvoiceFromTotal($items, (float) $d['final_total'], $rate, $round, $taxType);
        $mode = 'exclusive';
    }
    $pdo->beginTransaction();
    $pdo->exec("
        INSERT IGNORE INTO invoice_sequences (id, last_number)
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
    $co = company($pdo);

    $fyStart = (int) date('n', strtotime($date)) >= 4
        ? (int) date('Y', strtotime($date))
        : (int) date('Y', strtotime($date)) - 1;

    $fy = $fyStart . '-' . substr((string) ($fyStart + 1), -2);
    $customerId = saveCustomer(
        $pdo,
        $name,
        trim($d['customer_phone'] ?? ''),
        trim($d['customer_gstin'] ?? ''),
        trim($d['customer_address'] ?? '')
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
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $s->execute([
        $bill,
        $customerId,
        $name,
        trim($d['customer_phone'] ?? ''),
        trim($d['customer_gstin'] ?? ''),
        trim($d['customer_address'] ?? ''),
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
            amount
        )
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    foreach ($items as $it) {

        $is->execute([
            $id,
            $it['description'],
            $it['unit'],
            $it['qty'],
            $it['rate'],
            $it['amount']
        ]);

    }

    $pdo->commit();
    jsonOut([
        'success' => true,
        'message' => 'Invoice saved.',
        'invoice_id' => $id,
        'bill_no' => $bill,
        'print_url' => 'invoice.php?id=' . $id
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    jsonOut([
        'success' => false,
        'message' => $e instanceof PDOException
            ? 'Could not save invoice. Please check database settings and try again.'
            : $e->getMessage()
    ], 400);

}
