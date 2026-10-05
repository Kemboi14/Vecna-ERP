<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 16px; margin: 0; }
        .company { font-size: 12px; font-weight: bold; }
        .meta { color: #555; margin-bottom: 10px; }
        .footer { margin-top: 16px; color: #777; font-size: 9px; }
    </style>
</head>
<body>
    <div class="company">{{ $company }}@if ($kraPin) &middot; PIN {{ $kraPin }}@endif</div>
    <h1>{{ $report['title'] }}</h1>
    <div class="meta">{{ $report['subtitle'] ?? '' }} &middot; Amounts in KES</div>

    @include('finance::partials.report-table', ['report' => $report, 'pdf' => true])

    <div class="footer">Generated {{ $generatedAt }}@if ($generatedBy) by {{ $generatedBy }}@endif · Vecna ERP</div>
</body>
</html>
