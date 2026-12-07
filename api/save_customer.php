<?php 
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';
try {
    $d = jsonInput();
    $name = trim($d['name'] ?? '');
    if (!$name)
        throw new RuntimeException('Customer name is required.');
    $opening = round((float) ($d['opening_balance'] ?? 0), 2);
    $id = (int) ($d['id'] ?? 0);
    if ($id) {
        $s = $pdo->prepare('UPDATE customers SET name=?,phone=?,gstin=?,address=?,opening_balance=? WHERE id=?');
        $s->execute([$name, trim($d['phone'] ?? '') ?: null, trim($d['gstin'] ?? '') ?: null, trim($d['address'] ?? '') ?: null, $opening, $id]);
    } else {
        $s = $pdo->prepare('INSERT INTO customers(name,phone,gstin,address,opening_balance) VALUES(?,?,?,?,?)');
        $s->execute([$name, trim($d['phone'] ?? '') ?: null, trim($d['gstin'] ?? '') ?: null, trim($d['address'] ?? '') ?: null, $opening]);
    }
    jsonOut(['success' => true, 'message' => 'Customer saved.']);
} catch (Throwable $e) {
    jsonOut(['success' => false, 'message' => $e->getMessage()], 400);
}
