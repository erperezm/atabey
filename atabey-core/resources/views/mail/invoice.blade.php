<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Arial, sans-serif; color: #1f2933;">
    <p>{{ __('invoice.mail_greeting', ['customer' => $customer ?? __('invoice.walk_in')]) }}</p>
    <p>{{ __('invoice.mail_body', ['reference' => $reference, 'issuer' => $issuer, 'total' => $total]) }}</p>
    <p>{{ __('invoice.mail_thanks') }}</p>
    <p><strong>{{ $issuer }}</strong></p>
</body>
</html>
