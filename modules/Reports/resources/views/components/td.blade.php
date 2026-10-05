@props(['num' => false])
<td {{ $attributes->merge(['style' => 'padding:0.45rem 0.75rem;border-bottom:1px solid rgba(127,127,127,.12);' . ($num ? 'text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums' : '')]) }}>{{ $slot }}</td>
