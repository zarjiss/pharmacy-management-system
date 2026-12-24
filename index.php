<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit;
