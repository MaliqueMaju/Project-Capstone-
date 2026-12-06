<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

// Jika sudah login, langsung arahkan sesuai status password / role
if (is_logged_in()) {
    if ((int) ($_SESSION['must_change_password'] ?? 0) === 1) {
        redirect('auth/change_password.php');
    }
    redirect(dashboard_path_by_role($_SESSION['user_role']));
}

$settings = get_app_settings($pdo);
$error    = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            $stmt = $pdo->prepare("
                SELECT id, username, password, nama_lengkap, role, is_active, must_change_password
                FROM users
                WHERE username = :username
                LIMIT 1
            ");
            $stmt->execute([':username' => $username]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password'])) {
                $error = 'Username atau password yang Anda masukkan salah.';
            } elseif ((int) $user['is_active'] !== 1) {
                $error = 'Akun Anda sedang dinonaktifkan. Hubungi Administrator untuk mengaktifkan kembali.';
            } else {
                // Regenerasi ID session untuk mencegah serangan session fixation
                session_regenerate_id(true);

                $_SESSION['user_id']              = (int) $user['id'];
                $_SESSION['user_username']        = $user['username'];
                $_SESSION['user_nama']            = $user['nama_lengkap'];
                $_SESSION['user_role']            = $user['role'];
                $_SESSION['must_change_password'] = (int) $user['must_change_password'];

                // Perbarui waktu login terakhir
                $updateStmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = :id");
                $updateStmt->execute([':id' => (int) $user['id']]);

                // Catat aktivitas login
                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Login',
                    'Berhasil masuk ke sistem melalui halaman login.'
                );

                // Jika masih memakai password awal, wajib ganti password terlebih dahulu
                if ((int) $user['must_change_password'] === 1) {
                    set_flash('warning', 'Login berhasil. Silakan ganti password awal Anda untuk melanjutkan.');
                    redirect('auth/change_password.php');
                }

                set_flash('success', 'Selamat datang, ' . $user['nama_lengkap'] . '.');
                redirect(dashboard_path_by_role($user['role']));
            }
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= e($settings['app_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --mds-navy: #0f2942;
            --mds-navy-dark: #081827;
            --mds-navy-light: #163e63;
            --mds-cyan: #0ea5e9;
        }
        * {
            box-sizing: border-box;
        }
        body {
            min-height: 100vh;
            margin: 0;
            background: radial-gradient(circle at top right, #18446c 0%, var(--mds-navy) 45%, var(--mds-navy-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .login-wrapper {
            width: 100%;
            max-width: 960px;
            border-radius: 18px;
            overflow: hidden;
            background: #ffffff;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.42);
        }
        .brand-panel {
            background: linear-gradient(165deg, #0d263e 0%, #113456 60%, #0a1f33 100%);
            color: #ffffff;
            padding: 44px 36px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            height: 100%;
        }
        .brand-logo {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            background: rgba(14, 165, 233, 0.16);
            border: 1px solid rgba(56, 189, 248, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            color: #38bdf8;
            margin-bottom: 20px;
        }
        .brand-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: #7dd3fc;
            background: rgba(14, 165, 233, 0.14);
            border: 1px solid rgba(56, 189, 248, 0.25);
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 14px;
        }
        .brand-title {
            font-size: 22px;
            font-weight: 700;
            line-height: 1.3;
            margin-bottom: 10px;
            color: #ffffff;
        }
        .brand-desc {
            font-size: 13.5px;
            line-height: 1.6;
            color: #cbd5e1;
            margin-bottom: 0;
        }
        .feature-list {
            margin-top: 32px;
            padding-top: 22px;
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .feature-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }
        .feature-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: rgba(56, 189, 248, 0.14);
            color: #38bdf8;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            flex-shrink: 0;
            margin-top: 1px;
        }
        .feature-text-title {
            font-size: 13px;
            font-weight: 600;
            color: #f8fafc;
            line-height: 1.3;
            margin-bottom: 2px;
        }
        .feature-text-sub {
            font-size: 12px;
            color: #94a3b8;
            line-height: 1.4;
        }
        .form-panel {
            padding: 48px 44px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            height: 100%;
        }
        .form-heading {
            font-size: 24px;
            font-weight: 700;
            color: var(--mds-navy);
            margin-bottom: 6px;
        }
        .form-sub {
            font-size: 14px;
            color: #64748b;
            margin-bottom: 28px;
        }
        .input-group-erp .input-group-text {
            background-color: #f8fafc;
            border-color: #cbd5e1;
            color: #64748b;
            padding-left: 14px;
            padding-right: 14px;
        }
        .input-group-erp .form-control {
            border-color: #cbd5e1;
            padding: 11px 14px;
            font-size: 14px;
        }
        .input-group-erp .form-control:focus {
            border-color: var(--mds-cyan);
            box-shadow: 0 0 0 0.2rem rgba(14, 165, 233, 0.18);
        }
        .input-group-erp .btn-toggle-pwd {
            border-color: #cbd5e1;
            color: #64748b;
            background-color: #f8fafc;
            padding-left: 14px;
            padding-right: 14px;
        }
        .input-group-erp .btn-toggle-pwd:hover {
            background-color: #e2e8f0;
            color: var(--mds-navy);
        }
        .btn-navy {
            background-color: var(--mds-navy);
            border-color: var(--mds-navy);
            color: #ffffff;
            font-weight: 600;
            font-size: 15px;
            padding: 12px 18px;
            border-radius: 10px;
            transition: background-color 0.2s ease, transform 0.1s ease;
        }
        .btn-navy:hover {
            background-color: var(--mds-navy-light);
            border-color: var(--mds-navy-light);
            color: #ffffff;
        }
        .btn-navy:active {
            transform: scale(0.99);
        }
        .login-footer {
            margin-top: 32px;
            padding-top: 18px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            font-size: 12px;
            color: #94a3b8;
        }
        @media (max-width: 991.98px) {
            .brand-panel {
                padding: 32px 26px;
            }
            .form-panel {
                padding: 34px 26px;
            }
        }
    </style>
</head>
<body>
    <div class="login-wrapper">
        <div class="row g-0 align-items-stretch">
            <!-- Panel Identitas Perusahaan -->
            <div class="col-lg-5">
                <div class="brand-panel">
                    <div>
                        <div class="brand-logo">
                            <i class="bi bi-droplet-half"></i>
                        </div>
                        <span class="brand-badge">Warehouse Management System</span>
                        <h1 class="brand-title"><?= e($settings['company_name']); ?></h1>
                        <p class="brand-desc">
                            <?= e($settings['app_name']); ?> untuk pengelolaan persediaan pelumas alat berat (oli dan grease) secara terintegrasi dan akurat.
                        </p>
                    </div>

                    <div class="feature-list">
                        <div class="feature-item">
                            <div class="feature-icon">
                                <i class="bi bi-shield-check"></i>
                            </div>
                            <div>
                                <div class="feature-text-title">Akses 3 Role Terpisah</div>
                                <div class="feature-text-sub">Admin, Admin Gudang, dan Pimpinan Perusahaan.</div>
                            </div>
                        </div>

                        <div class="feature-item">
                            <div class="feature-icon">
                                <i class="bi bi-bell"></i>
                            </div>
                            <div>
                                <div class="feature-text-title">Notifikasi Stok Minimum</div>
                                <div class="feature-text-sub">Peringatan otomatis saat stok menipis atau habis.</div>
                            </div>
                        </div>

                        <div class="feature-item">
                            <div class="feature-icon">
                                <i class="bi bi-file-earmark-bar-graph"></i>
                            </div>
                            <div>
                                <div class="feature-text-title">Laporan &amp; Audit Aktivitas</div>
                                <div class="feature-text-sub">Export PDF/Excel dan rekam jejak transaksi real-time.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Panel Form Login -->
            <div class="col-lg-7">
                <div class="form-panel">
                    <h2 class="form-heading">Masuk ke Sistem</h2>
                    <p class="form-sub">Silakan masukkan username dan password akun Anda.</p>

                    <?php if ($flash): ?>
                        <div class="alert alert-<?= e($flash['type']); ?> alert-dismissible fade show small" role="alert">
                            <?= e($flash['message']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                        </div>
                    <?php endif; ?>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger d-flex align-items-center small" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <div><?= e($error); ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="" autocomplete="off" novalidate>
                        <?= csrf_field(); ?>

                        <div class="mb-3">
                            <label for="username" class="form-label fw-semibold small text-dark">Username</label>
                            <div class="input-group input-group-erp">
                                <span class="input-group-text"><i class="bi bi-person"></i></span>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="username"
                                    name="username"
                                    value="<?= e($username); ?>"
                                    placeholder="Masukkan username"
                                    required
                                    autofocus
                                >
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="password" class="form-label fw-semibold small text-dark">Password</label>
                            <div class="input-group input-group-erp">
                                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                <input
                                    type="password"
                                    class="form-control"
                                    id="password"
                                    name="password"
                                    placeholder="Masukkan password"
                                    required
                                >
                                <button class="btn btn-toggle-pwd" type="button" id="togglePassword" title="Tampilkan/Sembunyikan Password">
                                    <i class="bi bi-eye" id="togglePasswordIcon"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-navy w-100">
                            <i class="bi bi-box-arrow-in-right me-2"></i>Login ke Aplikasi
                        </button>
                    </form>

                    <div class="login-footer">
                        &copy; <?= date('Y'); ?> <?= e($settings['company_name']); ?>. Seluruh hak cipta dilindungi.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const toggleBtn = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        const toggleIcon = document.getElementById('togglePasswordIcon');

        toggleBtn.addEventListener('click', function () {
            const isPassword = passwordInput.type === 'password';
            passwordInput.type = isPassword ? 'text' : 'password';
            toggleIcon.className = isPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    </script>
</body>
</html>