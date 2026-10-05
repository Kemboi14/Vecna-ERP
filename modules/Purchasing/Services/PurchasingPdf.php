<?php

namespace Modules\Purchasing\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Services\Settings;
use Modules\Purchasing\Models\BillPayment;
use Modules\Purchasing\Models\PurchaseOrder;

/**
 * A4 PDFs for purchasing documents, with the company letterhead from Settings.
 */
class PurchasingPdf
{
    public function __construct(protected Settings $settings)
    {
    }

    public function purchaseOrder(PurchaseOrder $order): DomPdf
    {
        $order->loadMissing(['supplier', 'location', 'items.product.unit', 'creator', 'approver']);

        return Pdf::loadView('purchasing::pdf.purchase-order', [
            'company' => $this->company(),
            'order' => $order,
        ])->setPaper('a4');
    }

    public function remittance(BillPayment $payment): DomPdf
    {
        $payment->loadMissing(['supplier', 'account', 'allocations.bill', 'creator']);

        return Pdf::loadView('purchasing::pdf.remittance', [
            'company' => $this->company(),
            'payment' => $payment,
        ])->setPaper('a4');
    }

    /** @return array<string, mixed> */
    public function company(): array
    {
        $logo = null;
        $path = $this->settings->get('company.logo_path');

        try {
            if ($path && Storage::disk('public')->exists($path)) {
                $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';
                $logo = 'data:' . $mime . ';base64,' . base64_encode(Storage::disk('public')->get($path));
            }
        } catch (\Throwable) {
            $logo = null;
        }

        return [
            'name' => $this->settings->companyName(),
            'legal_name' => $this->settings->get('company.legal_name'),
            'kra_pin' => $this->settings->get('company.kra_pin'),
            'email' => $this->settings->get('company.email'),
            'phone' => $this->settings->get('company.phone'),
            'address' => $this->settings->get('company.address'),
            'city' => $this->settings->get('company.city'),
            'country' => $this->settings->get('company.country'),
            'website' => $this->settings->get('company.website'),
            'currency' => $this->settings->get('finance.currency', 'KES'),
            'logo' => $logo,
        ];
    }
}
