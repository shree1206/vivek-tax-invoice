<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';

try {
    $d = jsonInput();

    $purchaseId = (int) ($d['purchase_id'] ?? 0);
    $productId = (int) ($d['product_id'] ?? 0);
    $date = trim($d['purchase_date'] ?? '');
    $qty = (float) ($d['quantity'] ?? 0);
    $paid = (float) ($d['amount_paid'] ?? 0);
    $method = $d['payment_method'] ?? 'Cash';
    $methods = ['Cash', 'UPI', 'Bank Transfer', 'Cheque', 'Other'];

    if ($productId <= 0 || $qty <= 0 || !is_finite($qty)) {
        throw new RuntimeException('Select a product and enter a valid quantity.');
    }

    if (!in_array($method, $methods, true)) {
        throw new RuntimeException('Invalid payment method.');
    }

    if (!is_finite($paid) || $paid < 0 || round($paid, 2) != $paid) {
        throw new RuntimeException('Enter a valid amount paid.');
    }

    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        throw new RuntimeException('Invalid purchase date.');
    }

    // When editing, confirm that the purchase exists.
    if ($purchaseId > 0) {
        $check = $pdo->prepare("SELECT id FROM product_purchases WHERE id = ?");
        $check->execute([$purchaseId]);

        if (!$check->fetchColumn()) {
            throw new RuntimeException('Purchase record not found.');
        }
    }

    $stmt = $pdo->prepare("SELECT * FROM products WHERE id=? AND is_active=1");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();

    if (!$product) {
        throw new RuntimeException('Selected product was not found or is inactive.');
    }

    // Recalculate on the server from the saved product master values.
    $deduction = (float) $product['deduction_pct'];
    $mode = $product['calculation_mode'] ?? 'deduction';
    $addition = (float) ($product['deduction_amount'] ?? 0);

    $divisor = $mode === 'addition' ? 1.0 : (100 - $deduction) / 100;

    if ($divisor <= 0) {
        throw new RuntimeException('Invalid product deduction rate.');
    }

    $net = (float) $product['net_rate'];

    // Keep the same 4-decimal truncation policy as Product Master.
    $truncate4 = static fn(float $value): float =>
    floor(($value + 1e-10) * 10000) / 10000;

    $adjusted = $mode === 'addition'
        ? $truncate4($net + $addition)
        : $truncate4($net / $divisor);

    $gst = (float) $product['gst_rate'];
    $final = $truncate4($adjusted * (1 + $gst / 100));

    // For Simple addition products, Product Master stores a quantity multiplier.
    // Use its GST-inclusive Total final rate as the purchase unit rate.
    $productQuantity = $mode === 'addition'
        ? (float) ($product['product_quantity'] ?? 1)
        : 1.0;

    if (!is_finite($productQuantity) || $productQuantity <= 0) {
        throw new RuntimeException('Invalid product quantity multiplier in Product Master.');
    }

    $purchaseUnitRate = $mode === 'addition'
        ? (float) ($product['total_final_rate'] ?? 0)
        : $final;

    if ($mode === 'addition' && $purchaseUnitRate <= 0) {
        $purchaseUnitRate = $truncate4($final * $productQuantity);
    }

    $total = round($purchaseUnitRate * $qty, 2);

    $referenceNo = trim($d['reference_no'] ?? '') ?: null;
    $notes = trim($d['notes'] ?? '') ?: null;

    if ($purchaseId > 0) {

        // UPDATE existing purchase.
        $stmt = $pdo->prepare("
            UPDATE product_purchases SET
                product_id = ?,
                purchase_date = ?,
                product_name_snapshot = ?,
                quantity = ?,
                net_rate = ?,
                deduction_pct = ?,
                deduction_amount = ?,
                calculation_mode = ?,
                divisor = ?,
                adjusted_rate = ?,
                gst_rate = ?,
                final_rate = ?,
                total_amount = ?,
                amount_paid = ?,
                payment_method = ?,
                reference_no = ?,
                notes = ?
            WHERE id = ?
        ");

        $stmt->execute([
            $productId,
            $date,
            $product['product_name'],
            $qty,
            $net,
            $deduction,
            $addition,
            $mode,
            $divisor,
            $adjusted,
            $gst,
            $final,
            $total,
            $paid,
            $method,
            $referenceNo,
            $notes,
            $purchaseId
        ]);

        jsonOut([
            'success' => true,
            'message' => 'Product purchase updated successfully.',
            'purchase_id' => $purchaseId,
            'total_amount' => $total,
            'balance' => round($total - $paid, 2)
        ]);
    } else {

        // INSERT new purchase — existing insertion logic preserved.
        $stmt = $pdo->prepare("
            INSERT INTO product_purchases
            (
                product_id,
                purchase_date,
                product_name_snapshot,
                quantity,
                net_rate,
                deduction_pct,
                deduction_amount,
                calculation_mode,
                divisor,
                adjusted_rate,
                gst_rate,
                final_rate,
                total_amount,
                amount_paid,
                payment_method,
                reference_no,
                notes
            )
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ");

        $stmt->execute([
            $productId,
            $date,
            $product['product_name'],
            $qty,
            $net,
            $deduction,
            $addition,
            $mode,
            $divisor,
            $adjusted,
            $gst,
            $final,
            $total,
            $paid,
            $method,
            $referenceNo,
            $notes
        ]);

        jsonOut([
            'success' => true,
            'message' => 'Product purchase saved successfully.',
            'purchase_id' => (int) $pdo->lastInsertId(),
            'total_amount' => $total,
            'balance' => round($total - $paid, 2)
        ]);
    }
} catch (Throwable $e) {
    jsonOut([
        'success' => false,
        'message' => $e instanceof PDOException
            ? 'Database error while saving purchase. Run product_purchase_setup.sql first.'
            : $e->getMessage()
    ], 400);
}
