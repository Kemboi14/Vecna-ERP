<div class="box">
    <h2>{{ $heading ?? 'Bill to' }}</h2>
    <div class="bold" style="font-size: 11px;">{{ $document->billToName() }}</div>
    @if($document->billToAddress())<div>{{ $document->billToAddress() }}</div>@endif
    @if($document->customer?->phone)<div>Tel: {{ $document->customer->phone }}</div>@endif
    @if($document->customer?->email)<div>{{ $document->customer->email }}</div>@endif
    <div>Customer PIN: <span class="bold">{{ $document->billToPin() ?: 'Not provided' }}</span></div>
    @if($document->customer?->code)<div class="muted">Account: {{ $document->customer->code }}</div>@endif
</div>
