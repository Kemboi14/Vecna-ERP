<?php

namespace Modules\Sales\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Services\Settings;
use Modules\CRM\Models\Customer;
use Modules\Sales\Models\CreditNote;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Models\Receipt;
use Modules\Sales\Support\LineCalculator;

/**
 * A4 PDFs of sales documents (views under sales::pdf.*).
 */
class SalesPdf
{
    public function __construct(protected Settings $settings, protected StatementService $statements)
    {
    }

    public function invoice(Invoice $invoice): DomPdf
    {
        $invoice->loadMissing(['items.product', 'customer', 'allocations.receipt', 'creditNotes']);

        return $this->render('sales::pdf.invoice', [
            'document' => $invoice,
            'title' => $invoice->isDraft() ? 'Draft invoice' : 'Tax invoice',
            'vatAnalysis' => LineCalculator::vatAnalysis($invoice->items),
            'payment' => $this->paymentInstructions($invoice->number ?: $invoice->customer?->code),
        ]);
    }

    public function quotation(Quotation $quotation): DomPdf
    {
        $quotation->loadMissing(['items.product', 'customer']);

        return $this->render('sales::pdf.quotation', [
            'document' => $quotation,
            'title' => 'Quotation',
            'vatAnalysis' => LineCalculator::vatAnalysis($quotation->items),
        ]);
    }

    public function creditNote(CreditNote $creditNote): DomPdf
    {
        $creditNote->loadMissing(['items.product', 'customer', 'invoice']);

        return $this->render('sales::pdf.credit-note', [
            'document' => $creditNote,
            'title' => 'Credit note',
            'vatAnalysis' => LineCalculator::vatAnalysis($creditNote->items),
        ]);
    }

    public function receipt(Receipt $receipt): DomPdf
    {
        $receipt->loadMissing(['customer', 'allocations.invoice', 'account']);

        return $this->render('sales::pdf.receipt', [
            'document' => $receipt,
            'title' => 'Payment receipt',
        ]);
    }

    public function statement(Customer $customer, \DateTimeInterface|string $from, \DateTimeInterface|string $to): DomPdf
    {
        return $this->render('sales::pdf.statement', [
            'statement' => $this->statements->forCustomer($customer, $from, $to),
            'customer' => $customer,
            'title' => 'Customer statement',
            'payment' => $this->paymentInstructions($customer->code),
        ]);
    }

    public function filename(Model $document): string
    {
        $label = match (true) {
            $document instanceof Invoice => 'Invoice',
            $document instanceof Quotation => 'Quotation',
            $document instanceof CreditNote => 'CreditNote',
            $document instanceof Receipt => 'Receipt',
            default => 'Document',
        };

        return $label . '-' . ($document->number ?: 'DRAFT-' . $document->getKey()) . '.pdf';
    }

    /** @return array<string, mixed> */
    public function company(): array
    {
        $s = $this->settings;

        return [
            'name' => $s->companyName(),
            'legal_name' => $s->get('company.legal_name'),
            'kra_pin' => $s->get('company.kra_pin'),
            'vat_registered' => (bool) $s->get('company.vat_registered', true),
            'address' => $s->get('company.address'),
            'city' => $s->get('company.city'),
            'country' => $s->get('company.country'),
            'phone' => $s->get('company.phone'),
            'email' => $s->get('company.email'),
            'website' => $s->get('company.website'),
            'logo' => $this->logoDataUri($s->get('company.logo_path')),
            'footer' => $s->get('sales.invoice_footer'),
        ];
    }

    /** @return array<string, mixed> */
    public function paymentInstructions(?string $accountReference): array
    {
        $s = $this->settings;
        $shortcode = $s->get('mpesa.shortcode');

        return [
            'instructions' => $s->get('sales.payment_instructions'),
            'mpesa_shortcode' => $shortcode,
            'mpesa_type' => $s->get('mpesa.shortcode_type', 'paybill'),
            'mpesa_account' => $accountReference,
            'bank_name' => $s->get('company.bank_name'),
            'bank_branch' => $s->get('company.bank_branch'),
            'bank_account_name' => $s->get('company.bank_account_name') ?: $s->companyName(),
            'bank_account_number' => $s->get('company.bank_account_number'),
        ];
    }

    /** @param array<string, mixed> $data */
    protected function render(string $view, array $data): DomPdf
    {
        return Pdf::loadView($view, $data + ['company' => $this->company()])
            ->setPaper('a4')
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('isRemoteEnabled', false);
    }

    protected function logoDataUri(?string $path): ?string
    {
        if (! filled($path)) {
            return null;
        }

        try {
            foreach (['public', 'local'] as $disk) {
                if (Storage::disk($disk)->exists($path)) {
                    $contents = Storage::disk($disk)->get($path);
                    $mime = Storage::disk($disk)->mimeType($path) ?: 'image/png';

                    return 'data:' . $mime . ';base64,' . base64_encode($contents);
                }
            }
        } catch (\Throwable) {
            // A missing or unreadable logo must never stop a document from printing.
        }

        return null;
    }
}
