<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';

try {
    $d = jsonInput();
    $date = trim($d['product_date'] ?? '');
    $name = trim($d['product_name'] ?? '');
    $net = (float) ($d['net_rate'] ?? 0);
    $deduction = (float) ($d['deduction_pct'] ?? 0);
    $mode = !empty($d['addition_mode']) ? 'addition' : 'deduction';
    $addition = $mode === 'addition' ? $deduction : 0.0;
    // Liter quantity is applicable only when simple addition mode is enabled.
    $quantity = $mode === 'addition' ? (float) ($d['product_quantity'] ?? 1) : 1.0;
    $gst = (float) ($d['gst_rate'] ?? 18);

    if ($date === '' || $name === '' || $net <= 0 || !is_finite($net)) {
        throw new RuntimeException('Enter a valid product date, name and net rate.');
    }
    if (!in_array($gst, [0.0, 5.0, 12.0, 18.0, 28.0], true)) {
        throw new RuntimeException('Select a valid GST rate.');
    }
    if (!is_finite($deduction) || $deduction < 0 || ($mode === 'deduction' && $deduction >= 100)) {
        throw new RuntimeException($mode === 'addition' ? 'Additional amount must be zero or greater.' : 'Deduction rate must be at least 0 and less than 100.');
    }
    if (!is_finite($quantity) || $quantity <= 0) {
        throw new RuntimeException('Enter a valid number/quantity greater than zero.');
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        throw new RuntimeException('Invalid product date.');
    }

    $divisor = $mode === 'addition' ? 1.0 : (100 - $deduction) / 100;
    // Truncate (never round) adjusted and GST-inclusive rates to 4 decimals.
    $truncate4 = static fn(float $value): float => floor(($value + 1e-10) * 10000) / 10000;
    $adjusted = $mode === 'addition' ? $truncate4($net + $addition) : $truncate4($net / $divisor);
    $final = $truncate4($adjusted * (1 + $gst / 100));
    $totalFinal = $mode === 'addition' ? $truncate4($final * $quantity) : $final;

    $stmt = $pdo->prepare("INSERT INTO products
        (product_date, product_name, net_rate, deduction_pct, deduction_amount, calculation_mode, gst_rate, divisor, adjusted_rate, final_rate, product_quantity, total_final_rate)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$date, $name, $net, $mode === 'deduction' ? $deduction : 0, $addition, $mode, $gst, $divisor, $adjusted, $final, $quantity, $totalFinal]);

    jsonOut(['success' => true, 'message' => 'Product saved successfully.', 'product_id' => (int) $pdo->lastInsertId(), 'final_rate' => $final, 'product_quantity' => $quantity, 'total_final_rate' => $totalFinal]);
} catch (Throwable $e) {
    jsonOut(['success' => false, 'message' => $e instanceof PDOException ? 'Database error while saving product. Run product_purchase_setup.sql first.' : $e->getMessage()], 400);
}
