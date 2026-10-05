@props(['headers' => [], 'numeric' => []])
{{-- Plain table styled inline so it renders without a compiled theme. --}}
<div style="overflow-x:auto">
    <table style="width:100%;border-collapse:collapse;font-size:0.875rem">
        <thead>
            <tr>
                @foreach ($headers as $i => $header)
                    <th style="padding:0.5rem 0.75rem;border-bottom:1px solid rgba(127,127,127,.3);font-weight:600;text-align:{{ in_array($i, $numeric) ? 'right' : 'left' }};white-space:nowrap">{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>{{ $slot }}</tbody>
        @isset($foot)<tfoot style="font-weight:700">{{ $foot }}</tfoot>@endisset
    </table>
</div>
