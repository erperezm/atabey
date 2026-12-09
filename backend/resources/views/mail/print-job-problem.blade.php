<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Arial, sans-serif; color: #1f2933;">
    <p>{{ $body }}</p>
    @if ($error)
        <p>{{ __('printing.problem_reason', ['error' => $error]) }}</p>
    @endif
</body>
</html>
