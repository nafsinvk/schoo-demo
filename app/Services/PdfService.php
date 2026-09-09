<?php

namespace App\Services;

error_reporting(error_reporting() & ~E_DEPRECATED);
use Dompdf\Dompdf;
use Dompdf\Options;
use App\Config\App; // For LOGO_PATH and APP_NAME
use App\Core\View;

class PdfService
{
     /**
     * Generates a PDF for a single payment.
     * @param array $paymentDetails
     * @return string
     */
    public function generateReceiptPdf(array $paymentDetails): string
    {
        // This method can still be used for single receipts or emails
        return $this->generateConsolidatedReceiptPdf([$paymentDetails]);
    }

    /**
     * Generates a consolidated PDF receipt for multiple payments.
     *
     * @param array $allPaymentDetails An array of payment detail arrays.
     * @return string The binary content of the PDF file.
     */
    public function generateConsolidatedReceiptPdf(array $allPaymentDetails): string
    {
        if (empty($allPaymentDetails)) {
            throw new \Exception("No payment details provided to generate PDF.");
        }

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        // dompdf refuses local files outside its chroot, which defaults to its own install
        // directory. Without this the logo would have to be fetched over HTTP instead.
        $options->set('chroot', dirname(__DIR__, 2));

        $dompdf = new Dompdf($options);

        // We will pass the array of payments to the same receipt template.
        // The template will need to be updated to handle an array.
        ob_start();
        View::renderComponent('receipt_template', ['payments' => $allPaymentDetails]);
        $html = ob_get_clean();

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Generates the end-of-day cash sheet.
     *
     * @param array $report from CashReportService::getDayReport()
     */
    public function generateCashDaySheetPdf(array $report): string
    {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        // dompdf refuses local files outside its chroot, which defaults to its own
        // install directory. Without this the logo is read as a remote URL, which means
        // a second HTTP request back to this server — a deadlock on a single-worker host.
        $options->set('chroot', dirname(__DIR__, 2));

        $dompdf = new Dompdf($options);

        ob_start();
        View::renderComponent('cash_day_pdf_template', ['report' => $report]);
        $html = ob_get_clean();

        $dompdf->loadHtml($html);
        // Landscape: the sheet has eight columns and is meant to be read, not squinted at.
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * The attendance dashboard's insight panels as a printable sheet.
     *
     * @param array $data from AdminAttendanceController::gatherInsights()
     */
    public function generateAttendanceInsightsPdf(array $data): string
    {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        // dompdf refuses local files outside its chroot, which defaults to its own
        // install directory. Without this the logo is read as a remote URL, which means
        // a second HTTP request back to this server — a deadlock on a single-worker host.
        $options->set('chroot', dirname(__DIR__, 2));

        $dompdf = new Dompdf($options);

        ob_start();
        View::renderComponent('attendance_insights_pdf_template', ['data' => $data]);
        $html = ob_get_clean();

        $dompdf->loadHtml($html);
        // Portrait: the widest of these tables is five columns, and the sheet is read
        // as a list of findings rather than a wide grid.
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Generates a PDF for payment history
     * @param array $student
     * @param array $payments
     * @param float $totalPaid
     * @return string
     */
    public function generatePaymentHistoryPdf(array $student, array $payments, float $totalPaid): string
    {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        // dompdf refuses local files outside its chroot, which defaults to its own install
        // directory. Without this the logo would have to be fetched over HTTP instead.
        $options->set('chroot', dirname(__DIR__, 2));

        $dompdf = new Dompdf($options);

        // Generate HTML content
        ob_start();
        View::renderComponent('payment_history_pdf_template', [
            'student' => $student,
            'payments' => $payments,
            'totalPaid' => $totalPaid
        ]);
        $html = ob_get_clean();

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Generates a PDF for class attendance report
     * @param array $class
     * @param array $records
     * @param array $stats
     * @param string $startDate
     * @param string $endDate
     * @return string
     */
    public function generateAttendancePdf(array $class, array $records, array $stats, string $startDate, string $endDate): string
    {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        // dompdf refuses local files outside its chroot, which defaults to its own install
        // directory. Without this the logo would have to be fetched over HTTP instead.
        $options->set('chroot', dirname(__DIR__, 2));

        $dompdf = new Dompdf($options);

        // Group records by date
        $recordsByDate = [];
        foreach ($records as $record) {
            $date = $record['attendance_date'];
            if (!isset($recordsByDate[$date])) {
                $recordsByDate[$date] = [];
            }
            $recordsByDate[$date][] = $record;
        }

        // Generate HTML content
        ob_start();
        View::renderComponent('attendance_pdf_template', [
            'class' => $class,
            'records' => $records,
            'recordsByDate' => $recordsByDate,
            'stats' => $stats,
            'startDate' => $startDate,
            'endDate' => $endDate
        ]);
        $html = ob_get_clean();

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Generates a PDF for individual student attendance report
     * @param array $student
     * @param array $class
     * @param array $records
     * @param array $stats
     * @param string $startDate
     * @param string $endDate
     * @return string
     */
    public function generateStudentAttendancePdf(array $student, array $class, array $records, array $stats, string $startDate, string $endDate): string
    {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        // dompdf refuses local files outside its chroot, which defaults to its own install
        // directory. Without this the logo would have to be fetched over HTTP instead.
        $options->set('chroot', dirname(__DIR__, 2));

        $dompdf = new Dompdf($options);

        // Generate HTML content
        ob_start();
        View::renderComponent('student_attendance_pdf_template', [
            'student' => $student,
            'class' => $class,
            'records' => $records,
            'stats' => $stats,
            'startDate' => $startDate,
            'endDate' => $endDate
        ]);
        $html = ob_get_clean();

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}
