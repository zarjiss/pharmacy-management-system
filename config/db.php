<?php
declare(strict_types=1);

/**
 * Pharmacy Management System - Configuration, PDO Connection & Security Helpers
 */

// Application Identity (used across UI and Printable Invoices)
define('PHARMACY_NAME', 'Zarjis Pharmacy');
define('PHARMACY_ADDRESS', 'Ukilpara, Naogaon, Bangladesh');
define('PHARMACY_PHONE', '+880 1764-636750');
define('CURRENCY_SYMBOL', '৳');

// Set timezone to align PHP dates with local MySQL CURDATE()/NOW()
date_default_timezone_set('Asia/Dhaka');

// Hardened Session Configuration
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

// Database Configuration (Default XAMPP settings)
$dbHost    = '127.0.0.1';
$dbName    = 'pharmacy_db';
$dbUser    = 'root';
$dbPass    = '';
$dbCharset = 'utf8mb4';

$dsn = "mysql:host={$dbHost};dbname={$dbName};charset={$dbCharset}";

$pdoOptions = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false, // Enforce real MySQL prepared statements
];

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $pdoOptions);
} catch (PDOException $e) {
    http_response_code(500);
    error_log('Database connection failed: ' . $e->getMessage());
    exit('Database connection error. Please ensure MySQL is running in XAMPP and pharmacy_db is imported.');
}

/**
 * Strict Access Control: Call at the top of every protected internal page.
 */
function requireAuth(): void
{
    if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_username'])) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Generate or retrieve the active session CSRF token.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Timing-safe CSRF token verification for POST requests.
 */
function verifyCsrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * XSS-safe HTML output helper.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format currency consistently across views and invoices.
 */
function formatMoney(float|int|string $amount): string
{
    return CURRENCY_SYMBOL . number_format((float)$amount, 2);
}

/**
 * Store a one-time flash message in the session.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type, // 'success' | 'error' | 'warning'
        'message' => $message,
    ];
}

/**
 * Retrieve and clear the current flash message.
 */
function getFlash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}
