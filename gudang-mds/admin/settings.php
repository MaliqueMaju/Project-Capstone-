<?php
require_once __DIR__ . '/../includes/auth.php';
/** @var PDO $pdo */

$user = require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        redirect('admin/settings.php');
    }

    $action = (string) ($_POST['action'] ?? 'save_settings');

    // 1. SIMPAN PENGATURAN APLIKASI
    if ($action === 'save_settings') {
        $appName         = trim((string) ($_POST['app_name'] ?? ''));
        $companyName     = trim((string) ($_POST['company_name'] ?? ''));
        $companyAddress  = trim((string) ($_POST['company_address'] ?? ''));
        $companyPhone    = trim((string) ($_POST['company_phone'] ?? ''));
        $companyEmail    = trim((string) ($_POST['company_email'] ?? ''));
        $defaultMinStock = filter_var($_POST['default_min_stock'] ?? '', FILTER_VALIDATE_INT);
        $footerText      = trim((string) ($_POST['footer_text'] ?? ''));

        if ($appName === '' || $companyName === '' || $footerText === '') {
            set_flash('danger', 'Nama aplikasi, nama perusahaan, dan teks footer wajib diisi.');
        } elseif ($companyEmail !== '' && !filter_var($companyEmail, FILTER_VALIDATE_EMAIL)) {
            set_flash('danger', 'Format alamat email perusahaan tidak valid.');
        } elseif ($defaultMinStock === false || $defaultMinStock < 0) {
            set_flash('danger', 'Batas minimum stok default harus berupa angka bulat 0 atau lebih.');
        } else {
            $pairs = [
                'app_name'          => $appName,
                'company_name'      => $companyName,
                'company_address'   => $companyAddress,
                'company_phone'     => $companyPhone,
                'company_email'     => $companyEmail,
                'default_min_stock' => (string) $defaultMinStock,
                'footer_text'       => $footerText,
            ];

            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("
                    INSERT INTO settings (setting_key, setting_value)
                    VALUES (:key, :val)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                foreach ($pairs as $key => $val) {
                    $stmt->execute([':key' => $key, ':val' => $val]);
                }
                $pdo->commit();

                log_activity(
                    $pdo,
                    (int) $user['id'],
                    $user['nama_lengkap'],
                    $user['role'],
                    'Ubah Pengaturan',
                    "Memperbarui pengaturan aplikasi ({$companyName}, batas stok minimum default: {$defaultMinStock})."
                );

                set_flash('success', 'Pengaturan aplikasi berhasil disimpan.');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'Gagal menyimpan pengaturan: ' . $e->getMessage());
            }
        }
        redirect('admin/settings.php');
    }

    // 2. TERAPKAN BATAS MINIMUM STOK MASSAL KE SEMUA BARANG
    if ($action === 'apply_min_stock_all') {
        $massMinStock = filter_var($_POST['mass_min_stock'] ?? '', FILTER_VALIDATE_INT);

        if ($massMinStock === false || $massMinStock < 0) {
            set_flash('danger', 'Nilai batas minimum stok harus berupa angka bulat 0 atau lebih.');
        } else {
            $stmt = $pdo->prepare("UPDATE jenis_barang SET stok_minimum = :min_stok");
            $stmt->execute([':min_stok' => $massMinStock]);
            $affected = $stmt->rowCount();

            log_activity(
                $pdo,
                (int) $user['id'],
                $user['nama_lengkap'],
                $user['role'],
                'Atur Batas Minimum Stok',
                "Menerapkan batas minimum stok massal sebesar {$massMinStock} ke seluruh data jenis barang ({$affected} item diperbarui)."
            );

            set_flash('success', "Batas minimum stok sebesar {$massMinStock} berhasil diterapkan ke seluruh data barang.");
        }
        redirect('admin/settings.php');
    }
}

$pageTitle   = 'Pengaturan Aplikasi';
$activeMenu  = 'settings';
$breadcrumbs = [
    ['label' => 'Sistem'],
    ['label' => 'Pengaturan Aplikasi'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-3">
    <h5 class="fw-bold mb-1">Pengaturan Aplikasi & Batas Minimum Stok</h5>
    <p class="text-muted small mb-0">Konfigurasi identitas perusahaan pada tampilan website, kop laporan PDF/Excel, serta standar peringatan stok.</p>
</div>

<div class="row g-3">
    <!-- Form Identitas & Konfigurasi Utama -->
    <div class="col-lg-8">
        <div class="card-erp">
            <div class="card-header">
                <h6 class="fw-bold mb-0"><i class="bi bi-sliders me-2 text-primary"></i>Identitas Perusahaan & Aplikasi</h6>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="action" value="save_settings">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="app_name" class="form-label small fw-semibold">Nama Aplikasi</label>
                            <input type="text" class="form-control" id="app_name" name="app_name" value="<?= e($settings['app_name']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="company_name" class="form-label small fw-semibold">Nama Perusahaan</label>
                            <input type="text" class="form-control" id="company_name" name="company_name" value="<?= e($settings['company_name']); ?>" required>
                        </div>
                        <div class="col-12">
                            <label for="company_address" class="form-label small fw-semibold">Alamat Kantor / Gudang</label>
                            <textarea class="form-control" id="company_address" name="company_address" rows="2"><?= e($settings['company_address']); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label for="company_phone" class="form-label small fw-semibold">Nomor Telepon</label>
                            <input type="text" class="form-control" id="company_phone" name="company_phone" value="<?= e($settings['company_phone']); ?>">
                        </div>
                        <div class="col-md-6">
                            <label for="company_email" class="form-label small fw-semibold">Email Operasional</label>
                            <input type="email" class="form-control" id="company_email" name="company_email" value="<?= e($settings['company_email']); ?>">
                        </div>
                        <div class="col-md-6">
                            <label for="default_min_stock" class="form-label small fw-semibold">Batas Minimum Stok Default (Barang Baru)</label>
                            <input type="number" class="form-control" id="default_min_stock" name="default_min_stock" min="0" value="<?= e($settings['default_min_stock']); ?>" required>
                            <div class="form-text">Nilai bawaan saat menambahkan jenis oli/grease baru.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="footer_text" class="form-label small fw-semibold">Teks Footer Aplikasi & Laporan</label>
                            <input type="text" class="form-control" id="footer_text" name="footer_text" value="<?= e($settings['footer_text']); ?>" required>
                        </div>
                    </div>

                    <div class="mt-4 d-flex justify-content-end">
                        <button type="submit" class="btn btn-navy px-4">
                            <i class="bi bi-save me-1"></i> Simpan Pengaturan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Panel Pengaturan Batas Minimum Massal -->
    <div class="col-lg-4">
        <div class="card-erp mb-3">
            <div class="card-header">
                <h6 class="fw-bold mb-0"><i class="bi bi-bell me-2 text-warning"></i>Atur Batas Minimum Massal</h6>
            </div>
            <div class="card-body">
                <p class="text-muted small">
                    Gunakan fitur ini jika ingin menyamakan batas minimum stok seluruh jenis oli & grease sekaligus. Untuk mengatur batas minimum per barang secara spesifik, gunakan menu <strong>Data Jenis Oli & Grease</strong>.
                </p>
                <form method="POST" action="">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="action" value="apply_min_stock_all">
                    <div class="mb-3">
                        <label for="mass_min_stock" class="form-label small fw-semibold">Nilai Batas Minimum Baru</label>
                        <input type="number" class="form-control" id="mass_min_stock" name="mass_min_stock" min="0" value="<?= e($settings['default_min_stock']); ?>" required>
                    </div>
                    <button
                        type="submit"
                        class="btn btn-warning text-dark fw-semibold btn-sm w-100"
                        data-confirm="Tindakan ini akan mengubah batas minimum stok seluruh barang yang sudah terdaftar. Lanjutkan?"
                    >
                        <i class="bi bi-arrow-repeat me-1"></i> Terapkan ke Semua Barang
                    </button>
                </form>
            </div>
        </div>

        <div class="card-erp">
            <div class="card-body small text-muted">
                <div class="fw-semibold text-dark mb-1"><i class="bi bi-info-circle me-1 text-info"></i>Catatan Sistem</div>
                Perubahan identitas perusahaan otomatis tampil pada Sidebar, judul tab browser, halaman Login, serta kop laporan cetak/PDF.
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';