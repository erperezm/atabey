<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Arial, sans-serif; color: #1f2933;">
    <p>{{ __('printing.offline_body', ['agent' => $agent, 'project' => $project, 'minutes' => $minutes]) }}</p>
</body>
</html>
