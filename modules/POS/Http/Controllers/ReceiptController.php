<?php

namespace Modules\POS\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Modules\Core\Services\Settings;
use Modules\Finance\Services\VatCalculationService;
use Modules\POS\Models\Sale;

/**
 * Printable 80 mm thermal receipt for a POS sale.
 */
class ReceiptController extends Controller
{
    public function __invoke(int $sale, Settings $settings, VatCalculationService $vat): View
    {
        abort_unless(auth()->user()?->can('pos.view'), 403);

        $sale = Sale::query()->with(['items', 'payments', 'cashier', 'register', 'location', 'refunds'])->findOrFail($sale);

        $vatSummary = $vat->summarise($sale->items->map(fn ($i) => [
            'tax_category' => $i->tax_category, 'net' => (float) $i->net, 'vat' => (float) $i->vat,
        ]));

        return view('pos::receipt', [
            'sale' => $sale,
            'vatSummary' => $vatSummary,
            'categories' => config('kenya.vat.categories', []),
            'company' => [
                'name' => $settings->companyName(),
                'legal_name' => $settings->get('company.legal_name'),
                'kra_pin' => $settings->get('company.kra_pin'),
                'phone' => $settings->get('company.phone'),
                'email' => $settings->get('company.email'),
                'address' => $settings->get('company.address'),
                'city' => $settings->get('company.city'),
                'vat_registered' => (bool) $settings->get('company.vat_registered', true),
            ],
            'footer' => $settings->get('pos.receipt_footer'),
            'autoPrint' => request()->boolean('print'),
        ]);
    }
}
