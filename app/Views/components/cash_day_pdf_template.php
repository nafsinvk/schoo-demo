<?php
/**
 * End-of-day cash sheet.
 *
 * Printed and filed with the counted cash, so it carries the closing signature block
 * and states plainly whether the day is locked.
 *
 * @var array $report from CashReportService::getDayReport()
 */
$date      = $report['date'];
$payments  = $report['payments'];
$totals    = $report['totals'];
$breakdown = $report['breakdown'];
$closure   = $report['closure'];
$isClosed  = $report['is_closed'];
$cur       = APP_CURRENCY_SYMBOL;

// Read the logo off disk rather than over HTTP. LOGO_PATH is an absolute URL, which
// makes dompdf issue a second request back to this same server — harmless on a
// multi-worker host, a deadlock on a single-threaded one. The URL stays as a fallback.
$logoFile = dirname(__DIR__, 3) . '/public/uploads/logo-green.png';
$logoSrc  = is_file($logoFile) ? $logoFile : LOGO_PATH;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Cash Report <?= htmlspecialchars($date) ?></title>
    <style>
        /* dompdf does not reliably apply box-sizing from the universal selector, so the
           page margin does the insetting. A container with width:100% AND padding
           overflows the sheet and clips the Amount column off the right edge. */
        * { margin: 0; padding: 0; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 11px; line-height: 1.35; color: #333; }
        /* No width: a block already fills the page, and padding then insets the content.
           Setting width:100% as well pushes the padding outside the sheet. */
        .document-container { padding: 24px; }
        .header { text-align: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 3px solid #003d37; }
        .logo { max-width: 140px; margin-bottom: 8px; }
        .header h1 { font-size: 24px; color: #003d37; margin: 8px 0 4px 0; }
        .header h2 { font-size: 13px; color: #555; font-weight: normal; }

        .status { margin: 12px 0; padding: 10px 14px; border-radius: 4px; font-size: 12px; }
        .status-closed { background: #e7f4ec; border: 1px solid #198754; color: #14532d; }
        .status-open   { background: #fff4e5; border: 1px solid #fd7e14; color: #7a3e00; }
        .status strong { font-size: 13px; }

        .summary { width: 100%; border-collapse: collapse; margin: 14px 0; }
        .summary td { border: 1px solid #dee2e6; padding: 8px 10px; width: 25%; text-align: center; }
        .summary .label { font-size: 10px; color: #6c757d; text-transform: uppercase; letter-spacing: .4px; }
        .summary .value { font-size: 16px; font-weight: bold; color: #003d37; padding-top: 3px; }

        h3 { font-size: 13px; color: #003d37; margin: 16px 0 6px 0; }

        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #003d37; color: #fff; font-size: 10px; text-align: left; padding: 6px 5px; }
        table.data td { border-bottom: 1px solid #e9ecef; padding: 5px; font-size: 10px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #fafbfc; }
        .num { text-align: right; }
        .total-row td { border-top: 2px solid #003d37; border-bottom: none; font-weight: bold; font-size: 12px; padding-top: 8px; }

        .empty { padding: 20px; text-align: center; color: #6c757d; border: 1px dashed #ced4da; }

        .signatures { width: 100%; margin-top: 34px; border-collapse: collapse; }
        .signatures td { width: 33%; padding-top: 34px; font-size: 10px; color: #555; }
        .sig-line { border-top: 1px solid #666; padding-top: 4px; }

        .footer { margin-top: 22px; padding-top: 8px; border-top: 1px solid #dee2e6; font-size: 9px; color: #6c757d; text-align: center; }
    </style>
</head>
<body>
<div class="document-container">

    <div class="header">
        <?php /* Empty alt on purpose: if the logo cannot be fetched, dompdf paints the
                 alt text over the title rather than leaving a gap. */ ?>
        <img src="<?= htmlspecialchars($logoSrc) ?>" class="logo" alt="">
        <h1>Daily Cash Report</h1>
        <h2><?= htmlspecialchars(date('l, j F Y', strtotime($date))) ?></h2>
    </div>

    <?php if ($isClosed): ?>
        <div class="status status-closed">
            <strong>CLOSED</strong> &mdash; counted and closed by
            <strong><?= htmlspecialchars($closure['closed_by_name'] ?? 'Unknown') ?></strong>
            on <?= htmlspecialchars(date('j M Y \a\t g:i a', strtotime($closure['closed_at']))) ?>.
            No further cash payments can be recorded for this day.
        </div>
    <?php elseif ($closure && $closure['reopened_at']): ?>
        <div class="status status-open">
            <strong>REOPENED</strong> &mdash; closed by
            <?= htmlspecialchars($closure['closed_by_name'] ?? 'Unknown') ?>, then reopened by
            <strong><?= htmlspecialchars($closure['reopened_by_name'] ?? 'Unknown') ?></strong>
            on <?= htmlspecialchars(date('j M Y \a\t g:i a', strtotime($closure['reopened_at']))) ?>.
            <?php if (!empty($closure['reopen_reason'])): ?>
                Reason: <?= htmlspecialchars($closure['reopen_reason']) ?>.
            <?php endif; ?>
            This day accepts cash payments again. Figures below are current, not final.
        </div>
    <?php else: ?>
        <div class="status status-open">
            <strong>OPEN</strong> &mdash; this day has not been closed. The figures below are
            current as at <?= htmlspecialchars(date('j M Y \a\t g:i a')) ?> and may still change.
        </div>
    <?php endif; ?>

    <table class="summary">
        <tr>
            <td>
                <div class="label">Cash Payments</div>
                <div class="value"><?= (int)$totals['count'] ?></div>
            </td>
            <td>
                <div class="label">Students</div>
                <div class="value"><?= (int)$totals['students'] ?></div>
            </td>
            <td>
                <div class="label">First Entry</div>
                <div class="value"><?= $totals['first_at'] ? htmlspecialchars(date('g:i a', strtotime($totals['first_at']))) : '&mdash;' ?></div>
            </td>
            <td>
                <div class="label">Total Cash</div>
                <div class="value"><?= $cur . number_format((float)$totals['total'], 3) ?></div>
            </td>
        </tr>
    </table>

    <?php if (!empty($breakdown)): ?>
        <h3>Breakdown</h3>
        <table class="data">
            <thead>
                <tr><th>Collected for</th><th class="num">Payments</th><th class="num">Cash</th></tr>
            </thead>
            <tbody>
                <?php foreach ($breakdown as $b): ?>
                    <tr>
                        <td><?= htmlspecialchars($b['label']) ?></td>
                        <td class="num"><?= (int)$b['count'] ?></td>
                        <td class="num"><?= $cur . number_format($b['total'], 3) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3>Cash Received</h3>
    <?php if (empty($payments)): ?>
        <div class="empty">No cash was received on this day.</div>
    <?php else: ?>
        <table class="data">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Ref #</th>
                    <th>GR</th>
                    <th>Student</th>
                    <th>Collected for</th>
                    <th>Period</th>
                    <th>Received by</th>
                    <th class="num">Cash</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $p): ?>
                    <?php
                        $paidFor = $p['payment_type'] === 'subscription'
                            ? ($p['subscription_name'] ?? 'Subscription')
                            : ($p['misc_fee_name'] ?: ($p['misc_fee_description'] ?: ucfirst(str_replace('_', ' ', (string)$p['payment_type']))));

                        $period = $p['month']
                            ? date('M', mktime(0, 0, 0, (int)$p['month'], 10)) . ' ' . $p['year']
                            : ($p['year'] ?: '—');
                    ?>
                    <tr>
                        <td><?= htmlspecialchars(date('g:i a', strtotime($p['creation_date']))) ?></td>
                        <td><?= (int)$p['idPayment'] ?></td>
                        <td><?= htmlspecialchars($p['gRNumber'] ?? '') ?></td>
                        <td><?= htmlspecialchars($p['student_name'] ?? '') ?></td>
                        <td>
                            <?= htmlspecialchars($paidFor) ?>
                            <?php if (($p['advance_taken'] ?? 0) > 0.0005): ?>
                                <br><span style="font-size:9px;color:#0f5132">+ <?= $cur . number_format((float)$p['advance_taken'], 3) ?> advance credit (charge <?= $cur . number_format((float)$p['amount'], 3) ?>)</span>
                            <?php elseif (($p['credit_used'] ?? 0) > 0.0005): ?>
                                <br><span style="font-size:9px;color:#664d03"><?= $cur . number_format((float)$p['credit_used'], 3) ?> paid from credit (charge <?= $cur . number_format((float)$p['amount'], 3) ?>)</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($period) ?></td>
                        <td><?= htmlspecialchars($p['recorded_by'] ?? '—') ?></td>
                        <td class="num"><?= $cur . number_format((float)($p['cash_in'] ?? $p['amount']), 3) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="total-row">
                    <td colspan="7">Total cash for <?= htmlspecialchars(date('j M Y', strtotime($date))) ?></td>
                    <td class="num"><?= $cur . number_format((float)$totals['total'], 3) ?></td>
                </tr>
            </tbody>
        </table>
    <?php endif; ?>

    <table class="signatures">
        <tr>
            <td><div class="sig-line">Counted by</div></td>
            <td><div class="sig-line">Verified by</div></td>
            <td><div class="sig-line">Cash handed over to</div></td>
        </tr>
    </table>

    <div class="footer">
        <?= htmlspecialchars(APP_NAME) ?> &mdash; generated <?= htmlspecialchars(date('j M Y \a\t g:i a')) ?>.
        Cash is attributed to the day it was entered into the system.
    </div>

</div>
</body>
</html>
