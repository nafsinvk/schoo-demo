<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Report</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 11px;
            line-height: 1.3;
            color: #333;
            margin: 0;
            padding: 0;
        }
        .document-container {
            width: 100%;
            padding: 20px;
            background-color: #fff;
        }
        .header {
            text-align: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 3px solid #2A46E0;
        }
        .logo {
            max-width: 150px;
            margin-bottom: 8px;
        }
        .header h1 {
            font-size: 26px;
            color: #2A46E0;
            margin: 8px 0 5px 0;
            font-weight: bold;
        }
        .header h2 {
            font-size: 14px;
            color: #555;
            font-weight: normal;
            margin: 3px 0;
        }
        .report-info {
            background: #f8f9fa;
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 15px;
            border: 1px solid #dee2e6;
        }
        .report-info-row {
            display: table;
            width: 100%;
            margin-bottom: 8px;
        }
        .report-info-row:last-child {
            margin-bottom: 0;
        }
        .info-label {
            display: table-cell;
            font-weight: bold;
            color: #2A46E0;
            width: 25%;
            padding-right: 10px;
        }
        .info-value {
            display: table-cell;
            color: #333;
        }
        .stats-container {
            display: table;
            width: 100%;
            margin-bottom: 15px;
            border-collapse: collapse;
        }
        .stat-box {
            display: table-cell;
            width: 25%;
            padding: 10px;
            text-align: center;
            border: 1px solid #dee2e6;
            background: #f8f9fa;
        }
        .stat-label {
            font-size: 10px;
            color: #6c757d;
            text-transform: uppercase;
            font-weight: 600;
            margin-bottom: 4px;
        }
        .stat-value {
            font-size: 20px;
            font-weight: bold;
            color: #2A46E0;
        }
        .stat-percentage {
            font-size: 9px;
            color: #6c757d;
            margin-top: 2px;
        }
        .stat-box.success { background: #d4edda; border-color: #c3e6cb; }
        .stat-box.success .stat-value { color: #28a745; }
        .stat-box.danger { background: #f8d7da; border-color: #f5c6cb; }
        .stat-box.danger .stat-value { color: #dc3545; }
        .stat-box.warning { background: #fff3cd; border-color: #ffeaa7; }
        .stat-box.warning .stat-value { color: #ffc107; }
        
        .section-title {
            font-size: 14px;
            font-weight: bold;
            color: #2A46E0;
            margin: 15px 0 10px 0;
            padding-bottom: 5px;
            border-bottom: 2px solid #2A46E0;
        }
        
        table.attendance-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
            font-size: 10px;
        }
        table.attendance-table th {
            background: #2A46E0;
            color: white;
            padding: 8px 5px;
            text-align: left;
            font-weight: 600;
            border: 1px solid #2A46E0;
        }
        table.attendance-table td {
            padding: 6px 5px;
            border: 1px solid #dee2e6;
        }
        table.attendance-table tr:nth-child(even) {
            background: #f8f9fa;
        }
        .status-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 9px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .status-present {
            background: #d4edda;
            color: #155724;
        }
        .status-absent {
            background: #f8d7da;
            color: #721c24;
        }
        .status-late {
            background: #fff3cd;
            color: #856404;
        }
        .date-group {
            margin-bottom: 15px;
            page-break-inside: avoid;
        }
        .date-header {
            background: #2A46E0;
            color: white;
            padding: 6px 10px;
            font-weight: bold;
            font-size: 11px;
            margin-bottom: 5px;
        }
        .footer {
            margin-top: 20px;
            padding-top: 10px;
            border-top: 1px solid #dee2e6;
            text-align: center;
            font-size: 9px;
            color: #6c757d;
        }
        .text-center { text-align: center; }
        .text-muted { color: #6c757d; }
    </style>
</head>
<body>
    <div class="document-container">
        <!-- Header -->
        <div class="header">
            <?php if (defined('LOGO_PDF_SRC')): ?>
                <img src="<?= LOGO_PDF_SRC; ?>" alt="Logo" class="logo">
            <?php endif; ?>
            <h1><?= defined('APP_NAME') ? APP_NAME : 'School Management System'; ?></h1>
            <h2>Attendance Report</h2>
        </div>

        <!-- Report Information -->
        <div class="report-info">
            <div class="report-info-row">
                <div class="info-label">Class:</div>
                <div class="info-value"><?= htmlspecialchars($class['name']); ?></div>
            </div>
            <div class="report-info-row">
                <div class="info-label">Period:</div>
                <div class="info-value">
                    <?= date('F j, Y', strtotime($startDate)); ?> to <?= date('F j, Y', strtotime($endDate)); ?>
                </div>
            </div>
            <div class="report-info-row">
                <div class="info-label">Generated:</div>
                <div class="info-value"><?= date('F j, Y \a\t g:i A'); ?></div>
            </div>
        </div>

        <!-- Statistics Summary -->
        <div class="stats-container">
            <div class="stat-box">
                <div class="stat-label">Total Days</div>
                <div class="stat-value"><?= $stats['total_days'] ?? 0; ?></div>
                <?php if (!empty($stats['attendance_rate'])): ?>
                <div class="stat-percentage"><?= $stats['attendance_rate']; ?>% Rate</div>
                <?php endif; ?>
            </div>
            <div class="stat-box success">
                <div class="stat-label">Present</div>
                <div class="stat-value"><?= $stats['total_present'] ?? 0; ?></div>
                <?php if (!empty($stats['present_percentage'])): ?>
                <div class="stat-percentage"><?= $stats['present_percentage']; ?>%</div>
                <?php endif; ?>
            </div>
            <div class="stat-box danger">
                <div class="stat-label">Absent</div>
                <div class="stat-value"><?= $stats['total_absent'] ?? 0; ?></div>
                <?php if (!empty($stats['absent_percentage'])): ?>
                <div class="stat-percentage"><?= $stats['absent_percentage']; ?>%</div>
                <?php endif; ?>
            </div>
            <div class="stat-box warning">
                <div class="stat-label">Late</div>
                <div class="stat-value"><?= $stats['total_late'] ?? 0; ?></div>
                <?php if (!empty($stats['late_percentage'])): ?>
                <div class="stat-percentage"><?= $stats['late_percentage']; ?>%</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Attendance Records -->
        <div class="section-title">Attendance Records by Date</div>
        
        <?php if (!empty($recordsByDate)): ?>
            <?php foreach ($recordsByDate as $date => $dateRecords): ?>
                <div class="date-group">
                    <div class="date-header">
                        <?= date('l, F j, Y', strtotime($date)); ?> 
                        (<?= count($dateRecords); ?> students)
                    </div>
                    <table class="attendance-table">
                        <thead>
                            <tr>
                                <th style="width: 5%;">#</th>
                                <th style="width: 30%;">Student Name</th>
                                <th style="width: 15%;">GR Number</th>
                                <th style="width: 12%;" class="text-center">Status</th>
                                <th style="width: 38%;">Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $counter = 1;
                            foreach ($dateRecords as $record): 
                                $statusClass = 'status-present';
                                if ($record['status'] === 'absent') {
                                    $statusClass = 'status-absent';
                                } elseif ($record['status'] === 'late') {
                                    $statusClass = 'status-late';
                                }
                            ?>
                                <tr>
                                    <td class="text-center"><?= $counter++; ?></td>
                                    <td><?= htmlspecialchars(ucwords(strtolower($record['student_name']))); ?></td>
                                    <td><?= htmlspecialchars($record['gRNumber']); ?></td>
                                    <td class="text-center">
                                        <span class="status-badge <?= $statusClass; ?>">
                                            <?= ucfirst($record['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?= !empty($record['remarks']) ? htmlspecialchars($record['remarks']) : '-'; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="text-muted text-center" style="padding: 20px;">No attendance records found for the selected period.</p>
        <?php endif; ?>

        <!-- Footer -->
        <div class="footer">
            <p>This is a computer-generated document. No signature required.</p>
            <p>Generated on <?= date('F j, Y \a\t g:i A'); ?></p>
        </div>
    </div>
</body>
</html>
