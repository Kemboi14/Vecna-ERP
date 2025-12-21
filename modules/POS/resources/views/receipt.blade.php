<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - {{ $sale->invoice_no }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Courier New', monospace;
            font-size: 12px;
            line-height: 1.4;
            padding: 20px;
            max-width: 300px;
            margin: 0 auto;
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2px dashed #000;
            padding-bottom: 15px;
        }

        .header h1 {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .header p {
            font-size: 10px;
            margin: 2px 0;
        }

        .info {
            margin-bottom: 15px;
            font-size: 11px;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            margin: 3px 0;
        }

        .items {
            margin: 15px 0;
        }

        .items-header {
            display: flex;
            justify-content: space-between;
            font-weight: bold;
            border-top: 2px dashed #000;
            border-bottom: 2px dashed #000;
            padding: 5px 0;
            font-size: 11px;
        }

        .item {
            padding: 5px 0;
            border-bottom: 1px dashed #ccc;
        }

        .item-name {
            font-weight: bold;
            margin-bottom: 2px;
        }

        .item-details {
            display: flex;
            justify-content: space-between;
            font-size: 11px;
        }

        .totals {
            margin-top: 15px;
            border-top: 2px dashed #000;
            padding-top: 10px;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            margin: 5px 0;
            font-size: 11px;
        }

        .total-row.grand {
            font-size: 14px;
            font-weight: bold;
            margin-top: 8px;
            padding-top: 8px;
            border-top: 2px solid #000;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            border-top: 2px dashed #000;
            padding-top: 15px;
            font-size: 10px;
        }

        .footer p {
            margin: 5px 0;
        }

        @media print {
            body {
                padding: 10px;
            }

            @page {
                size: 80mm auto;
                margin: 0;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ config('app.name', 'Vecna ERP') }}</h1>
        <p>{{ $sale->location->name }}</p>
        <p>Tel: +254 700 000 000</p>
        <p>PIN: P051234567X</p>
        <p>Email: info@vecna-erp.com</p>
    </div>

    <div class="info">
        <div class="info-row">
            <span><strong>Invoice:</strong></span>
            <span>{{ $sale->invoice_no }}</span>
        </div>
        <div class="info-row">
            <span><strong>Date/Time:</strong></span>
            <span>{{ $sale->created_at->format('d/m/Y H:i') }}</span>
        </div>
        <div class="info-row">
            <span><strong>Cashier:</strong></span>
            <span>{{ $sale->user->name }}</span>
        </div>
        @if($sale->customer)
            <div class="info-row">
                <span><strong>Customer:</strong></span>
                <span>{{ $sale->customer->company_name ?? $sale->customer->contact_person }}</span>
            </div>
        @endif
    </div>

    <div class="items">
        <div class="items-header">
            <span>Item</span>
            <span>Qty x Price</span>
            <span>Total</span>
        </div>

        @foreach($sale->items as $item)
            <div class="item">
                <div class="item-name">{{ $item->product->name }}</div>
                <div class="item-details">
                    <span>{{ $item->product->sku }}</span>
                    <span>{{ $item->quantity }} x {{ number_format($item->unit_price, 2) }}</span>
                    <span><strong>{{ number_format($item->subtotal, 2) }}</strong></span>
                </div>
            </div>
        @endforeach
    </div>

    <div class="totals">
        <div class="total-row">
            <span>Subtotal:</span>
            <span>KES {{ number_format($sale->total_amount, 2) }}</span>
        </div>
        <div class="total-row">
            <span>Discount:</span>
            <span>KES {{ number_format($sale->discount_amount, 2) }}</span>
        </div>
        <div class="total-row">
            <span>Tax (16%):</span>
            <span>KES {{ number_format($sale->tax_amount, 2) }}</span>
        </div>
        <div class="total-row grand">
            <span>TOTAL PAID:</span>
            <span>KES {{ number_format($sale->payable_amount, 2) }}</span>
        </div>
        <div class="total-row">
            <span>Payment Method:</span>
            <span>{{ strtoupper($sale->payment_method) }}</span>
        </div>
        <div class="total-row">
            <span>Status:</span>
            <span>{{ strtoupper($sale->payment_status) }}</span>
        </div>
    </div>

    <div class="footer">
        <p><strong>Thank you for your business!</strong></p>
        <p>Goods once sold cannot be returned</p>
        <p>For support: support@vecna-erp.com</p>
        <p style="margin-top: 10px;">Powered by Vecna ERP</p>
        <p style="font-size: 9px;">{{ now()->format('d/m/Y H:i:s') }}</p>
    </div>

    <script>
        // Auto-print on load
        window.onload = function() {
            window.print();
        };
    </script>
</body>
</html>
