<?php
/**
 * The attendance dashboard's insight panels, as a sheet that can be printed and taken
 * into a meeting.
 *
 * Every section states what it means as well as what it found. On paper there is no
 * hovering over a heading to work out why a class is on a list, and "gone quiet" or
 * "filled in later" mean nothing to someone reading the sheet a week later.
 *
 * @var array $data from AdminAttendanceController::gatherInsights()
 */
$startDate   = $data['startDate'];
$endDate     = $data['endDate'];
$classStats  = $data['classStats'];
$missed      = $data['missed'];
$stale       = $data['stale'];
$neverMarked = $data['neverMarked'];
$backdated   = $data['backdated'];
$outliers    = $data['outliers'];
$punctuality = $data['punctuality'];
$batchName   = $data['batchName'] ?? null;
$search      = $data['search'];

$totalPresent = array_sum(array_column($classStats, 'total_present'));
$totalAbsent  = array_sum(array_column($classStats, 'total_absent'));
$totalLate    = array_sum(array_column($classStats, 'total_late'));
$totalRecords = $totalPresent + $totalAbsent + $totalLate;
$overallRate  = $totalRecords > 0 ? round((($totalPresent + $totalLate) / $totalRecords) * 100, 1) : 0;

$fmt = static fn(?string $d): string => $d ? date('j M Y', strtotime($d)) : '—';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Insights <?= htmlspecialchars($startDate) ?></title>
    <style>
        /* dompdf does not reliably apply box-sizing from the universal selector, so the
           page margin does the insetting. A container with width:100% AND padding
           overflows the sheet and clips the last column off the right edge. */
        * { margin: 0; padding: 0; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 11px; line-height: 1.35; color: #333; }
        .document-container { padding: 24px; }

        .header { text-align: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 3px solid #003d37; }
        .logo { max-width: 140px; margin-bottom: 8px; }
        .header h1 { font-size: 24px; color: #003d37; margin: 8px 0 4px 0; }
        .header h2 { font-size: 13px; color: #555; font-weight: normal; }
        .filters { font-size: 10px; color: #6c757d; margin-top: 5px; }

        .summary { width: 100%; border-collapse: collapse; margin: 14px 0; }
        .summary td { border: 1px solid #dee2e6; padding: 8px 10px; width: 25%; text-align: center; }
        .summary .label { font-size: 10px; color: #6c757d; text-transform: uppercase; letter-spacing: .4px; }
        .summary .value { font-size: 16px; font-weight: bold; color: #003d37; padding-top: 3px; }

        /* page-break-inside on the section keeps a heading with at least the top of its
           table instead of stranding it at the foot of a page. */
        .section { margin-top: 18px; page-break-inside: avoid; }
        .section h3 { font-size: 13px; color: #003d37; margin-bottom: 2px; }
        .section .note { font-size: 10px; color: #6c757d; margin-bottom: 6px; }
        .count { font-size: 11px; font-weight: normal; color: #6c757d; }

        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #003d37; color: #fff; font-size: 10px; text-align: left; padding: 6px 5px; }
        table.data td { border-bottom: 1px solid #e9ecef; padding: 5px; font-size: 10px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #fafbfc; }
        /* table.data th sets text-align: left at (0,1,2), which outranks a bare .num at
           (0,1,0) — so a right-aligned column of figures sat under a left-aligned
           heading. Match the specificity rather than reaching for !important. */
        .num, table.data th.num { text-align: right; }
        .flag { color: #b02a37; font-weight: bold; }

        .chips { font-size: 10px; line-height: 1.9; }
        .chip { border: 1px solid #ced4da; border-radius: 3px; padding: 2px 6px; background: #f8f9fa; }

        .clear { padding: 10px; text-align: center; color: #14532d; background: #e7f4ec;
                 border: 1px solid #198754; font-size: 10px; }
        .empty { padding: 10px; text-align: center; color: #6c757d; border: 1px dashed #ced4da; font-size: 10px; }

        .footer { margin-top: 22px; padding-top: 8px; border-top: 1px solid #dee2e6; font-size: 9px; color: #6c757d; text-align: center; }
    </style>
</head>
<body>
<div class="document-container">

    <div class="header">
        <?php /* Empty alt on purpose: if the logo cannot be fetched, dompdf paints the
                 alt text over the title rather than leaving a gap. */ ?>
        <img src="<?= htmlspecialchars(LOGO_PDF_SRC) ?>" class="logo" alt="">
        <h1>Attendance Insights</h1>
        <h2><?= htmlspecialchars($fmt($startDate)) ?> &ndash; <?= htmlspecialchars($fmt($endDate)) ?></h2>
        <?php if ($batchName !== null || $search !== ''): ?>
            <div class="filters">
                Filtered to
                <?php
                $bits = [];
                if ($batchName !== null) { $bits[] = 'the ' . htmlspecialchars($batchName); }
                if ($search !== '')     { $bits[] = 'classes matching &ldquo;' . htmlspecialchars($search) . '&rdquo;'; }
                echo implode(', ', $bits);
                ?>
            </div>
        <?php endif; ?>
    </div>

    <table class="summary">
        <tr>
            <td><div class="label">Classes</div><div class="value"><?= count($classStats) ?></div></td>
            <td><div class="label">Present</div><div class="value"><?= $totalPresent ?></div></td>
            <td><div class="label">Absent</div><div class="value"><?= $totalAbsent ?></div></td>
            <td><div class="label">Attendance rate</div><div class="value"><?= $overallRate ?>%</div></td>
        </tr>
    </table>

    <?php if (!empty($missed['date'])): ?>
    <div class="section">
        <h3>Registers not taken on the last day the school ran
            <span class="count">&mdash; <?= htmlspecialchars($fmt($missed['date'])) ?><?php
                if (!empty($missed['batches'])): ?>, <?= htmlspecialchars(implode(' and ', $missed['batches'])); ?><?php endif; ?></span></h3>
        <div class="note">A class is judged against its own batch: if the other classes in the batch marked that
            day and this one did not, it is counted here.</div>
        <?php if (empty($missed['missed'])): ?>
            <div class="clear">Every class that should have marked, did.</div>
        <?php else: ?>
            <div class="chips">
                <?php foreach ($missed['missed'] as $m): ?>
                    <span class="chip"><?= htmlspecialchars($m['class_name']) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="section">
        <h3>Gone quiet <span class="count">(<?= count($stale) ?>)</span></h3>
        <div class="note">Classes that have not marked in a week or more, while their batch has met since and is
            still running. A batch that has wound up cannot miss a register, so those are not listed.</div>
        <?php if (empty($stale)): ?>
            <div class="clear">No class has fallen behind its batch.</div>
        <?php else: ?>
            <table class="data">
                <thead><tr><th>Class</th><th>Batch</th><th>Register last taken</th><th class="num">Days quiet</th></tr></thead>
                <tbody>
                <?php foreach ($stale as $s): ?>
                    <tr>
                        <td><?= htmlspecialchars($s['class_name']) ?></td>
                        <td><?= htmlspecialchars((string) $s['batch_name']) ?></td>
                        <td><?= htmlspecialchars($fmt($s['last_marked'])) ?></td>
                        <td class="num flag"><?= (int) $s['days_quiet'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="section">
        <h3>Never marked <span class="count">(<?= count($neverMarked) ?>)</span></h3>
        <div class="note">Active classes with no register ever taken &mdash; either not running, or nobody has started.</div>
        <?php if (empty($neverMarked)): ?>
            <div class="clear">Every active class has been marked at least once.</div>
        <?php else: ?>
            <table class="data">
                <thead><tr><th>Class</th><th>Batch</th></tr></thead>
                <tbody>
                <?php foreach ($neverMarked as $n): ?>
                    <tr>
                        <td><?= htmlspecialchars($n['class_name']) ?></td>
                        <td><?= htmlspecialchars((string) $n['batch_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="section">
        <h3>Absence well above average</h3>
        <div class="note">
            <?php if ($outliers['average'] !== null): ?>
                Measured against the school&rsquo;s own average for this period, <?= htmlspecialchars((string) $outliers['average']) ?>%
                absent, so the measure keeps its meaning if attendance improves overall. Listed here are classes ten
                points or more above it, counting only those with at least twenty records.
            <?php else: ?>
                Not enough records in this period to compare classes.
            <?php endif; ?>
        </div>
        <?php if (empty($outliers['rows'])): ?>
            <div class="clear">No class sits ten points or more above the average.</div>
        <?php else: ?>
            <table class="data">
                <thead><tr><th>Class</th><th>Batch</th><th class="num">Absent</th><th class="num">Records</th></tr></thead>
                <tbody>
                <?php foreach ($outliers['rows'] as $o): ?>
                    <tr>
                        <td><?= htmlspecialchars($o['class_name']) ?></td>
                        <td><?= htmlspecialchars((string) $o['batch_name']) ?></td>
                        <td class="num flag"><?= htmlspecialchars((string) $o['absent_rate']) ?>%</td>
                        <td class="num"><?= (int) $o['records'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="section">
        <h3>When registers get taken</h3>
        <div class="note">The first entry written on each register, in the school's local time. Only registers filled in on the
            day they record are counted; one written three days later says nothing about punctuality.</div>
        <?php if (empty($punctuality)): ?>
            <div class="empty">No same-day registers in this period.</div>
        <?php else: ?>
            <table class="data">
                <thead><tr><th>Batch</th><th class="num">Typical</th><th class="num">Earliest</th><th class="num">Latest</th><th class="num">Registers</th></tr></thead>
                <tbody>
                <?php foreach ($punctuality as $p): ?>
                    <tr>
                        <td><?= htmlspecialchars((string) $p['batch_name']) ?></td>
                        <td class="num"><?= htmlspecialchars($p['typical']) ?></td>
                        <td class="num"><?= htmlspecialchars($p['earliest']) ?></td>
                        <td class="num"><?= htmlspecialchars($p['latest']) ?></td>
                        <td class="num"><?= (int) $p['registers'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="section">
        <h3>Filled in later <span class="count">(<?= (int) $backdated['count'] ?>)</span></h3>
        <div class="note">Registers written on a later day than the one they record. A register filled in three days
            afterwards is a recollection rather than a record.</div>
        <?php if (empty($backdated['count'])): ?>
            <div class="clear">Every register in this period was filled in on the day.</div>
        <?php else: ?>
            <table class="data">
                <thead><tr><th>Class</th><th>Batch</th><th>Register for</th><th class="num">Days later</th></tr></thead>
                <tbody>
                <?php foreach ($backdated['rows'] as $b): ?>
                    <tr>
                        <td><?= htmlspecialchars($b['class_name']) ?></td>
                        <td><?= htmlspecialchars((string) $b['batch_name']) ?></td>
                        <td><?= htmlspecialchars($fmt($b['attendance_date'])) ?></td>
                        <td class="num flag"><?= (int) $b['days_late'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ((int) $backdated['count'] > count($backdated['rows'])): ?>
                <div class="note">Showing the <?= count($backdated['rows']) ?> latest of <?= (int) $backdated['count'] ?>.</div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="footer">
        <?= htmlspecialchars(APP_NAME) ?> &mdash; generated <?= htmlspecialchars(date('j M Y \a\t g:i a')) ?>.
        Gone quiet, never marked and the missed-register list describe the school as it stands today, not the period above.
    </div>

</div>
</body>
</html>
