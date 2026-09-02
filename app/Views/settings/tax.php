<?php /** VAT settings. */ ?>
<div class="container-fluid px-0">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h4 class="mb-1">Tax</h4>
      <p class="text-muted mb-0">
        Whether fees carry VAT, and at what rate. Each fee plan decides separately
        whether it is taxable, so tuition can stay exempt while transport is not.
      </p>
    </div>
  </div>

  <?php if ($msg = \App\Core\Session::flash('message')): ?>
    <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>
  <?php if ($err = \App\Core\Session::flash('error')): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-6">
      <div class="card">
        <div class="card-body">
          <form method="POST" action="/admin/settings/tax">
            <?= \App\Core\Csrf::field() ?>

            <div class="form-check form-switch mb-4">
              <input class="form-check-input" type="checkbox" role="switch"
                     name="vat_enabled" id="vat_enabled" value="1"
                     <?= $enabled ? 'checked' : ''; ?>>
              <label class="form-check-label" for="vat_enabled">
                <strong>Charge VAT on taxable fees</strong>
              </label>
            </div>

            <div class="mb-3">
              <label class="form-label" for="vat_rate">Rate</label>
              <div class="input-group" style="max-width: 180px;">
                <input type="number" class="form-control" id="vat_rate" name="vat_rate"
                       step="0.001" min="0" max="100"
                       value="<?= htmlspecialchars(\App\Services\TaxService::formatRate((float) $rate, false)); ?>">
                <span class="input-group-text">%</span>
              </div>
              <div class="form-text">
                Bahrain is 10%. Changing this affects future charges only — every payment
                already taken keeps the rate it was charged at, so old receipts stay correct.
              </div>
            </div>

            <div class="mb-4">
              <label class="form-label" for="vat_number">VAT registration number</label>
              <input type="text" class="form-control" id="vat_number" name="vat_number"
                     value="<?= htmlspecialchars($vatNumber); ?>"
                     placeholder="e.g. 200000000000002" style="max-width: 320px;">
              <div class="form-text">Printed on receipts. A tax invoice must show it.</div>
            </div>

            <button type="submit" class="btn btn-primary">Save tax settings</button>
          </form>
        </div>
      </div>

      <div class="alert alert-light border mt-3 mb-0">
        <strong>Prices are exclusive of VAT.</strong> A plan's fee is the amount before
        tax; VAT is added on top and shown as its own line on the receipt.
      </div>

      <div class="card mt-4">
        <div class="card-header">Miscellaneous fees</div>
        <div class="card-body pb-2">
          <p class="text-muted small">
            Transport, books and uniforms are commonly standard-rated while tuition is
            exempt. Tick whichever of these attract VAT.
          </p>
          <form method="POST" action="/admin/settings/tax/misc">
            <?= \App\Core\Csrf::field() ?>
            <?php foreach ($miscFees as $m): ?>
              <?php $mid = (int) $m['idMiscFee']; ?>
              <input type="hidden" name="misc_ids[]" value="<?= $mid; ?>">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" id="mf-<?= $mid; ?>"
                       name="misc_taxable[]" value="<?= $mid; ?>"
                       <?= (int) $m['is_taxable'] === 1 ? 'checked' : ''; ?>>
                <label class="form-check-label" for="mf-<?= $mid; ?>">
                  <?= htmlspecialchars($m['name']); ?>
                  <?php if ((float) $m['default_amount'] > 0): ?>
                    <span class="text-muted small">— BD <?= number_format((float) $m['default_amount'], 3); ?></span>
                  <?php endif; ?>
                </label>
              </div>
            <?php endforeach; ?>
            <?php if (!$miscFees): ?>
              <p class="text-muted mb-2">No active miscellaneous fees.</p>
            <?php endif; ?>
            <button type="submit" class="btn btn-outline-primary btn-sm mt-3 mb-2">
              Save miscellaneous fees
            </button>
          </form>
        </div>
      </div>
    </div>

    <!-- What the switch would actually do, listed before it is thrown rather than
         discovered by a parent on an invoice. -->
    <div class="col-lg-6">
      <div class="card">
        <div class="card-header">Fee plans</div>
        <div class="table-responsive">
          <table class="table table-sm mb-0 align-middle">
            <thead>
              <tr>
                <th>Plan</th>
                <th class="text-end">Fee</th>
                <th class="text-end">Taxable</th>
                <th class="text-end">Total<?= $enabled ? '' : ' (if on)'; ?></th>
              </tr>
            </thead>
            <tbody>
            <?php
              // Preview at the saved rate even when the switch is off, so an admin can
              // see the effect before committing to it.
              $previewRate = (float) $rate;
              foreach ($plans as $p):
                $taxable = (int) ($p['is_taxable'] ?? 0) === 1;
                $calc = \App\Services\TaxService::on((float) $p['fee'], $taxable, $previewRate);
            ?>
              <tr>
                <td><?= htmlspecialchars($p['name']); ?></td>
                <td class="text-end">BD <?= number_format((float) $p['fee'], 3); ?></td>
                <td class="text-end">
                  <?php if ($taxable): ?>
                    <span class="badge bg-primary-subtle text-primary-emphasis">Yes</span>
                  <?php else: ?>
                    <span class="text-muted">Exempt</span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  BD <?= number_format($calc['total'], 3); ?>
                  <?php if ($calc['tax'] > 0): ?>
                    <div class="small text-muted">incl. <?= number_format($calc['tax'], 3); ?> VAT</div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$plans): ?>
              <tr><td colspan="4" class="text-muted text-center py-4">No active fee plans.</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <p class="form-text mt-2 mb-0">
        Set which plans are taxable on each plan under
        <a href="/admin/subscriptions">Fee plans</a>.
      </p>

      </div>
    </div>
  </div>
</div>
