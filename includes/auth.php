<?php

if (session_status() === PHP_SESSION_NONE) {
    // Secure session cookie configuration
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

/**
 * Check whether user is authenticated.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id'])
        && isset($_SESSION['username']);
}

/**
 * Protect normal PHP pages.
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        $currentUrl = $_SERVER['REQUEST_URI'] ?? 'index.php';

        $_SESSION['redirect_after_login'] = $currentUrl;

        header('Location: login.php');
        exit;
    }
}

/**
 * Protect AJAX/API endpoints.
 * Return JSON instead of redirecting.
 */
function requireApiLogin(): void
{
    if (!isLoggedIn()) {
        http_response_code(401);
        header('Content-Type: application/json');

        echo json_encode([
            'success' => false,
            'message' => 'Session expired. Please login again.'
        ]);

        exit;
    }
}

/**
 * Get logged-in user details.
 */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'id' => $_SESSION['user_id'],
        'name' => $_SESSION['name'] ?? '',
        'username' => $_SESSION['username']
    ];
}
