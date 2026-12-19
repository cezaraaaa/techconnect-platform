<?php

require_once __DIR__ . '/../config/database.php';

// Start the session if it is not already active.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
    ]);

    session_start();
}

// Base URL of the application.
const BASE_URL = '/women_fintech/';

// Establish and reuse the database connection.
function db() {
    static $connection = null;

    if ($connection === null) {
        $database = new Database();
        $connection = $database->getConnection();

        if (!$connection) {
            throw new RuntimeException('Database unavailable.');
        }
    }

    return $connection;
}

// Escape values before displaying them in HTML.
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Retrieve a string from a POST request.
function post_string($name) {
    return isset($_POST[$name]) && is_string($_POST[$name])
        ? $_POST[$name] : '';
}

// Retrieve a string from a GET request.
function get_string($name) {
    return isset($_GET[$name]) && is_string($_GET[$name])
        ? trim($_GET[$name]) : '';
}

// Redirect to another page.
function redirect($path) {
    header('Location: ' . BASE_URL . $path);
    exit;
}

// Generate a security token for forms.
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

// Validate the security token.
function verify_csrf() {
    if (!hash_equals(csrf_token(), post_string('csrf_token'))) {
        http_response_code(403);
        exit('Invalid form token. Reload the page and try again.');
    }
}

// Retrieve the currently authenticated user.
function current_user() {
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }

    $loaded = true;

    if (!empty($_SESSION['user_id'])) {
        $stmt = db()->prepare(
            "SELECT id, first_name, last_name, email, role, status,
                    profession, company, expertise, linkedin_profile, bio,
                    profile_photo, experience_years, created_at
             FROM members
             WHERE id = ? AND status = 'active'"
        );

        $stmt->execute([$_SESSION['user_id']]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if (!$user) {
            unset(
                $_SESSION['user_id'],
                $_SESSION['role'],
                $_SESSION['first_name']
            );
        } else {
            $_SESSION['role'] = $user['role'];
            $_SESSION['first_name'] = $user['first_name'];
        }
    }

    return $user;
}

// Restrict access to authenticated users.
function require_login() {
    $user = current_user();

    if (!$user) {
        redirect('modules/users/login.php');
    }

    return $user;
}

// Restrict access based on user roles.
function require_role($roles) {
    $user = require_login();

    if (!in_array($user['role'], (array) $roles, true)) {
        http_response_code(403);
        exit('Access denied.');
    }

    return $user;
}

// Return the URL of a valid profile image.
function profile_photo_url($path) {
    if (is_string($path) &&
        preg_match(
            '~^uploads/profiles/[a-f0-9]{32}\.(jpg|png|webp)$~D',
            $path
        )) {
        return BASE_URL . $path;
    }

    return null;
}