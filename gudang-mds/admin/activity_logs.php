<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user        = require_role(['admin']);
$baseRoute   = 'admin/activity_logs.php';
$onlyOwnLogs = false;

require_once __DIR__ . '/../includes/activity_logs_module.php';