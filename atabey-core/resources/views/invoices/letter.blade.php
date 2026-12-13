<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $reference }}</title>
    <style>
        /* DejaVu Sans ships with dompdf and has the accents Spanish needs. */
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2933; }
        h1 { font-size: 20px; margin: 0 0 2px; color: #1b5e3b; }
        h2 { font-size: 15px; margin: 18px 0 6px; }
        p { margin: 2px 0; }
        .muted { color: #667085; }
        .voided { color: #b42318; font-weight: bold; font-size: 14px; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { background: #1b5e3b; color: #ffffff; text-align: left; padding: 6px; font-size: 10px; }
        td { padding: 6px; border-bottom: 1px solid #d0d5dd; }
        .num { text-align: right; }
        .totals { width: 45%; margin-left: 55%; }
        .totals td { border-bottom: 0; padding: 3px 6px; }
        .totals .grand td { border-top: 2px solid #1b5e3b; font-weight: bold; font-size: 13px; }
    </style>
</head>
<body>
    <h1>{{ $issuer['name'] }}</h1>
    @if ($issuer['tax_id'])
        <p>RNC {{ $issuer['tax_id'] }}</p>
    @endif
    @if ($issuer['address'])
        <p class="muted">{{ $issuer['address'] }}</p>
    @endif

    <h2>{{ __('invoice.title', ['reference' => $reference]) }}</h2>
    @if ($copy ?? false)
        <p class="voided">{{ __('invoice.copy') }}</p>
    @endif
    @if ($voided)
        <p class="voided">{{ __('invoice.voided', ['reason' => $voided['reason'] ?? '']) }}</p>
    @endif
    <p>{{ __('invoice.date') }}: {{ $date }}</p>
    <p>{{ __('invoice.customer') }}: {{ $customer ?? __('invoice.walk_in') }}@if ($customerDocument) ({{ $customerDocument }})@endif</p>
    @if ($dueDate)
        <p>{{ __('invoice.due') }}: {{ $dueDate }}</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>{{ __('invoice.code') }}</th>
                <th>{{ __('invoice.product') }}</th>
                <th class="num">{{ __('invoice.quantity') }}</th>
                <th class="num">{{ __('invoice.unit_price') }}</th>
                <th class="num">{{ __('invoice.discount') }}</th>
                <th class="num">{{ __('invoice.itbis') }}</th>
                <th class="num">{{ __('invoice.total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line['code'] }}</td>
                    <td>{{ $line['name'] }}@if ($line['packaging']) <span class="muted">({{ $line['packaging'] }})</span>@endif</td>
                    <td class="num">{{ $line['quantity'] }}</td>
                    <td class="num">{{ $line['unit_price'] }}</td>
                    <td class="num">{{ $line['discount'] }}</td>
                    <td class="num">{{ $line['itbis'] }}</td>
                    <td class="num">{{ $line['total'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('invoice.subtotal') }}</td><td class="num">{{ $totals['subtotal'] }}</td></tr>
        <tr><td>{{ __('invoice.discount') }}</td><td class="num">{{ $totals['discount'] }}</td></tr>
        <tr><td>{{ __('invoice.itbis') }}</td><td class="num">{{ $totals['itbis'] }}</td></tr>
        <tr class="grand"><td>{{ __('invoice.total') }}</td><td class="num">{{ $totals['total'] }}</td></tr>
    </table>

    @if ($note)
        <p class="muted">{{ $note }}</p>
    @endif
</body>
</html>
