<?php

namespace Modules\HR\Http\Controllers;

use Illuminate\Routing\Controller;
use Modules\Core\Support\Plan;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Models\PayrollRun;
use Modules\HR\Models\Payslip;
use Modules\HR\Services\PayslipService;
use Modules\HR\Services\StatutoryReportService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payslip PDFs and statutory CSV downloads. Salary data requires payroll.process,
 * except that an employee linked to the signed-in user may download their own payslip.
 */
class PayrollDocumentController extends Controller
{
    public function payslip(Payslip $payslip, PayslipService $service): Response
    {
        $user = auth()->user();
        $own = $payslip->employee()->withoutGlobalScopes()->value('user_id') === $user?->id;
        abort_unless(Plan::allows('hr') && ($own || $user?->can('payroll.process')), 403);
        abort_if($payslip->payrollRun->status === PayrollRun::STATUS_VOID && ! $user?->can('payroll.process'), 404);

        return $service->pdf($payslip)->download($service->filename($payslip));
    }

    public function runPayslips(PayrollRun $run, PayslipService $service): Response
    {
        $this->authorizePayroll();

        return $service->runPdf($run)->download("Payslips-{$run->period}-{$run->number}.pdf");
    }

    public function report(PayrollRun $run, string $report, StatutoryReportService $reports): Response
    {
        $this->authorizePayroll();

        try {
            $data = $reports->report($run, $report);
        } catch (HRException $e) {
            abort(422, $e->getMessage());
        }

        return response($reports->toCsv($data), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $data['filename'] . '"',
        ]);
    }

    protected function authorizePayroll(): void
    {
        abort_unless(Plan::allows('hr') && auth()->user()?->can('payroll.process'), 403);
    }
}
