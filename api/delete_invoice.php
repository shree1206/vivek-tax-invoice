<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';
try {
    $d = jsonInput();
    $id = (int) ($d['id'] ?? 0);
    if (!$id)
        throw new RuntimeException('Invalid invoice.');
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT id FROM invoices WHERE id=? FOR UPDATE');
    $q->execute([$id]);
    if (!$q->fetch())
        throw new RuntimeException('Invoice not found.');
    $p = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE invoice_id=?');
    $p->execute([$id]);
    if ((int) $p->fetchColumn() > 0)
        throw new RuntimeException('This invoice has recorded payments. Remove or reallocate those payments before deleting the invoice.');
    $pdo->prepare('DELETE FROM invoices WHERE id=?')->execute([$id]);
    $pdo->commit();
    jsonOut(['success' => true, 'message' => 'Invoice deleted.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction())
        $pdo->rollBack();
    jsonOut(['success' => false, 'message' => $e->getMessage()], 400);
}
