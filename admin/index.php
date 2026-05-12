<?php
require_once '../config/security.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /daniel/project/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: /daniel/project/index.php');
    exit;
}

header('Location: /daniel/project/admin/dashboard.php');
exit;
