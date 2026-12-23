<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';
try {
    $kind = strtolower(trim($_GET['kind'] ?? ''));
    $keyword = $kind === 'stand' ? 'stand' : ($kind === 'assembly' ? 'assembly' : '');
    if (!$keyword) throw new RuntimeException('Invalid accessory type.');
    $stmt = $pdo->prepare("SELECT p.id AS product_id,p.product_name,pp.id AS purchase_id,pp.purchase_date,pp.quantity-COALESCE(a.qty,0) AS available_quantity,pp.final_rate FROM products p JOIN product_purchases pp ON pp.product_id=p.id LEFT JOIN (SELECT purchase_id,SUM(quantity) qty FROM invoice_stock_allocations GROUP BY purchase_id) a ON a.purchase_id=pp.id WHERE p.is_active=1 AND LOWER(p.product_name) LIKE ? AND pp.quantity-COALESCE(a.qty,0)>0 ORDER BY pp.purchase_date,p.id,pp.id");
    $stmt->execute(['%'.$keyword.'%']);
    jsonOut(['success'=>true,'batches'=>$stmt->fetchAll(PDO::FETCH_ASSOC)]);
} catch(Throwable $e) { jsonOut(['success'=>false,'message'=>$e->getMessage()],400); }
