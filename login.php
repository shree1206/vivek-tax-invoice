<?php

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';

if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['login_csrf'], $token)) {
        $error = 'Invalid request. Please refresh and try again.';
    } else {

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = 'Enter username and password.';
        } else {

            $stmt = $pdo->prepare(
                "SELECT id, name, username, password, is_active
                 FROM users
                 WHERE username = ?
                 LIMIT 1"
            );

            $stmt->execute([$username]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                $user &&
                (int) $user['is_active'] === 1 &&
                password_verify($password, $user['password'])
            ) {

                // Prevent session fixation
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['name'] = $user['name'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['last_activity'] = time();

                unset($_SESSION['login_csrf']);

                $redirect = $_SESSION['redirect_after_login'] ?? 'index.php';
                unset($_SESSION['redirect_after_login']);

                // Only allow local application paths
                if (
                    !is_string($redirect) ||
                    $redirect === '' ||
                    $redirect[0] !== '/' ||
                    str_starts_with($redirect, '//') ||
                    str_contains($redirect, "\r") ||
                    str_contains($redirect, "\n")
                ) {
                    $redirect = 'index.php';
                }

                header('Location: ' . $redirect);
                exit;

            } else {
                $error = 'Invalid username or password.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | Vivek Enterprises</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .login-wrapper {
            max-width: 420px;
            margin: 70px auto;
        }

        .login-wrapper .panel {
            padding: 30px;
        }

        .login-wrapper input {
            width: 100%;
            box-sizing: border-box;
            margin: 8px 0 18px;
        }

        .login-wrapper button {
            width: 100%;
        }

        .login-error {
            color: #dc2626;
            margin-bottom: 15px;
        }

        .login-success {
            color: #15803d;
            margin-bottom: 15px;
        }

        .login-input {
            width: 100%;
            border: 1px solid #dfe4ed;
            border-radius: 8px;
            padding: 11px 12px;
            font: 500 13px 'DM Sans';
            color: var(--ink);
            outline: none;
            background: #fff;
            min-width: 0;
        }
    </style>
</head>

<body>

    <main class="container">

        <div class="login-wrapper">

            <section class="panel">

                <div style="text-align:center;margin-bottom:25px">
                    <h1>VIVEK ENTERPRISES</h1>
                    <p class="muted">Invoice Management System</p>
                </div>

                <?php if (isset($_GET['created'])): ?>
                    <p class="login-success">
                        Administrator created successfully. Please login.
                    </p>
                <?php endif; ?>

                <?php if ($error): ?>
                    <p class="login-error">
                        <?= h($error) ?>
                    </p>
                <?php endif; ?>

                <form method="POST">

                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['login_csrf']) ?>">

                    <label>Username</label>

                    <input type="text" name="username" placeholder="Enter username" autocomplete="username"
                        class="login-input" required>

                    <label>Password</label>

                    <input type="password" name="password" placeholder="Enter password" autocomplete="current-password"
                        class="login-input" required>

                    <button type="submit" class="btn">
                        Login
                    </button>

                </form>

            </section>

        </div>

    </main>

</body>

</html>