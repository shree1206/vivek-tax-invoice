<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';

try {
    $data = jsonInput();
    $quotationId = (int)($data['quotation_id'] ?? 0);
    if ($quotationId <= 0) {
        throw new RuntimeException('Invalid quotation.');
    }

    $quoteStmt = $pdo->prepare('SELECT id, grand_total FROM quotations WHERE id = ?');
    $quoteStmt->execute([$quotationId]);
    $quotation = $quoteStmt->fetch(PDO::FETCH_ASSOC);
    if (!$quotation) {
        throw new RuntimeException('Quotation not found.');
    }

    /*
     * Match the Products page's "Total final rate" display:
     * - addition mode: products.total_final_rate
     * - deduction mode: products.final_rate (the Products page displays this
     *   in its Total final rate column for deduction-mode products).
     *
     * The quotation's stored product_id is used, not product-name matching,
     * because multiple product master rows can share the same product name.
     */
    $itemsStmt = $pdo->prepare("
        SELECT
            qi.id,
            qi.product_id,
            qi.description,
            qi.qty,
            p.calculation_mode,
            p.final_rate,
            p.total_final_rate,
            CASE
                WHEN p.calculation_mode = 'addition'
                    THEN COALESCE(NULLIF(p.total_final_rate, 0), p.final_rate)
                ELSE p.final_rate
            END AS displayed_total_final_rate
        FROM quotation_items qi
        LEFT JOIN products p ON p.id = qi.product_id
        WHERE qi.quotation_id = ?
        ORDER BY qi.id ASC
    ");
    $itemsStmt->execute([$quotationId]);
    $rows = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

    $purchaseCost = 0.0;
    $items = [];
    $warnings = [];
    foreach ($rows as $row) {
        $productId = (int)($row['product_id'] ?? 0);
        $qty = (float)$row['qty'];
        if ($productId <= 0 || $row['displayed_total_final_rate'] === null) {
            $warnings[] = 'Cost could not be found for "' . (string)$row['description'] . '". Profit is partial until this quotation item is linked to a product in the product master.';
            continue;
        }

        $unitCost = (float)$row['displayed_total_final_rate'];
        $lineCost = round($qty * $unitCost, 2);
        $purchaseCost += $lineCost;
        $items[] = [
            'description' => (string)$row['description'],
            'qty' => $qty,
            'unit_cost' => round($unitCost, 4),
            'total_cost' => $lineCost
        ];
    }

    $purchaseCost = round($purchaseCost, 2);
    $salesValue = (float)$quotation['grand_total'];
    $profit = round($salesValue - $purchaseCost, 2);
    $margin = $salesValue > 0 ? ($profit / $salesValue) * 100 : 0;

    jsonOut([
        'success' => true,
        'sales_value' => round($salesValue, 2),
        'purchase_cost' => $purchaseCost,
        'profit' => $profit,
        'margin' => round($margin, 2),
        'items' => $items,
        'warnings' => array_values(array_unique($warnings))
    ]);
} catch (Throwable $e) {
    jsonOut(['success' => false, 'message' => $e->getMessage()], 400);
}
