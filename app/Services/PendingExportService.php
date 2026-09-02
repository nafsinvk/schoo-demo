<?php

namespace App\Services;

use App\Models\BadDebt;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PDO;

/**
 * The pending list as a spreadsheet.
 *
 * The export is deliberately not "what is on screen". It re-runs the same query behind
 * the page with the same filters and no pagination, so a download taken from page 1 of
 * nine still contains all nine pages. Anything else invites somebody to reconcile a
 * 50-row file against a 430-student figure and conclude the system is wrong.
 *
 * A header block states the filters the file was produced under, because a spreadsheet
 * outlives the URL that made it and "which students is this?" has to be answerable from
 * the file itself.
 */
class PendingExportService
{
    /** Guard against a runaway export; far above the real list, which is in the hundreds. */
    private const MAX_ROWS = 20000;

    private PDO $db;
    private PendingService $pending;

    public function __construct(PDO $db)
    {
        $this->db      = $db;
        $this->pending = new PendingService($db);
    }

    /**
     * Every row matching the filters, ignoring pagination entirely.
     *
     * @return array{rows:array,stats:array,truncated:bool}
     */
    public function dataset(array $filters): array
    {
        $total = $this->pending->getPendingStudentsCount($filters);
        $limit = min($total, self::MAX_ROWS);

        return [
            'rows'      => $limit > 0 ? $this->pending->getPendingStudentsList($filters, $limit, 0) : [],
            'stats'     => $this->pending->getDashboardStats($filters),
            'truncated' => $total > self::MAX_ROWS,
        ];
    }

    /** The finished .xlsx as a string, ready to stream. */
    public function build(array $filters): string
    {
        $data  = $this->dataset($filters);
        $rows  = $data['rows'];
        $stats = $data['stats'];
        $cur   = defined('APP_CURRENCY_SYMBOL') ? trim(APP_CURRENCY_SYMBOL) : '';

        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Pending Fees');

        // ---- Header block: what this file is, and what it was filtered by ----
        $sheet->setCellValue('A1', (defined('APP_NAME') ? APP_NAME : '') . ' — Pending Fees');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $sheet->setCellValue('A2', 'Generated');
        $sheet->setCellValue('B2', date('j M Y, H:i'));

        $line = 3;
        foreach ($this->describeFilters($filters) as $label => $value) {
            $sheet->setCellValue('A' . $line, $label);
            $sheet->setCellValue('B' . $line, $value);
            $line++;
        }

        $sheet->setCellValue('A' . $line, 'Students in this file');
        $sheet->setCellValue('B' . $line, count($rows));
        $line++;
        $sheet->setCellValue('A' . $line, 'Total outstanding');
        $sheet->setCellValue('B' . $line, round((float)($stats['total_pending_amount'] ?? 0), 3));
        $sheet->getStyle('B' . $line)->getNumberFormat()->setFormatCode('#,##0.000');
        $line++;

        if ($data['truncated']) {
            $sheet->setCellValue('A' . $line, 'NOTE');
            $sheet->setCellValue('B' . $line, 'Truncated at ' . self::MAX_ROWS . ' rows. Narrow the filters.');
            $sheet->getStyle('A' . $line . ':B' . $line)->getFont()->setBold(true);
            $line++;
        }

        $sheet->getStyle('A2:A' . ($line - 1))->getFont()->setBold(true);
        $line++;   // one blank row before the table

        // ---- Table ----
        $headers = [
            'GR Number', 'Student', 'Status', 'Class', 'Delivery',
            'Parent', 'Phone', 'WhatsApp',
            'Subscription', 'Pending months', 'Months', 'Fees due (' . $cur . ')',
            'Other charges (' . $cur . ')', 'Total due (' . $cur . ')',
        ];

        $headerRow = $line;
        $cols = range('A', 'N');
        foreach ($headers as $i => $h) {
            $sheet->setCellValue($cols[$i] . $headerRow, $h);
        }
        $sheet->getStyle('A' . $headerRow . ':N' . $headerRow)->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '14653F']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $r = $headerRow + 1;
        foreach ($rows as $row) {
            $months = round((float)($row['total_pending_amount'] ?? 0), 3);
            $misc   = round((float)($row['misc_pending_amount'] ?? 0), 3);

            // GR numbers and phone numbers are identifiers, not quantities: forced to
            // text so a leading zero survives and Excel does not reformat them.
            $str = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
            $sheet->setCellValueExplicit('A' . $r, (string)($row['gRNumber'] ?? ''), $str);
            $sheet->setCellValue('B' . $r, $row['student_name'] ?? '');
            $sheet->setCellValue('C' . $r, $row['student_status'] ?? '');
            $sheet->setCellValue('D' . $r, $row['class_name'] ?? '');
            $sheet->setCellValue('E' . $r, $this->deliveryOf($row['class_name'] ?? null));
            $sheet->setCellValue('F' . $r, $row['parent_name'] ?? '');
            $sheet->setCellValueExplicit('G' . $r, (string)($row['parent_phone'] ?? ''), $str);
            $sheet->setCellValueExplicit('H' . $r, (string)($row['parent_whatsapp'] ?? ''), $str);
            $sheet->setCellValue('I' . $r, $row['subscription_name'] ?? '');
            $sheet->setCellValue('J' . $r, $row['pending_months_list'] ?? '');
            $sheet->setCellValue('K' . $r, (int)($row['pending_months_count'] ?? 0));
            $sheet->setCellValue('L' . $r, $months);
            $sheet->setCellValue('M' . $r, $misc);
            $sheet->setCellValue('N' . $r, round($months + $misc, 3));
            $r++;
        }

        $lastRow = $r - 1;
        if ($lastRow >= $headerRow + 1) {
            $sheet->getStyle('L' . ($headerRow + 1) . ':N' . $lastRow)
                  ->getNumberFormat()->setFormatCode('#,##0.000');

            // A total the reader can check against the header block.
            $sheet->setCellValue('K' . ($lastRow + 1), 'Total');
            $sheet->setCellValue('L' . ($lastRow + 1), '=SUM(L' . ($headerRow + 1) . ':L' . $lastRow . ')');
            $sheet->setCellValue('M' . ($lastRow + 1), '=SUM(M' . ($headerRow + 1) . ':M' . $lastRow . ')');
            $sheet->setCellValue('N' . ($lastRow + 1), '=SUM(N' . ($headerRow + 1) . ':N' . $lastRow . ')');
            $sheet->getStyle('K' . ($lastRow + 1) . ':N' . ($lastRow + 1))->getFont()->setBold(true);
            $sheet->getStyle('L' . ($lastRow + 1) . ':N' . ($lastRow + 1))
                  ->getNumberFormat()->setFormatCode('#,##0.000');

            $sheet->setAutoFilter('A' . $headerRow . ':N' . $lastRow);
            $sheet->freezePane('A' . ($headerRow + 1));
        }

        foreach (range('A', 'N') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Writers take a path or a stream, so capture the stream.
        ob_start();
        (new Xlsx($book))->save('php://output');
        $out = ob_get_clean();

        $book->disconnectWorksheets();

        return $out;
    }

    /** Human-readable filename carrying the filter, so downloads do not collide. */
    public function filename(array $filters): string
    {
        $parts = ['pending-fees', PendingService::delivery($filters['delivery'] ?? null)];

        if (!empty($filters['period_from']) || !empty($filters['period_to'])) {
            $parts[] = substr((string)($filters['period_from'] ?? 'start'), 0, 7)
                     . '_to_' . substr((string)($filters['period_to'] ?? 'end'), 0, 7);
        }
        $parts[] = date('Y-m-d');

        return preg_replace('/[^A-Za-z0-9._-]/', '', implode('-', $parts)) . '.xlsx';
    }

    /**
     * Online is a property of the course, and the list already carries the class name,
     * so the per-row label is derived from it rather than costing another query.
     * Kept deliberately simple: the authoritative filtering happens in SQL.
     */
    private function deliveryOf(?string $className): string
    {
        if ($className === null || trim($className) === '') {
            return 'Unassigned';
        }

        return stripos($className, 'online') !== false ? 'Online' : 'Offline';
    }

    /** @return array<string,string> */
    private function describeFilters(array $filters): array
    {
        $out = [];

        $delivery = PendingService::delivery($filters['delivery'] ?? null);
        $out['Delivery'] = match ($delivery) {
            PendingService::DELIVERY_ONLINE  => 'Online only',
            PendingService::DELIVERY_BOTH    => 'Online and offline',
            default                          => 'Offline (includes students with no class assigned)',
        };

        $out['Months counted'] = (!empty($filters['period_from']) || !empty($filters['period_to']))
            ? trim((string)($filters['period_from'] ?? 'earliest')) . '  to  ' . trim((string)($filters['period_to'] ?? 'latest'))
            : 'All outstanding months';

        if (!empty($filters['student_status'])) {
            $out['Enrolment status'] = ucfirst((string)$filters['student_status']);
        }
        if (!empty($filters['search'])) {
            $out['Search'] = (string)$filters['search'];
        }
        if (!empty($filters['class_id'])) {
            $stmt = $this->db->prepare('SELECT name FROM classes WHERE idClasses = :c');
            $stmt->execute([':c' => (int)$filters['class_id']]);
            $out['Class'] = (string)($stmt->fetchColumn() ?: $filters['class_id']);
        }

        $out['Written-off debt'] = match (BadDebt::mode($filters['bad_debt'] ?? null)) {
            BadDebt::ONLY => 'Written-off charges only',
            BadDebt::ALL  => 'Included alongside live receivables',
            default       => 'Excluded',
        };

        return $out;
    }
}
