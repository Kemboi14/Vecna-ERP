@if($payment['mpesa_shortcode'] || $payment['bank_account_number'] || $payment['instructions'])
    <div class="section box">
        <h2>How to pay</h2>
        <table>
            <tr>
                @if($payment['mpesa_shortcode'])
                    <td style="vertical-align: top; width: 50%;">
                        <div class="bold">M-Pesa</div>
                        @if($payment['mpesa_type'] === 'till')
                            <div>Lipa na M-Pesa &rarr; Buy Goods &rarr; Till No. <span class="bold">{{ $payment['mpesa_shortcode'] }}</span></div>
                        @else
                            <div>Lipa na M-Pesa &rarr; Pay Bill</div>
                            <div>Business No.: <span class="bold">{{ $payment['mpesa_shortcode'] }}</span></div>
                            <div>Account No.: <span class="bold">{{ $payment['mpesa_account'] }}</span></div>
                        @endif
                    </td>
                @endif
                @if($payment['bank_account_number'])
                    <td style="vertical-align: top;">
                        <div class="bold">Bank transfer</div>
                        @if($payment['bank_name'])<div>{{ $payment['bank_name'] }}@if($payment['bank_branch']), {{ $payment['bank_branch'] }}@endif</div>@endif
                        <div>Account name: {{ $payment['bank_account_name'] }}</div>
                        <div>Account no.: <span class="bold">{{ $payment['bank_account_number'] }}</span></div>
                        <div>Reference: {{ $payment['mpesa_account'] }}</div>
                    </td>
                @endif
            </tr>
        </table>
        @if($payment['instructions'])<div style="margin-top: 4px;">{!! nl2br(e($payment['instructions'])) !!}</div>@endif
    </div>
@endif
