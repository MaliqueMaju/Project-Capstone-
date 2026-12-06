<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user       = require_role(['pimpinan']);
$reportType = 'masuk';
$baseRoute  = 'pimpinan/laporan_masuk.php';

require_once __DIR__ . '/../includes/laporan_module.php';