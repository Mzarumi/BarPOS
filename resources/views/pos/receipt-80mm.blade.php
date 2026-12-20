<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Receipt {{ $sale->receipt_no }}</title>
    <style>
        * { box-sizing: border-box; font-family: 'Courier New', monospace; }
        body { background: #f1f5f9; margin: 0; padding: 20px; display: flex; flex-direction: column; align-items: center; }
        .ticket { width: 80mm; background: #fff; padding: 14px 12px; color: #000; font-size: 12px; box-shadow: 0 2px 12px rgba(0,0,0,0.08); }
        .center { text-align: center; }
        .bold { font-weight: bold; }
        .line { border-top: 1px dashed #333; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        td { padding: 2px 0; vertical-align: top; }
        .r { text-align: right; }
        .controls { margin-bottom: 14px; display: flex; gap: 8px; }
        .btn { padding: 8px 16px; border: 0; border-radius: 6px; font-family: sans-serif; font-size: 13px; cursor: pointer; font-weight: 600; text-decoration: none; }
        .btn-print { background: #059669; color: #fff; }
        .btn-back { background: #e2e8f0; color: #0f172a; }
        @media print {
            body { background: #fff; padding: 0; }
            .ticket { box-shadow: none; width: 80mm; }
            .controls { display: none; }
        }
    </style>
</head>
<body>
    <div class="controls">
        <button class="btn btn-print" onclick="window.print()">Print 80mm Receipt</button>
        <a class="btn btn-back" href="{{ route('pos.terminal') }}">Back to POS</a>
    </div>

    <div class="ticket">
        <div class="center bold" style="font-size: 15px;">{{ $company->name }}</div>
        @if($company->legal_name)
            <div class="center" style="font-size: 10px;">{{ $company->legal_name }}</div>
        @endif
        @if($company->tax_pin)
            <div class="center" style="font-size: 10px;">PIN: {{ $company->tax_pin }}</div>
        @endif
        <div class="center" style="font-size: 10px;">{{ $sale->location?->name }}</div>

        <div class="line"></div>
        <table>
            <tr><td>Receipt:</td><td class="r bold">{{ $sale->receipt_no }}</td></tr>
            <tr><td>Date:</td><td class="r">{{ ($sale->completed_at ?? $sale->created_at)->format('Y-m-d H:i') }}</td></tr>
            <tr><td>Cashier:</td><td class="r">{{ $sale->cashier?->name }}</td></tr>
            @if($sale->table)
                <tr><td>Table:</td><td class="r">{{ $sale->table->code }} ({{ $sale->table->name }})</td></tr>
            @endif
            <tr><td>Status:</td><td class="r bold">{{ strtoupper($sale->status) }}</td></tr>
        </table>

        <div class="line"></div>
        <table>
            <thead>
                <tr class="bold">
                    <td>Item</td>
                    <td class="r">Qty</td>
                    <td class="r">Amount</td>
                </tr>
            </thead>
            <tbody>
                @foreach($sale->lines as $line)
                    <tr>
                        <td>
                            {{ $line->item_name }}
                            <div style="font-size:10px;color:#444;">{{ $line->unit_of_measure_code }} @ {{ number_format((float)$line->unit_price, 2) }}</div>
                        </td>
                        <td class="r">{{ number_format((float)$line->quantity, 2) }}</td>
                        <td class="r">{{ number_format((float)$line->line_total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="line"></div>
        <table>
            <tr><td>Subtotal</td><td class="r">{{ number_format((float)$sale->subtotal_amount, 2) }}</td></tr>
            @if((float)$sale->discount_amount > 0)
                <tr><td>Discount ({{ number_format((float)$sale->discount_percent, 1) }}%)</td><td class="r">-{{ number_format((float)$sale->discount_amount, 2) }}</td></tr>
            @endif
            <tr><td>VAT Incl. (16%)</td><td class="r">{{ number_format((float)$sale->vat_amount, 2) }}</td></tr>
            <tr class="bold" style="font-size:14px;">
                <td>TOTAL {{ $company->currency_code }}</td>
                <td class="r">{{ number_format((float)$sale->total_amount, 2) }}</td>
            </tr>
        </table>

        <div class="line"></div>
        <table>
            @foreach($sale->payments as $pay)
                <tr>
                    <td>
                        {{ strtoupper(str_replace('_', ' ', $pay->payment_method)) }}
                        @if($pay->reference_no)
                            <div style="font-size:10px;">Ref: {{ $pay->reference_no }}</div>
                        @endif
                    </td>
                    <td class="r">{{ number_format((float)$pay->tendered_amount ?: (float)$pay->amount, 2) }}</td>
                </tr>
            @endforeach
            @if((float)$sale->change_amount > 0)
                <tr class="bold"><td>Change</td><td class="r">{{ number_format((float)$sale->change_amount, 2) }}</td></tr>
            @endif
        </table>

        <div class="line"></div>
        <div class="center" style="font-size: 10px;">
            {{ $company->settings['receipt_footer'] ?? 'Thank you for your business!' }}
        </div>
        <div class="center" style="font-size: 9px; margin-top: 4px; color: #555;">
            Powered by BarPOS ERP · G/L Reg #{{ $sale->gl_register_id ?? '-' }}
        </div>
    </div>
</body>
</html>
