<?php

require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__.'/../includes/functions.php';
header('Content-Type: application/json; charset=utf-8');

try {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException('Invalid request method.');
    }

    $d = json_decode(file_get_contents('php://input'), true);

    $id = (int)($d['id'] ?? 0);

    if ($id <= 0) {
        throw new RuntimeException('Invalid quotation ID.');
    }

    // Check whether quotation exists
    $stmt = $pdo->prepare("
        SELECT id, status
        FROM quotations
        WHERE id = ?
    ");

    $stmt->execute([$id]);
    $quotation = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$quotation) {
        throw new RuntimeException('Quotation not found.');
    }

    // Converted quotations cannot be deleted
    if ($quotation['status'] === 'converted') {
        throw new RuntimeException('Converted quotations cannot be deleted.');
    }

    $pdo->beginTransaction();

    // Delete quotation items first
    $stmt = $pdo->prepare("
        DELETE FROM quotation_items
        WHERE quotation_id = ?
    ");

    $stmt->execute([$id]);

    // Delete quotation
    $stmt = $pdo->prepare("
        DELETE FROM quotations
        WHERE id = ?
    ");

    $stmt->execute([$id]);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Quotation deleted successfully.'
    ]);
} catch (Throwable $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
