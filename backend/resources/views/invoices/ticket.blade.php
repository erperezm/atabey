<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $reference }}</title>
    <style>
        /* The 80 mm thermal roll: black on white, narrow margins, one column of lines. */
        @page { margin: 8px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #000000; }
        h1 { font-size: 12px; margin: 0 0 2px; text-align: center; }
        p { margin: 1px 0; }
        .center { text-align: center; }
        .voided { font-weight: bold; text-align: center; margin: 4px 0; }
        hr { border: 0; border-top: 1px dashed #000000; margin: 4px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1px 0; vertical-align: top; }
        .num { text-align: right; }
        .grand td { font-weight: bold; font-size: 11px; border-top: 1px solid #000000; }
    </style>
</head>
<body>
    <h1>{{ $issuer['name'] }}</h1>
    @if ($issuer['tax_id'])
        <p class="center">RNC {{ $issuer['tax_id'] }}</p>
    @endif
    @if ($issuer['address'])
        <p class="center">{{ $issuer['address'] }}</p>
    @endif
    <hr>
    <p>{{ __('invoice.title', ['reference' => $reference]) }}</p>
    @if ($copy ?? false)
        <p class="voided">{{ __('invoice.copy') }}</p>
    @endif
    @if ($voided)
        <p class="voided">{{ __('invoice.voided', ['reason' => $voided['reason'] ?? '']) }}</p>
    @endif
    <p>{{ __('invoice.date') }}: {{ $date }}</p>
    <p>{{ __('invoice.customer') }}: {{ $customer ?? __('invoice.walk_in') }}</p>
    @if ($dueDate)
        <p>{{ __('invoice.due') }}: {{ $dueDate }}</p>
    @endif
    <hr>
    <table>
        @foreach ($lines as $line)
            <tr><td colspan="2">{{ $line['name'] }}@if ($line['packaging']) ({{ $line['packaging'] }})@endif</td></tr>
            <tr>
                <td>{{ $line['quantity'] }} x {{ $line['unit_price'] }}</td>
                <td class="num">{{ $line['total'] }}</td>
            </tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>{{ __('invoice.subtotal') }}</td><td class="num">{{ $totals['subtotal'] }}</td></tr>
        <tr><td>{{ __('invoice.discount') }}</td><td class="num">{{ $totals['discount'] }}</td></tr>
        <tr><td>{{ __('invoice.itbis') }}</td><td class="num">{{ $totals['itbis'] }}</td></tr>
        <tr class="grand"><td>{{ __('invoice.total') }}</td><td class="num">{{ $totals['total'] }}</td></tr>
    </table>
    @if ($note)
        <hr>
        <p>{{ $note }}</p>
    @endif
</body>
</html>
