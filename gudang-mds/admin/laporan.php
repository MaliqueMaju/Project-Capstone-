<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user       = require_role(['admin']);
$reportType = (($_GET['jenis'] ?? 'masuk') === 'stok') ? 'stok' : 'masuk';
$baseRoute  = 'admin/laporan.php?jenis=' . $reportType;

require_once __DIR__ . '/../includes/laporan_module.php';