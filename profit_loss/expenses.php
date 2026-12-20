<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/profit_functions.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['pl_csrf'])) $_SESSION['pl_csrf'] = bin2hex(random_bytes(32));
function e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['pl_csrf'], $token)) {
        http_response_code(403);
        exit('Invalid request token.');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $date = $_POST['expense_date'] ?? '';
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $amount = (float)($_POST['amount'] ?? 0);
        $method = $_POST['payment_method'] ?? 'Cash';
        $allowed = array('Cash', 'UPI', 'Bank Transfer', 'Cheque', 'Other');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $category === '' || $amount <= 0 || !in_array($method, $allowed, true)) {
            $error = 'Please enter a valid date, category, amount and payment method.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO business_expenses (expense_date, category, description, amount, payment_method, reference_no) VALUES (?,?,?,?,?,?)');
            $stmt->execute(array($date, $category, $description ?: null, $amount, $method, trim($_POST['reference_no'] ?? '') ?: null));
            $success = 'Expense saved successfully.';
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('DELETE FROM business_expenses WHERE id=?');
            $stmt->execute(array($id));
            $success = 'Expense deleted.';
        }
    }
}
list($startDate, $endDate) = pl_date_range();
$stmt = $pdo->prepare('SELECT * FROM business_expenses WHERE expense_date BETWEEN ? AND ? ORDER BY expense_date DESC, id DESC');
$stmt->execute(array($startDate, $endDate));
$expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
$total = 0;
foreach ($expenses as $x) $total += (float)$x['amount'];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Business Expenses | Vivek Enterprises</title>
    <link rel="stylesheet" href="assets/css/profit_loss.css">
</head>

<body>
    <header class="topbar"><a class="brand" href="index.php">VE</a>
        <div class="brand-copy"><strong>Vivek Enterprises</strong><span>Business expenses</span></div>
        <nav><a href="index.php">P&amp;L Dashboard</a><a href="expenses.php" class="active">Business Expenses</a><a href="../invoices.php">Invoices</a></nav>
    </header>
    <main class="container">
        <section class="heading">
            <div>
                <p class="eyebrow">EXPENSE MANAGEMENT</p>
                <h1>Business Expenses</h1>
                <p class="muted">Record operating expenses used in net profit calculation.</p>
            </div>
        </section>
        <?php if ($error): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?><?php if ($success): ?><div class="notice success"><?= e($success) ?></div><?php endif; ?>
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h2>Add new expense</h2>
                    <p class="muted">Enter expenses such as rent, electricity, transport and labour.</p>
                </div>
            </div>
            <form method="post" class="expense-form"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['pl_csrf']) ?>"><input type="hidden" name="action" value="add">
                <label>Date<input type="date" name="expense_date" value="<?= date('Y-m-d') ?>" required></label>
                <label>Category<select name="category" required>
                        <option value="">Select category</option>
                        <option>Shop Rent</option>
                        <option>Electricity</option>
                        <option>Transportation</option>
                        <option>Labour</option>
                        <option>Loading / Unloading</option>
                        <option>Packaging</option>
                        <option>Repair & Maintenance</option>
                        <option>Telephone / Internet</option>
                        <option>Other</option>
                    </select></label>
                <label>Amount (₹)<input type="number" name="amount" min="0.01" step="0.01" required></label>
                <label>Payment method<select name="payment_method">
                        <option>Cash</option>
                        <option>UPI</option>
                        <option>Bank Transfer</option>
                        <option>Cheque</option>
                        <option>Other</option>
                    </select></label>
                <label class="wide">Description<input type="text" name="description" maxlength="255" placeholder="Optional details"></label>
                <label>Reference no.<input type="text" name="reference_no" maxlength="100"></label>
                <div class="form-action"><button class="button" type="submit">Save expense</button></div>
            </form>
        </section>
        <form class="filters" method="get"><label>From <input type="date" name="start_date" value="<?= e($startDate) ?>"></label><label>To <input type="date" name="end_date" value="<?= e($endDate) ?>"></label><button class="button">Apply filter</button></form>
        <section class="panel">
            <div class="panel-heading">
                <h2>Expense history</h2><strong><?= pl_money($total) ?> total</strong>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Category</th>
                            <th>Description</th>
                            <th>Payment</th>
                            <th>Reference</th>
                            <th>Amount</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$expenses): ?><tr>
                                <td colspan="7" class="empty">No expenses recorded for this period.</td>
                            </tr><?php endif; ?>
                        <?php foreach ($expenses as $x): ?><tr>
                                <td><?= e($x['expense_date']) ?></td>
                                <td><?= e($x['category']) ?></td>
                                <td><?= e($x['description']) ?></td>
                                <td><?= e($x['payment_method']) ?></td>
                                <td><?= e($x['reference_no']) ?></td>
                                <td><?= pl_money($x['amount']) ?></td>
                                <td>
                                    <form method="post" onsubmit="return confirm('Delete this expense?')"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['pl_csrf']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button class="button danger small">Delete</button></form>
                                </td>
                            </tr><?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>

</html>