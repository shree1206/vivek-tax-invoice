
<?php

function deductInvoiceItemStock(
    PDO $pdo,
    int $invoiceId,
    int $invoiceItemId,
    string $description,
    float $requestedQty,
    int $selectedPurchaseId = 0,
    int $productId = 0
): void {

    $description = trim($description);
    $requestedQty = round($requestedQty, 3);

    if ($description === '' || $requestedQty <= 0) {
        throw new RuntimeException(
            'Invalid invoice product or quantity.'
        );
    }

    if ($productId <= 0) {
        throw new RuntimeException(
            "Invalid product ID for {$description}."
        );
    }

    $q = $pdo->prepare("
        SELECT id, product_name
        FROM products
        WHERE id = ?
          AND is_active = 1
        FOR UPDATE
    ");

    $q->execute([$productId]);

    $product = $q->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        throw new RuntimeException(
            "Product not found or inactive: {$description}."
        );
    }

    $q = $pdo->prepare("
        SELECT
            id,
            product_id,
            quantity,
            purchase_date
        FROM product_purchases
        WHERE product_id = ?
        ORDER BY purchase_date ASC, id ASC
        FOR UPDATE
    ");

    $q->execute([$productId]);

    $batches = $q->fetchAll(PDO::FETCH_ASSOC);

    if (!$batches) {
        throw new RuntimeException(
            "No purchase batches found for {$description}."
        );
    }

    if ($selectedPurchaseId > 0) {

        $selectedBatch = null;
        $otherBatches = [];

        foreach ($batches as $batch) {

            if ((int) $batch['id'] === $selectedPurchaseId) {

                if ((int) $batch['product_id'] !== $productId) {
                    throw new RuntimeException(
                        "Selected purchase batch does not belong to {$description}."
                    );
                }

                $selectedBatch = $batch;
            } else {

                $otherBatches[] = $batch;
            }
        }

        if ($selectedBatch === null) {
            throw new RuntimeException(
                "Selected purchase batch ID {$selectedPurchaseId} " .
                    "does not belong to product ID {$productId} ({$description}). " .
                    "Please select the product again."
            );
        }

        $batches = array_merge(
            [$selectedBatch],
            $otherBatches
        );
    }

    $available = 0;

    foreach ($batches as $batch) {

        $available += max(
            0,
            (float) $batch['quantity']
        );
    }

    $available = round($available, 3);

    if ($available + 0.0001 < $requestedQty) {

        throw new RuntimeException(
            "Insufficient stock for {$description}. " .
                "Available: {$available}, Requested: {$requestedQty}."
        );
    }

    $remaining = $requestedQty;

    $allocation = $pdo->prepare("
        INSERT INTO invoice_stock_allocations (
            invoice_id,
            invoice_item_id,
            product_id,
            purchase_id,
            quantity
        )
        VALUES (?, ?, ?, ?, ?)
    ");

    foreach ($batches as $batch) {

        if ($remaining <= 0.0001) {
            break;
        }

        $batchQty = max(
            0,
            (float) $batch['quantity']
        );

        if ($batchQty <= 0) {
            continue;
        }

        $allocated = round(
            min($remaining, $batchQty),
            3
        );

        if ($allocated <= 0) {
            continue;
        }

        // Record allocation without reducing purchase quantity
        $allocation->execute([
            $invoiceId,
            $invoiceItemId,
            $productId,
            (int) $batch['id'],
            $allocated
        ]);

        $remaining = round(
            $remaining - $allocated,
            3
        );
    }

    if ($remaining > 0.0001) {

        throw new RuntimeException(
            "Unable to allocate the complete quantity for {$description}. " .
                "Remaining: {$remaining}."
        );
    }
}


function restoreInvoiceStock(
    PDO $pdo,
    int $invoiceId
): void {

    $q = $pdo->prepare("
        SELECT id
        FROM invoice_stock_allocations
        WHERE invoice_id = ?
        FOR UPDATE
    ");

    $q->execute([$invoiceId]);

    $delete = $pdo->prepare("
        DELETE FROM invoice_stock_allocations
        WHERE invoice_id = ?
    ");

    $delete->execute([$invoiceId]);
}
