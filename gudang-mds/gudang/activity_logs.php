<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user        = require_role(['admin_gudang']);
$baseRoute   = 'gudang/activity_logs.php';
$onlyOwnLogs = true;

require_once __DIR__ . '/../includes/activity_logs_module.php';