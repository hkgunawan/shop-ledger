@php
    use App\Support\Money;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Receipt') }} {{ $sale->number() }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f4f4f5; font: 13px/1.45 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: #111; }
        .receipt { width: 100%; max-width: 360px; margin: 24px auto; background: #fff; padding: 20px 18px; border: 1px solid #e4e4e7; }
        h1 { font-size: 16px; margin: 0; text-align: center; }
        .center { text-align: center; }
        .muted { color: #52525b; }
        hr { border: 0; border-top: 1px dashed #a1a1aa; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1px 0; vertical-align: top; }
        td.amount { text-align: right; white-space: nowrap; padding-left: 8px; }
        .nowrap { white-space: nowrap; }
        /* One row per line, each sized on its own: in a table, the widest
           total would squeeze every line's quantity text on narrow paper. */
        .line { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; padding: 1px 0; }
        .line .amount { white-space: nowrap; text-align: right; }
        .item-name { font-weight: 600; }
        .total td { font-weight: 700; font-size: 15px; }
        .void { border: 2px solid #b91c1c; color: #b91c1c; text-align: center; font-weight: 700; padding: 4px; margin-bottom: 10px; }
        .actions { max-width: 360px; margin: 0 auto 24px; display: flex; gap: 8px; }
        .actions button, .actions a { flex: 1; padding: 10px; font: inherit; border: 1px solid #18181b; background: #18181b; color: #fff; text-align: center; text-decoration: none; cursor: pointer; }
        .actions a { background: #fff; color: #18181b; }
        @media print {
            @page { margin: 4mm; }
            body { background: #fff; }
            .receipt { margin: 0; border: 0; padding: 0; max-width: none; }
            .actions { display: none; }
        }
        /* 58 mm paper: the print head reaches about 48 mm. At this size a
           line holds about 31 characters, close to the printer's own font. */
        @media print and (max-width: 60mm) {
            body { font-size: 10.5px; }
            h1 { font-size: 13px; }
            .total td { font-size: 12px; }
            td.amount { padding-left: 6px; }
            .line { gap: 6px; }
            hr { margin: 6px 0; }
        }
    </style>
</head>
<body>
    <main class="receipt">
        @if ($sale->isVoided())
            <div class="void">{{ __('VOID') }} — {{ $sale->void_reason }}</div>
        @endif

        <h1>{{ $shop->name }}</h1>
        @if ($shop->address)
            <div class="center muted">{{ $shop->address }}</div>
        @endif
        @if ($shop->phone)
            <div class="center muted">{{ $shop->phone }}</div>
        @endif

        <hr>

        <table>
            <tr><td>{{ __('No.') }}</td><td class="amount">{{ $sale->number() }}</td></tr>
            <tr><td>{{ __('Date') }}</td><td class="amount">{{ $sale->occurred_on->translatedFormat('d M Y') }}</td></tr>
            <tr><td>{{ __('Cashier') }}</td><td class="amount">{{ $sale->user->name }}</td></tr>
            <tr><td>{{ __('Customer') }}</td><td class="amount">{{ $sale->customer->name ?? __('Walk-in buyer') }}</td></tr>
            <tr><td>{{ __('Payment') }}</td><td class="amount">{{ $sale->payment_type->label() }}</td></tr>
            @if ($sale->isCredit() && $sale->due_on)
                <tr><td>{{ __('Due') }}</td><td class="amount">{{ $sale->due_on->translatedFormat('d M Y') }}</td></tr>
            @endif
        </table>

        <hr>

        <div>
            @foreach ($sale->items as $item)
                <div class="item-name">{{ $item->product->name }}</div>
                <div class="line">
                    <span class="muted">{{ $item->quantity }} {{ $item->product->unit }} × <span class="nowrap">{{ Money::format($item->unit_price) }}</span></span>
                    <span class="amount">{{ Money::format($item->quantity * $item->unit_price) }}</span>
                </div>
                @if ($item->discount > 0)
                    <div class="line"><span class="muted">{{ __('Discount') }}</span><span class="amount">−{{ Money::format($item->discount) }}</span></div>
                @endif
            @endforeach
        </div>

        <hr>

        <table>
            @if ($sale->discount_total > 0)
                <tr><td>{{ __('Subtotal') }}</td><td class="amount">{{ Money::format($sale->subtotal) }}</td></tr>
                <tr><td>{{ __('Discount') }}</td><td class="amount">−{{ Money::format($sale->discount_total) }}</td></tr>
            @endif
            <tr class="total"><td>{{ __('Total') }}</td><td class="amount">{{ Money::format($sale->total) }}</td></tr>
            @if ($sale->isCredit() && ! $sale->isVoided())
                <tr><td>{{ __('Paid') }}</td><td class="amount">{{ Money::format((int) $sale->payments_sum_amount) }}</td></tr>
                <tr><td>{{ __('Still owed') }}</td><td class="amount">{{ Money::format($sale->balance()) }}</td></tr>
            @endif
            @foreach ($sale->returns as $return)
                <tr><td class="muted">{{ __('Returned on :date', ['date' => $return->occurred_on->translatedFormat('d M Y')]) }}</td><td class="amount">−{{ Money::format($return->total) }}</td></tr>
            @endforeach
        </table>

        <hr>

        <div class="center muted">{{ $shop->receiptFooter ?? __('Thank you') }}</div>
    </main>

    <div class="actions">
        <button type="button" onclick="window.print()">{{ __('Print') }}</button>
        <a href="{{ route('sales.show', $sale) }}">{{ __('Back') }}</a>
    </div>
</body>
</html>
