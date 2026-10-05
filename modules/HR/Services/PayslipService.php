<?php

namespace Modules\HR\Services;

use App\Models\Scopes\BranchScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Modules\Core\Services\Settings;
use Modules\HR\Models\PayrollRun;
use Modules\HR\Models\Payslip;

/**
 * Payslip PDFs (dompdf, view hr::pdf.payslip).
 */
class PayslipService
{
    public function __construct(protected Settings $settings)
    {
    }

    /** @return \Barryvdh\DomPDF\PDF */
    public function pdf(Payslip $payslip)
    {
        return $this->render(collect([$payslip]), $payslip->payrollRun);
    }

    /** All payslips of a run in one document, one per page. */
    public function runPdf(PayrollRun $run)
    {
        $payslips = $run->payslips()
            ->with(['employee' => fn ($q) => $q->withoutGlobalScope(BranchScope::class)])
            ->orderBy('employee_number')
            ->get();

        return $this->render($payslips, $run);
    }

    public function filename(Payslip $payslip): string
    {
        return "Payslip-{$payslip->payrollRun->period}-{$payslip->employee_number}.pdf";
    }

    /** @param Collection<int, Payslip> $payslips */
    protected function render(Collection $payslips, PayrollRun $run)
    {
        return Pdf::loadView('hr::pdf.payslip', [
            'payslips' => $payslips,
            'run' => $run,
            'company' => [
                'name' => $this->settings->companyName(),
                'kra_pin' => $this->settings->get('company.kra_pin'),
                'address' => $this->settings->get('company.address'),
                'city' => $this->settings->get('company.city'),
                'phone' => $this->settings->get('company.phone'),
                'email' => $this->settings->get('company.email'),
            ],
        ])->setPaper('a4');
    }
}
