@if($document->etims_invoice_number || $document->etims_cu_serial)
    <div class="section box small">
        <h2>KRA eTIMS</h2>
        @if($document->etims_cu_serial)<div>Control unit serial: <span class="bold">{{ $document->etims_cu_serial }}</span></div>@endif
        @if($document->etims_invoice_number)<div>CU invoice number: <span class="bold">{{ $document->etims_invoice_number }}</span></div>@endif
        @if($document->etims_signed_at)<div>Signed: {{ $document->etims_signed_at->format('d M Y H:i') }}</div>@endif
        @if($document->etims_qr_url)<div>Verify: {{ $document->etims_qr_url }}</div>@endif
    </div>
@endif
