<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user       = require_role(['pimpinan']);
$reportType = 'stok';
$baseRoute  = 'pimpinan/laporan_stok.php';

require_once __DIR__ . '/../includes/laporan_module.php';