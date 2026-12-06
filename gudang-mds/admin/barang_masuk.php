<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user      = require_role(['admin']);
$baseRoute = 'admin/barang_masuk.php';

require_once __DIR__ . '/../includes/barang_masuk_module.php';