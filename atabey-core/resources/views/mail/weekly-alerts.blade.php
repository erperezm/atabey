<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Arial, sans-serif; color: #1f2933;">
    <p>{{ __('stats.weekly_intro', ['project' => $project, 'to' => $until]) }}</p>
    <ul style="padding-left: 1.2rem;">
        @foreach ($alerts as $alert)
            <li style="margin-bottom: 0.75rem;">
                <strong style="color: #b91c1c;">{{ __('stats.indicators.'.$alert['key']) }}</strong>:
                @if ($alert['format'] === 'money') RD$ {{ number_format((float) $alert['value'], 2) }}
                @elseif ($alert['format'] === 'percent') {{ number_format((float) $alert['value'], 1) }}%
                @else {{ number_format((float) $alert['value'], 1) }}
                @endif
                <br>{{ __('stats.weekly_action') }}: {{ __('stats.actions.'.$alert['key']) }}
            </li>
        @endforeach
    </ul>
    <p><a href="{{ $link }}">{{ __('stats.weekly_open') }}</a></p>
</body>
</html>
