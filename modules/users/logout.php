<?php

require_once __DIR__ . '/../../includes/auth.php';

// Allow logout only through a POST request.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);
    exit('Use the Logout button.');
}

verify_csrf();

// Remove all session variables.
$_SESSION = [];

// Remove the session cookie.
if (ini_get('session.use_cookies')) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy the current session.
session_destroy();

// Redirect to the home page.
redirect('index.php');