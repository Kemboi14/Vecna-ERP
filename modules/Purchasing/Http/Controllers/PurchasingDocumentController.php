<?php

namespace Modules\Purchasing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Support\Plan;
use Modules\Purchasing\Models\BillPayment;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Services\PurchasingPdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF downloads for purchase orders and payment remittance advices.
 * Records are loaded through their models, so branch scoping applies.
 */
class PurchasingDocumentController extends Controller
{
    public function purchaseOrder(Request $request, int $id, PurchasingPdf $pdf): Response
    {
        abort_unless(Plan::allows('purchasing'), 403);

        $order = PurchaseOrder::query()->findOrFail($id);
        $document = $pdf->purchaseOrder($order);
        $filename = "{$order->number}.pdf";

        return $request->boolean('download') ? $document->download($filename) : $document->stream($filename);
    }

    public function remittance(Request $request, int $id, PurchasingPdf $pdf): Response
    {
        abort_unless(Plan::allows('purchasing'), 403);

        $payment = BillPayment::query()->findOrFail($id);
        $document = $pdf->remittance($payment);
        $filename = "Remittance-{$payment->number}.pdf";

        return $request->boolean('download') ? $document->download($filename) : $document->stream($filename);
    }
}
