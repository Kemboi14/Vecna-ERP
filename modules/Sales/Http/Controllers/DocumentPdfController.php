<?php

namespace Modules\Sales\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Support\Plan;
use Modules\CRM\Models\Customer;
use Modules\Sales\Models\CreditNote;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Models\Receipt;
use Modules\Sales\Services\SalesPdf;
use Symfony\Component\HttpFoundation\Response;

class DocumentPdfController extends Controller
{
    public function __construct(protected SalesPdf $pdf)
    {
    }

    public function invoice(Request $request, Invoice $invoice): Response
    {
        return $this->respond($request, $this->pdf->invoice($invoice), $this->pdf->filename($invoice));
    }

    public function quotation(Request $request, Quotation $quotation): Response
    {
        return $this->respond($request, $this->pdf->quotation($quotation), $this->pdf->filename($quotation));
    }

    public function creditNote(Request $request, CreditNote $creditNote): Response
    {
        return $this->respond($request, $this->pdf->creditNote($creditNote), $this->pdf->filename($creditNote));
    }

    public function receipt(Request $request, Receipt $receipt): Response
    {
        return $this->respond($request, $this->pdf->receipt($receipt), $this->pdf->filename($receipt));
    }

    public function statement(Request $request, Customer $customer): Response
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = $data['from'] ?? today()->subMonths(3)->startOfMonth()->toDateString();
        $to = $data['to'] ?? today()->toDateString();

        return $this->respond($request, $this->pdf->statement($customer, $from, $to), "Statement-{$customer->code}-{$to}.pdf");
    }

    protected function respond(Request $request, \Barryvdh\DomPDF\PDF $pdf, string $filename): Response
    {
        abort_unless(Plan::allows('sales'), 403, 'Your plan does not include Sales.');

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }
}
