
<?php

require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();

require_once __DIR__ . '/../includes/functions.php';

try {

    $search = trim($_GET['q'] ?? '');

    if ($search === '') {
        jsonOut([
            'success' => true,
            'products' => []
        ]);
    }

    $stmt = $pdo->prepare("
        SELECT
            p.id AS product_id,
            p.product_name,

            pp.id AS purchase_id,
            pp.purchase_date,

            pp.quantity AS purchase_quantity,

            COALESCE(alloc.allocated_quantity, 0)
                AS allocated_quantity,

            GREATEST(
                0,
                pp.quantity - COALESCE(alloc.allocated_quantity, 0)
            ) AS available_quantity

        FROM products p

        INNER JOIN product_purchases pp
            ON pp.product_id = p.id

        LEFT JOIN (
            SELECT
                product_id,
                purchase_id,
                SUM(quantity) AS allocated_quantity

            FROM invoice_stock_allocations

            GROUP BY
                product_id,
                purchase_id

        ) alloc
            ON alloc.product_id = pp.product_id
            AND alloc.purchase_id = pp.id

        WHERE
            p.is_active = 1
            AND p.product_name LIKE ?

        ORDER BY
            p.product_name ASC,
            pp.purchase_date ASC,
            pp.id ASC

        LIMIT 50
    ");

    $stmt->execute([
        '%' . $search . '%'
    ]);

    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as &$product) {

        $product['product_id'] = (int) $product['product_id'];

        $product['purchase_id'] = (int) $product['purchase_id'];

        $product['purchase_quantity'] =
            (float) $product['purchase_quantity'];

        $product['allocated_quantity'] =
            (float) $product['allocated_quantity'];

        $product['available_quantity'] =
            (float) $product['available_quantity'];
    }

    unset($product);

    jsonOut([
        'success' => true,
        'products' => $products
    ]);
} catch (Throwable $e) {

    error_log('Product search error: ' . $e->getMessage());

    jsonOut([
        'success' => false,
        'message' => 'Unable to search products.'
    ], 500);
}
