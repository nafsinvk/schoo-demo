<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Attendance Report</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 12px;
            line-height: 1.4;
            color: #333;
            margin: 0;
            padding: 0;
        }
        .document-container {
            width: 100%;
            max-width: 660px;
            margin: 20px auto;
            padding: 30px;
            background-color: #fff;
        }
        .header {
            text-align: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 3px solid #2A46E0;
        }
        .logo {
            max-width: 150px;
            margin-bottom: 10px;
        }
        .header h1 {
            font-size: 28px;
            color: #2A46E0;
            margin: 10px 0 5px 0;
            font-weight: bold;
        }
        .header h2 {
            font-size: 16px;
            color: #555;
            font-weight: normal;
            margin: 5px 0;
        }
        .student-info {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #dee2e6;
        }
        .info-row {
            display: table;
            width: 100%;
            margin-bottom: 10px;
        }
        .info-row:last-child {
            margin-bottom: 0;
        }
        .info-label {
            display: table-cell;
            font-weight: bold;
            color: #2A46E0;
            width: 30%;
            padding-right: 10px;
        }
        .info-value {
            display: table-cell;
            color: #333;
        }
        .stats-container {
            display: table;
            width: 100%;
            margin-bottom: 20px;
            border-collapse: collapse;
        }
        .stat-box {
            display: table-cell;
            width: 25%;
            padding: 15px;
            text-align: center;
            border: 1px solid #dee2e6;
            background: #f8f9fa;
        }
        .stat-label {
            font-size: 11px;
            color: #6c757d;
            text-transform: uppercase;
            font-weight: 600;
            margin-bottom: 5px;
        }
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: #2A46E0;
            margin-bottom: 3px;
        }
        .stat-percentage {
            font-size: 10px;
            color: #6c757d;
        }
        .stat-box.success { background: #d4edda; border-color: #c3e6cb; }
        .stat-box.success .stat-value { color: #28a745; }
        .stat-box.danger { background: #f8d7da; border-color: #f5c6cb; }
        .stat-box.danger .stat-value { color: #dc3545; }
        .stat-box.warning { background: #fff3cd; border-color: #ffeaa7; }
        .stat-box.warning .stat-value { color: #ffc107; }
        
        .attendance-rate-box {
            background: linear-gradient(135deg, #2A46E0 0%, #00665a 100%);
            color: white;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            margin-bottom: 20px;
        }
        .attendance-rate-label {
            font-size: 14px;
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .attendance-rate-value {
            font-size: 42px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .attendance-rate-subtitle {
            font-size: 12px;
            opacity: 0.9;
        }
        
        .section-title {
            font-size: 16px;
            font-weight: bold;
            color: #2A46E0;
            margin: 20px 0 12px 0;
            padding-bottom: 6px;
            border-bottom: 2px solid #2A46E0;
        }
        
        table.records-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            font-size: 11px;
        }
        table.records-table th {
            background: #2A46E0;
            color: white;
            padding: 10px 8px;
            text-align: left;
            font-weight: 600;
            border: 1px solid #2A46E0;
        }
        table.records-table td {
            padding: 8px;
            border: 1px solid #dee2e6;
        }
        table.records-table tr:nth-child(even) {
            background: #f8f9fa;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 10px;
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
        .summary-box {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            border: 1px solid #dee2e6;
        }
        .summary-title {
            font-size: 13px;
            font-weight: bold;
            color: #2A46E0;
            margin-bottom: 10px;
        }
        .summary-text {
            font-size: 11px;
            line-height: 1.6;
            color: #333;
        }
        .footer {
            margin-top: 30px;
            padding-top: 15px;
            border-top: 1px solid #dee2e6;
            text-align: center;
            font-size: 10px;
            color: #6c757d;
        }
        .text-center { text-align: center; }
        .text-muted { color: #6c757d; }
        .no-records {
            padding: 30px;
            text-align: center;
            color: #6c757d;
            background: #f8f9fa;
            border-radius: 8px;
        }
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
            <h2>Student Attendance Report</h2>
        </div>

        <!-- Student Information -->
        <div class="student-info">
            <div class="info-row">
                <div class="info-label">Student Name:</div>
                <div class="info-value"><?= htmlspecialchars(ucwords(strtolower($student['name']))); ?></div>
            </div>
            <div class="info-row">
                <div class="info-label">GR Number:</div>
                <div class="info-value"><?= htmlspecialchars($student['gRNumber']); ?></div>
            </div>
            <div class="info-row">
                <div class="info-label">Class:</div>
                <div class="info-value"><?= htmlspecialchars($class['name']); ?></div>
            </div>
            <div class="info-row">
                <div class="info-label">Report Period:</div>
                <div class="info-value">
                    <?= date('F j, Y', strtotime($startDate)); ?> to <?= date('F j, Y', strtotime($endDate)); ?>
                </div>
            </div>
            <div class="info-row">
                <div class="info-label">Generated:</div>
                <div class="info-value"><?= date('F j, Y \a\t g:i A'); ?></div>
            </div>
        </div>

        <!-- Attendance Rate -->
        <?php if (!empty($stats['attendance_percentage'])): ?>
        <div class="attendance-rate-box">
            <div class="attendance-rate-label">Overall Attendance Rate</div>
            <div class="attendance-rate-value"><?= $stats['attendance_percentage']; ?>%</div>
            <div class="attendance-rate-subtitle">Present + Late considered as attended</div>
        </div>
        <?php endif; ?>

        <!-- Statistics Summary -->
        <div class="stats-container">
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
            <div class="stat-box">
                <div class="stat-label">Total Days</div>
                <div class="stat-value"><?= $stats['total_records'] ?? 0; ?></div>
            </div>
        </div>

        <!-- Attendance Records -->
        <div class="section-title">Detailed Attendance Records</div>
        
        <?php if (!empty($records)): ?>
            <table class="records-table">
                <thead>
                    <tr>
                        <th style="width: 8%;">#</th>
                        <th style="width: 25%;">Date</th>
                        <th style="width: 25%;">Class</th>
                        <th style="width: 15%;" class="text-center">Status</th>
                        <th style="width: 27%;">Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $counter = 1;
                    foreach ($records as $record): 
                        $statusClass = 'status-present';
                        if ($record['status'] === 'absent') {
                            $statusClass = 'status-absent';
                        } elseif ($record['status'] === 'late') {
                            $statusClass = 'status-late';
                        }
                    ?>
                        <tr>
                            <td class="text-center"><?= $counter++; ?></td>
                            <td><?= date('M j, Y', strtotime($record['attendance_date'])); ?></td>
                            <td><?= htmlspecialchars($record['class_name']); ?></td>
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

            <!-- Summary -->
            <div class="summary-box">
                <div class="summary-title">Attendance Summary</div>
                <div class="summary-text">
                    <?php
                    $presentCount = $stats['total_present'] ?? 0;
                    $absentCount = $stats['total_absent'] ?? 0;
                    $lateCount = $stats['total_late'] ?? 0;
                    $totalDays = $stats['total_records'] ?? 0;
                    $attendanceRate = $stats['attendance_percentage'] ?? 0;
                    ?>
                    <p>
                        <strong><?= htmlspecialchars(ucwords(strtolower($student['name']))); ?></strong> 
                        has an attendance rate of <strong><?= $attendanceRate; ?>%</strong> for the period 
                        from <strong><?= date('F j, Y', strtotime($startDate)); ?></strong> 
                        to <strong><?= date('F j, Y', strtotime($endDate)); ?></strong>.
                    </p>
                    <p style="margin-top: 10px;">
                        Out of <strong><?= $totalDays; ?></strong> recorded days, the student was 
                        present on time for <strong><?= $presentCount; ?></strong> days 
                        (<?= $stats['present_percentage'] ?? 0; ?>%), 
                        late for <strong><?= $lateCount; ?></strong> days 
                        (<?= $stats['late_percentage'] ?? 0; ?>%), 
                        and absent for <strong><?= $absentCount; ?></strong> days 
                        (<?= $stats['absent_percentage'] ?? 0; ?>%).
                    </p>
                </div>
            </div>
        <?php else: ?>
            <div class="no-records">
                <p><strong>No attendance records found for the selected period.</strong></p>
            </div>
        <?php endif; ?>

        <!-- Footer -->
        <div class="footer">
            <p>This is a computer-generated document. No signature required.</p>
            <p>Generated on <?= date('F j, Y \a\t g:i A'); ?></p>
        </div>
    </div>
</body>
</html>
