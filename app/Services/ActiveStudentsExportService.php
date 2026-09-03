<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PDO;

/**
 * The active students list as a spreadsheet.
 *
 * Runs the same query behind the page, with the same filters, and writes every row it
 * returns. The screen has no pagination today, but the export deliberately does not rely
 * on that: it asks the service for the whole result rather than reusing whatever the page
 * happened to render, so adding paging later cannot quietly truncate the download.
 *
 * A header block states the filters the file was produced under — a spreadsheet outlives
 * the URL that made it, and "which students is this?" has to be answerable from the file.
 */
class ActiveStudentsExportService
{
    /** Runaway guard, far above the real list. */
    private const MAX_ROWS = 20000;

    private PDO $db;
    private FeeService $fees;

    public function __construct(PDO $db, FeeService $fees)
    {
        $this->db   = $db;
        $this->fees = $fees;
    }

    /**
     * @param array $f Filters, exactly as showActiveStudents() built them.
     * @return array{rows:array,students:int,truncated:bool}
     */
    public function dataset(array $f): array
    {
        $rows = $this->fees->getActiveStudents(
            $f['subscription_id'] ?? null,
            $f['class_id'] ?? null,
            $f['course_id'] ?? null,
            (string)($f['search'] ?? ''),
            $f['end_date'] ?? null,
            $f['active_from'] ?? null,
            $f['active_to'] ?? null,
            $f['transport'] ?? null
        );

        $truncated = count($rows) > self::MAX_ROWS;
        if ($truncated) {
            $rows = array_slice($rows, 0, self::MAX_ROWS);
        }

        return [
            'rows'      => $rows,
            // A student on two active subscriptions is two rows but one student; the page
            // reports it the same way, so the file agrees with the screen.
            'students'  => count(array_unique(array_column($rows, 'idStudent'))),
            'truncated' => $truncated,
        ];
    }

    /** The finished .xlsx as a string, ready to stream. */
    public function build(array $f): string
    {
        $data = $this->dataset($f);
        $rows = $data['rows'];

        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Active Students');

        $sheet->setCellValue('A1', (defined('APP_NAME') ? APP_NAME : '') . ' — Active Students');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $sheet->setCellValue('A2', 'Generated');
        $sheet->setCellValue('B2', date('j M Y, H:i'));

        $line = 3;
        foreach ($this->describeFilters($f) as $label => $value) {
            $sheet->setCellValue('A' . $line, $label);
            $sheet->setCellValue('B' . $line, $value);
            $line++;
        }

        $sheet->setCellValue('A' . $line, 'Students');
        $sheet->setCellValue('B' . $line, $data['students']);
        $line++;
        $sheet->setCellValue('A' . $line, 'Rows');
        $sheet->setCellValue('B' . $line, count($rows));
        $sheet->setCellValue('C' . $line, count($rows) > $data['students']
            ? 'more rows than students: some hold more than one active subscription'
            : '');
        $line++;

        if ($data['truncated']) {
            $sheet->setCellValue('A' . $line, 'NOTE');
            $sheet->setCellValue('B' . $line, 'Truncated at ' . self::MAX_ROWS . ' rows. Narrow the filters.');
            $sheet->getStyle('A' . $line . ':B' . $line)->getFont()->setBold(true);
            $line++;
        }

        $sheet->getStyle('A2:A' . ($line - 1))->getFont()->setBold(true);
        $line++;

        $headers = [
            'GR Number', 'Student', 'Parent', 'Parent Phone',
            'Course', 'Subscription', 'Class',
            'Transport', 'Plan includes transport', 'Bus Stop',
            'Start Date', 'End Date',
        ];

        $headerRow = $line;
        $cols = range('A', 'L');
        foreach ($headers as $i => $h) {
            $sheet->setCellValue($cols[$i] . $headerRow, $h);
        }
        $sheet->getStyle('A' . $headerRow . ':L' . $headerRow)->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '14653F']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $str = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
        $r = $headerRow + 1;
        foreach ($rows as $row) {
            // Identifiers, not quantities: forced to text so leading zeros survive.
            $sheet->setCellValueExplicit('A' . $r, (string)($row['gr_number'] ?? ''), $str);
            $sheet->setCellValue('B' . $r, $row['student_name'] ?? '');
            $sheet->setCellValue('C' . $r, $row['parent_name'] ?? '');
            $sheet->setCellValueExplicit('D' . $r, (string)($row['parent_phone'] ?? ''), $str);
            // The screen says "N/A" and "Not Assigned" where these are missing. The file
            // said nothing at all, so anyone reconciling the two found blanks against
            // labels and had to guess whether a row had been dropped. Same words, both
            // places. A missing class here means the student carries a second live
            // subscription that no class row is attached to.
            $sheet->setCellValue('E' . $r, ($row['course_name'] ?? '') !== '' ? $row['course_name'] : 'N/A');
            $sheet->setCellValue('F' . $r, ($row['subscription_name'] ?? '') !== '' ? $row['subscription_name'] : 'N/A');
            $sheet->setCellValue('G' . $r, ($row['class_name'] ?? '') !== '' ? $row['class_name'] : 'Not Assigned');
            $sheet->setCellValue('H' . $r, !empty($row['uses_transport']) ? 'Yes' : 'No');
            $sheet->setCellValue('I' . $r, !empty($row['plan_has_transport']) ? 'Yes' : 'No');
            $sheet->setCellValue('J' . $r, $row['bus_stop'] ?? '');
            $sheet->setCellValue('K' . $r, $this->day($row['subscription_start_date'] ?? null));
            $sheet->setCellValue('L' . $r, $this->day($row['subscription_end_date'] ?? null));
            $r++;
        }

        $lastRow = $r - 1;
        if ($lastRow >= $headerRow + 1) {
            $sheet->setAutoFilter('A' . $headerRow . ':L' . $lastRow);
            $sheet->freezePane('A' . ($headerRow + 1));
        }

        foreach ($cols as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }

        ob_start();
        (new Xlsx($book))->save('php://output');
        $out = ob_get_clean();

        $book->disconnectWorksheets();

        return $out;
    }

    /** Filename carrying the filter, so repeated downloads do not collide. */
    public function filename(array $f): string
    {
        $parts = ['active-students'];

        if (!empty($f['transport'])) {
            $parts[] = 'transport-' . $f['transport'];
        }
        if (!empty($f['active_from']) || !empty($f['active_to'])) {
            $parts[] = ($f['active_from'] ?? 'start') . '_to_' . ($f['active_to'] ?? 'end');
        }
        $parts[] = date('Y-m-d');

        return preg_replace('/[^A-Za-z0-9._-]/', '', implode('-', $parts)) . '.xlsx';
    }

    private function day(?string $value): string
    {
        if (empty($value)) {
            return '';
        }
        $ts = strtotime($value);

        return $ts ? date('j M Y', $ts) : (string)$value;
    }

    /** @return array<string,string> */
    private function describeFilters(array $f): array
    {
        $out = [];

        $out['Enrolled'] = (!empty($f['active_from']) || !empty($f['active_to']))
            ? 'between ' . ($f['active_from'] ?? 'the earliest record')
              . ' and ' . ($f['active_to'] ?? 'the latest record')
            : 'currently enrolled (today)';

        $out['Transport'] = match ($f['transport'] ?? null) {
            'with'     => 'Uses transport',
            'without'  => 'No transport',
            'mismatch' => 'Marker disagrees with the billed plan',
            default    => 'Everyone',
        };

        if (!empty($f['search'])) {
            $out['Search'] = (string)$f['search'];
        }
        if (!empty($f['end_date'])) {
            $out['Subscription end'] = match ($f['end_date']) {
                'no_end_date'   => 'No end date',
                'has_end_date'  => 'Has an end date',
                'multiple_subs' => 'Multiple subscriptions',
                default         => (string)$f['end_date'],
            };
        }
        foreach ([
            'course_id'       => ['Course',       'SELECT name FROM course WHERE idCourse = :v'],
            'subscription_id' => ['Subscription', 'SELECT name FROM subscription WHERE idSubscription = :v'],
            'class_id'        => ['Class',        'SELECT name FROM classes WHERE idClasses = :v'],
        ] as $key => [$label, $sql]) {
            if (!empty($f[$key])) {
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':v' => (int)$f[$key]]);
                $out[$label] = (string)($stmt->fetchColumn() ?: $f[$key]);
            }
        }

        return $out;
    }
}
