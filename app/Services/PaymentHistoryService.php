<?php

namespace App\Services;

use App\Models\Student;
use App\Models\ParentModel;
use App\Models\Payment;
use App\Models\Subscription; // If needed for join
use PDO;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PDOException;
use Exception;

class PaymentHistoryService
{
    private Student $studentModel;
    private ParentModel $parentModel;
    private Payment $paymentModel;
    private PDO $db;

    public function __construct(
        Student $studentModel,
        ParentModel $parentModel,
        Payment $paymentModel,
        PDO $db
    )
    {
        $this->studentModel = $studentModel;
        $this->parentModel = $parentModel;
        $this->paymentModel = $paymentModel;
        $this->db = $db;
    }

    /**
     * Fetches payment history based on filters.
     *
     * @param array $filters Associative array of filters (startDate, endDate, studentQuery).
     * @param bool $exportMode If true, fetch all data for export (no limit).
     * @return array Payment history records.
     * @throws \PDOException If database query fails.
     */
    /**
     * The FROM/JOIN block, shared by the listing, the count and the total so the three
     * can never describe different populations.
     *
     * Driven by the payment table with outer joins throughout: every payment appears
     * regardless of whether the student's subscription is active, expired or terminated.
     */
    private function baseFrom(): string
    {
        return "
        FROM payment p
        -- Path for Subscription payments
        LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
        LEFT JOIN student s_sub ON ss.idStudent = s_sub.idStudent
        LEFT JOIN subscription sub ON ss.idSubscription = sub.idSubscription

        -- Path for Miscellaneous/Book Sale payments
        LEFT JOIN student_misc_fees smf ON p.idStudentMiscFee = smf.idStudentMiscFee
        LEFT JOIN student s_misc ON smf.idStudent = s_misc.idStudent
        LEFT JOIN miscellaneous_fees mf ON smf.idMiscFee = mf.idMiscFee

        -- Last resort: payments carrying only a student_id
        LEFT JOIN student s_direct ON p.student_id = s_direct.idStudent

        -- Join to parents based on whichever student was found
        LEFT JOIN parents pr ON pr.idParents = COALESCE(s_sub.idParents, s_misc.idParents, s_direct.idParents)
        ";
    }

    /** Student columns resolved across all three join paths. */
    private function studentGr(): string   { return "COALESCE(s_sub.gRNumber, s_misc.gRNumber, s_direct.gRNumber)"; }
    private function studentName(): string { return "COALESCE(s_sub.name, s_misc.name, s_direct.name)"; }

    /**
     * Builds the WHERE clause and its parameters from the filters.
     *
     * @return array{0:string,1:array}
     */
    private function buildWhere(array $filters): array
    {
        $sqlParts = [];
        $params = [];

        if (!empty($filters['startDate']) && !empty($filters['endDate'])) {
            $sqlParts[] = "p.creation_date BETWEEN :startDateFrom AND :endDateTo";
            $params[':startDateFrom'] = $filters['startDate'] . ' 00:00:00';
            $params[':endDateTo'] = $filters['endDate'] . ' 23:59:59';
        } elseif (!empty($filters['startDate'])) {
            $sqlParts[] = "p.creation_date >= :startDateFrom";
            $params[':startDateFrom'] = $filters['startDate'] . ' 00:00:00';
        } elseif (!empty($filters['endDate'])) {
            $sqlParts[] = "p.creation_date <= :endDateTo";
            $params[':endDateTo'] = $filters['endDate'] . ' 23:59:59';
        }

        // Student search. This used to reference an alias "s" that this query has never
        // defined, so every search threw "Unknown column 's.gRNumber'" and the page
        // reported "No results found" no matter what was typed.
        if (!empty($filters['studentQuery'])) {
            $query = '%' . $filters['studentQuery'] . '%';
            $sqlParts[] = "(
                   " . $this->studentGr() . "   LIKE :q_gr
                OR " . $this->studentName() . " LIKE :q_name
                OR pr.name  LIKE :q_parent
                OR pr.phone LIKE :q_phone
                OR p.payment_reference LIKE :q_ref
            )";
            $params[':q_gr']     = $query;
            $params[':q_name']   = $query;
            $params[':q_parent'] = $query;
            $params[':q_phone']  = $query;
            $params[':q_ref']    = $query;
        }

        // Payment method. Previously a client-side dropdown that only filtered the 50
        // rows already on screen, and offered two of the five methods in use.
        if (!empty($filters['method'])) {
            $sqlParts[] = "p.method = :method";
            $params[':method'] = $filters['method'];
        }

        $where = $sqlParts ? (" WHERE " . implode(" AND ", $sqlParts)) : "";

        return [$where, $params];
    }

    /** Number of payments matching the filters, ignoring any page limit. */
    public function countPaymentHistory(array $filters): int
    {
        [$where, $params] = $this->buildWhere($filters);

        $stmt = $this->db->prepare("SELECT COUNT(*) " . $this->baseFrom() . $where);
        $stmt->execute($params);

        return (int)$stmt->fetchColumn();
    }

    /** Total value of every payment matching the filters, not just the page shown. */
    public function sumPaymentHistory(array $filters): float
    {
        [$where, $params] = $this->buildWhere($filters);

        $stmt = $this->db->prepare("SELECT COALESCE(SUM(p.amount), 0) " . $this->baseFrom() . $where);
        $stmt->execute($params);

        return (float)$stmt->fetchColumn();
    }

    public function getPaymentHistory(array $filters, bool $exportMode = false, ?int $limit = null, ?int $offset = null): array
    {
        [$where, $params] = $this->buildWhere($filters);

        $sql = "
            SELECT
                p.idPayment,
                p.amount,
                p.month,
                p.year,
                p.method,
                p.payment_reference,
                p.creation_date AS payment_date,
                p.payment_type,
                " . $this->studentGr()   . " AS gRNumber,
                " . $this->studentName() . " AS student_name,
                pr.name  AS parent_name,
                pr.email AS parent_email,
                pr.phone AS parent_phone,
                sub.name AS subscription_name,
                mf.name  AS misc_fee_name,
                smf.description AS misc_fee_details
            " . $this->baseFrom() . $where . "
            ORDER BY p.creation_date DESC, p.idPayment DESC
        ";

        // Export takes everything that matched; the screen takes one page.
        if (!$exportMode) {
            $limit = $limit ?? 50;
            $sql .= " LIMIT :rowLimit OFFSET :rowOffset";
        }

        try {
            $stmt = $this->db->prepare($sql);

            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
            if (!$exportMode) {
                $stmt->bindValue(':rowLimit', (int)$limit, PDO::PARAM_INT);
                $stmt->bindValue(':rowOffset', (int)($offset ?? 0), PDO::PARAM_INT);
            }

            $stmt->execute();
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Error fetching payment history: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Generates an Excel file from payment history data.
     *
     * @param array $paymentHistoryData The data fetched from getPaymentHistory.
     * @return string The binary content of the Excel file.
     * @throws \Exception If Excel generation fails.
     */
    public function generateExcel(array $paymentHistoryData): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $headers = [
            'Payment ID', 'Student GR', 'Student Name', 'Parent Name', 'Parent Phone', 'Parent Email',
            'Subscription Type', 'Amount', 'Month', 'Year', 'Payment Method', 'Payment Reference',
            'Payment Date'
        ];
        $sheet->fromArray([$headers], null, 'A1');

        $headerStyleArray = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D3D3D3']],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN
                ]
            ],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]
        ];
        $sheet->getStyle('A1:' . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers)) . '1')->applyFromArray($headerStyleArray);

        $rowNum = 2;
        foreach ($paymentHistoryData as $payment) {
            $rowData = [
                $payment['idPayment'] ?? '',
                $payment['gRNumber'] ?? '',
                $payment['student_name'] ?? '',
                $payment['parent_name'] ?? '',
                $payment['parent_phone'] ?? '',
                $payment['parent_email'] ?? '',
                $payment['subscription_name'] ?? '',
                $payment['amount'] ?? '',
                ($payment['month'] ? date('F', mktime(0, 0, 0, $payment['month'], 10)) : ''),
                $payment['year'] ?? '',
                ucfirst($payment['method'] ?? ''),
                $payment['payment_reference'] ?? '',
                $payment['payment_date'] ?? ''
            ];
            $sheet->fromArray([$rowData], null, 'A' . $rowNum);

            $sheet->getStyle('A' . $rowNum . ':' . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers)) . $rowNum)
                  ->getBorders()
                  ->getAllBorders()
                  ->setBorderStyle(Border::BORDER_THIN);

            $rowNum++;
        }

        foreach ($sheet->getColumnIterator() as $column) {
            $sheet->getColumnDimension($column->getColumnIndex())->setAutoSize(true);
        }

        // --- CORRECTED OUTPUT METHOD ---
        // Instead of writeToString(), we use save() and pipe output to the browser.
        // The writer itself doesn't have writeToString().
        // We need to create an output stream.

        $writer = new Xlsx($spreadsheet);

        // Use MemoryStream to capture output, or Output stream to send directly.
        // For direct browser output, it's common to use a temporary file or Output stream.
        // The standard way for direct browser download is to set headers and then save to output.

        // Set necessary headers for download
        // The controller already sets these, but the service needs to generate the content.
        // The controller will echo the output of this method.

        // We will save to a temporary file and return its content, or use an output buffer.
        // A more direct approach is to get the writer to output to an OutputInterface.
        // Let's use MemoryFile to capture it as a string.
        // A simpler alternative is to write to a temp file and read it, but MemoryFile is cleaner.

        // **Correction:** PhpSpreadsheet writers usually save to a path or an OutputInterface.
        // To return a string, we can use a MemoryStream.
        
        // Alternative: Capture output using output stream
        // ob_start();
        // $writer->save("php://output");
        // return ob_get_clean();
        // This is often complex and depends on context.

        // **Correct and simpler approach:** Write to a stream that we can read from.
        // The most reliable way to get the string content is to write to a memory stream.
        $writer = new Xlsx($spreadsheet);
        // PhpSpreadsheet writers don't have a direct writeToString().
        // They save to a file path or an OutputInterface.
        // We can use a MemoryStream to capture it.

        // If you want the service method to return the string, we need to capture it.
        // The controller will then echo this string after setting headers.
        ob_start(); // Start output buffering
        $writer->save("php://output"); // Save directly to the output stream
        $excelContent = ob_get_clean(); // Capture the output into a string

        return $excelContent;
        // --- ---
    }
}