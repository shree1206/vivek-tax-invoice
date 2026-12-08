<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';

try {
    $d = jsonInput();
    $date = trim($d['product_date'] ?? '');
    $name = trim($d['product_name'] ?? '');
    $net = (float)($d['net_rate'] ?? 0);
    $deduction = (float)($d['deduction_pct'] ?? 0);
    $gst = (float)($d['gst_rate'] ?? 18);

    if ($date === '' || $name === '' || $net <= 0 || !is_finite($net)) {
        throw new RuntimeException('Enter a valid product date, name and net rate.');
    }
    if (!in_array($gst, [0.0, 5.0, 12.0, 18.0, 28.0], true)) {
        throw new RuntimeException('Select a valid GST rate.');
    }
    if (!is_finite($deduction) || $deduction < 0 || $deduction >= 100) {
        throw new RuntimeException('Deduction rate must be at least 0 and less than 100.');
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        throw new RuntimeException('Invalid product date.');
    }

    $divisor = (100 - $deduction) / 100;
    // Truncate (never round) adjusted and GST-inclusive rates to 4 decimals.
    $truncate4 = static fn(float $value): float => floor(($value + 1e-10) * 10000) / 10000;
    $adjusted = $truncate4($net / $divisor);
    $final = $truncate4($adjusted * (1 + $gst / 100));

    $stmt = $pdo->prepare("INSERT INTO products
        (product_date, product_name, net_rate, deduction_pct, gst_rate, divisor, adjusted_rate, final_rate)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$date, $name, $net, $deduction, $gst, $divisor, $adjusted, $final]);

    jsonOut(['success' => true, 'message' => 'Product saved successfully.', 'product_id' => (int)$pdo->lastInsertId(), 'final_rate' => $final]);
} catch (Throwable $e) {
    jsonOut(['success' => false, 'message' => $e instanceof PDOException ? 'Database error while saving product. Run product_purchase_setup.sql first.' : $e->getMessage()], 400);
}
