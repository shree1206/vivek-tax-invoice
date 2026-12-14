
<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

try {

    $search = trim($_GET['q'] ?? '');
    $dateFrom = trim($_GET['date_from'] ?? '');
    $dateTo = trim($_GET['date_to'] ?? '');

    $validDate = function ($date) {
        if ($date === '') {
            return true;
        }

        $d = DateTime::createFromFormat('!Y-m-d', $date);

        return $d && $d->format('Y-m-d') === $date;
    };

    if (!$validDate($dateFrom) || !$validDate($dateTo)) {
        throw new Exception('Invalid date filter.');
    }

    if ($dateFrom && $dateTo && $dateFrom > $dateTo) {
        [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
    }

    $where = [];
    $params = [];

    if ($dateFrom !== '') {
        $where[] = 'pp.purchase_date >= :date_from';
        $params[':date_from'] = $dateFrom;
    }

    if ($dateTo !== '') {
        $where[] = 'pp.purchase_date <= :date_to';
        $params[':date_to'] = $dateTo;
    }

    if ($search !== '') {

        $where[] = '(
            p.product_name LIKE :search_product
            OR pp.reference_no LIKE :search_reference
            OR pp.payment_method LIKE :search_payment
            OR pp.notes LIKE :search_notes
            OR CAST(pp.id AS CHAR) LIKE :search_id
        )';

        $keyword = '%' . $search . '%';

        $params[':search_product'] = $keyword;
        $params[':search_reference'] = $keyword;
        $params[':search_payment'] = $keyword;
        $params[':search_notes'] = $keyword;
        $params[':search_id'] = $keyword;
    }

    $whereSql = $where
        ? 'WHERE ' . implode(' AND ', $where)
        : '';

    $stmt = $pdo->prepare("
        SELECT
            pp.*,
            p.product_name
        FROM product_purchases pp
        JOIN products p ON p.id = pp.product_id
        $whereSql
        ORDER BY pp.purchase_date DESC, pp.id DESC
    ");

    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalQuantity = 0;
    $totalAmount = 0;

    $html = '';

    foreach ($rows as $r) {

        $totalQuantity += (float) $r['quantity'];
        $totalAmount += (float) $r['total_amount'];

        $editData = [
            'id' => (int) $r['id'],
            'purchase_date' => $r['purchase_date'],
            'product_id' => (int) $r['product_id'],
            'quantity' => $r['quantity'],
            'amount_paid' => $r['amount_paid'],
            'payment_method' => $r['payment_method'],
            'reference_no' => $r['reference_no'],
            'notes' => $r['notes']
        ];

        $editJson = htmlspecialchars(
            json_encode(
                $editData,
                JSON_HEX_APOS |
                JSON_HEX_QUOT |
                JSON_HEX_TAG |
                JSON_HEX_AMP
            ),
            ENT_QUOTES,
            'UTF-8'
        );

        $html .= '<tr data-search="' .
            htmlspecialchars(
                strtolower($r['product_name'] . ' ' . ($r['reference_no'] ?? '')),
                ENT_QUOTES,
                'UTF-8'
            ) . '">';

        $html .= '<td>' .
            htmlspecialchars(date('d-m-Y', strtotime($r['purchase_date']))) .
            '</td>';

        $html .= '<td><b>' .
            htmlspecialchars($r['product_name']) .
            '</b></td>';

        $html .= '<td>' .
            htmlspecialchars($r['quantity']) .
            '</td>';

        $html .= '<td>₹ ' .
            number_format((float) $r['final_rate'], 4, '.', ',') .
            '</td>';

        $html .= '<td>₹ ' .
            number_format((float) $r['total_amount'], 2, '.', ',') .
            '</td>';

        $html .= '<td>
            <div class="purchase-actions">

                <button
                    type="button"
                    class="btn btn-light edit-purchase"
                    data-purchase="' . $editJson . '">
                    Edit
                </button>

                <a
                    class="text-link"
                    href="product_purchase_view.php?id=' . (int) $r['id'] . '">
                    View
                </a>

            </div>
        </td>';

        $html .= '</tr>';
    }

    if (!$rows) {
        $html = '<tr>
            <td colspan="6" class="empty">
                No purchase entries found.
            </td>
        </tr>';
    }

    echo json_encode([
        'success' => true,
        'html' => $html,
        'total_records' => count($rows),
        'total_quantity' => number_format($totalQuantity, 3, '.', ','),
        'total_amount' => number_format($totalAmount, 2, '.', ',')
    ]);

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to search purchase records.'
    ]);
}
