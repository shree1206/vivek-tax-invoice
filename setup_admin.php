<?php

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$count = (int) $pdo->query(
    "SELECT COUNT(*) FROM users"
)->fetchColumn();

if ($count > 0) {
    header('Location: login.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($name === '' || $username === '' || $password === '') {
        $error = 'All fields are required.';
    } elseif (strlen($password) < 12) {
        $error = 'Password must contain at least 12 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {

        try {
            $pdo->beginTransaction();

            // Lock the user table's creation path using a database lock.
            $existing = (int) $pdo->query(
                "SELECT COUNT(*) FROM users FOR UPDATE"
            )->fetchColumn();

            if ($existing > 0) {
                throw new RuntimeException(
                    'Administrator account already exists.'
                );
            }

            $hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare(
                "INSERT INTO users
                (name, username, password, role, is_active)
                VALUES (?, ?, ?, 'admin', 1)"
            );

            $stmt->execute([
                $name,
                $username,
                $hash
            ]);

            $pdo->commit();

            header('Location: login.php?created=1');
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = 'Unable to create administrator. '
                . 'Please check the username and try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create Administrator</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <main class="container">
        <section class="panel">

            <h1>Create Administrator</h1>

            <p>Set up your first application administrator.</p>

            <?php if ($error): ?>
                <p class="error">
                    <?= h($error) ?>
                </p>
            <?php endif; ?>

            <form method="POST" autocomplete="off">

                <label>Name</label>
                <input type="text" name="name" required>

                <label>Username</label>
                <input type="text" name="username" required autocomplete="username">

                <label>Password</label>
                <input type="password" name="password" minlength="12" required autocomplete="new-password">

                <label>Confirm Password</label>
                <input type="password" name="confirm_password" minlength="12" required autocomplete="new-password">

                <button type="submit" class="btn">
                    Create Administrator
                </button>

            </form>

        </section>
    </main>

</body>

</html>