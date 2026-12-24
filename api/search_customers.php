<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json; charset=utf-8');
try {
    $term = trim($_GET['q'] ?? '');
    if (strlen($term) < 2) jsonOut(['success' => true, 'customers' => []]);
    $s = $pdo->prepare('SELECT id,name,phone,gstin,address FROM customers WHERE name LIKE ? OR phone LIKE ? ORDER BY name LIMIT 12');
    $like = '%' . $term . '%';
    $s->execute([$like, $like]);
    jsonOut(['success' => true, 'customers' => $s->fetchAll(PDO::FETCH_ASSOC)]);
} catch (Throwable $e) {
    jsonOut(['success' => false, 'message' => 'Unable to search customers.'], 400);
}
