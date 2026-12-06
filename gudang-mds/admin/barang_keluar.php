<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user      = require_role(['admin']);
$baseRoute = 'admin/barang_keluar.php';

require_once __DIR__ . '/../includes/barang_keluar_module.php';