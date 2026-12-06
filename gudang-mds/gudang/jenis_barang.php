<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user      = require_role(['admin_gudang']);
$baseRoute = 'gudang/jenis_barang.php';

require_once __DIR__ . '/../includes/jenis_barang_module.php';