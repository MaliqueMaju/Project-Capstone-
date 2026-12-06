<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    if ((int) ($_SESSION['must_change_password'] ?? 0) === 1) {
        redirect('auth/change_password.php');
    }
    redirect(dashboard_path_by_role($_SESSION['user_role']));
}

redirect('auth/login.php');