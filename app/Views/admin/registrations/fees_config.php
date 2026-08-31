<?php
// app/Views/admin/registrations/fees_config.php
$currSymbol = defined('APP_CURRENCY_SYMBOL') ? APP_CURRENCY_SYMBOL : 'BHD ';
$labels = [
    'admission_fee' => 'Admission Fee',
];
?>

<div class="container-fluid py-4" style="max-width:800px">

    <!-- Page header -->
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div class="d-flex align-items-center gap-3">
            <a href="/admin/registrations" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i>Back
            </a>
            <div>
                <h4 class="mb-0"><i class="bi bi-gear-fill me-2 text-secondary"></i>Default Fee Configuration</h4>
                <p class="text-muted small mb-0 mt-1">Pre-fill amounts applied to new registration onboarding</p>
            </div>
        </div>
    </div>

    <?php if (!empty($flash_success)): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($flash_success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($flash_error)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($flash_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Info card -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white">
            <h6 class="mb-0"><i class="bi bi-info-circle text-primary me-2"></i>How fee defaults work</h6>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="d-flex gap-2">
                        <div class="flex-shrink-0 mt-1">
                            <span class="badge bg-primary rounded-circle p-2"><i class="bi bi-cash-coin"></i></span>
                        </div>
                        <div class="small">
                            <strong>Admission Fee</strong><br>
                            <span class="text-muted">Configured here. Pre-filled during onboarding — admin can override per student.</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="d-flex gap-2">
                        <div class="flex-shrink-0 mt-1">
                            <span class="badge bg-secondary rounded-circle p-2"><i class="bi bi-book"></i></span>
                        </div>
                        <div class="small">
                            <strong>Book / Material Fee</strong><br>
                            <span class="text-muted">Drawn from the <em>Miscellaneous Fees</em> module. Admin selects the applicable item during onboarding.</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="d-flex gap-2">
                        <div class="flex-shrink-0 mt-1">
                            <span class="badge bg-success rounded-circle p-2"><i class="bi bi-calendar-check"></i></span>
                        </div>
                        <div class="small">
                            <strong>First Month Fee</strong><br>
                            <span class="text-muted">Set automatically from the selected subscription's monthly fee. No configuration needed.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Fee amounts form -->
    <div class="card shadow-sm">
        <div class="card-header bg-white">
            <h6 class="mb-0"><i class="bi bi-sliders me-2"></i>Configurable Amounts</h6>
        </div>
        <div class="card-body">
            <form method="POST" action="/admin/registrations/fees-config">
        <?= \App\Core\Csrf::field() ?>
                <?php foreach ($labels as $key => $label): ?>
                    <?php $row = $fee_config[$key] ?? []; ?>
                <div class="row align-items-center mb-3">
                    <label class="col-sm-4 col-form-label fw-semibold">
                        <i class="bi bi-cash me-1 text-muted"></i><?= htmlspecialchars($label) ?>
                    </label>
                    <div class="col-sm-5">
                        <div class="input-group">
                            <span class="input-group-text bg-light"><?= htmlspecialchars(trim($currSymbol)) ?></span>
                            <input type="number" name="<?= $key ?>" class="form-control"
                                   value="<?= number_format((float)($row['default_amount'] ?? 0), 3, '.', '') ?>"
                                   min="0" step="0.001" required>
                        </div>
                        <div class="form-text">Set to 0.000 if not applicable</div>
                    </div>
                </div>
                <?php endforeach; ?>

                <hr class="mt-4 mb-3">
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-primary" type="submit">
                        <i class="bi bi-floppy me-1"></i>Save Default Amounts
                    </button>
                    <a href="/admin/registrations" class="btn btn-outline-secondary">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>

</div>
