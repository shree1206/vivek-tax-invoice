
<?php

require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {

    // Fetch one exact product using its ID
    if (isset($_GET['id'])) {

        $id = (int) $_GET['id'];

        if ($id <= 0) {
            throw new Exception('Invalid product ID.');
        }

        $stmt = $pdo->prepare("
            SELECT
                id,
                product_date,
                product_name,
                net_rate,
                deduction_pct,
                deduction_amount,
                calculation_mode,
                gst_rate,
                divisor,
                adjusted_rate,
                final_rate,
                is_tank_only,
                product_quantity,
                total_final_rate
            FROM products
            WHERE id = ?
              AND is_active = 1
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new Exception('Product not found or inactive.');
        }

        echo json_encode([
            'success' => true,
            'product' => $product
        ]);

        exit;
    }


    // Live product search
    $search = trim($_GET['q'] ?? '');

    if ($search === '') {

        echo json_encode([
            'success' => true,
            'products' => []
        ]);

        exit;
    }


    $stmt = $pdo->prepare("
        SELECT
            id,
            product_date,
            product_name
        FROM products
        WHERE is_active = 1
          AND product_name LIKE ?
        ORDER BY
            product_date DESC,
            id DESC
        LIMIT 20
    ");

    $stmt->execute([
        '%' . $search . '%'
    ]);

    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'products' => $products
    ]);

    exit;
} catch (Throwable $e) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);

    exit;
}
