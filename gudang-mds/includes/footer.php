<?php
/** @var array $settings */
/** @var string|null $extraScripts */
?>
        </main>

        <footer class="app-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>&copy; <?= date('Y'); ?> <?= e($settings['footer_text']); ?></div>
            <div class="text-muted">Versi 1.0 &bull; PHP <?= e(PHP_VERSION); ?></div>
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/main.js')); ?>"></script>
<?php if (!empty($extraScripts)) {
    echo $extraScripts;
} ?>
</body>
</html>