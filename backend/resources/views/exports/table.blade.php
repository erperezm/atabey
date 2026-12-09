<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $table->title }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1a1a1a; }
        h1 { font-size: 15px; margin: 0 0 4px; }
        .filters { color: #555; margin: 0 0 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #e8eef4; text-align: left; }
        th, td { padding: 3px 5px; border-bottom: 1px solid #ccd3da; }
        .number { text-align: right; white-space: nowrap; }
        .footer { margin-top: 8px; color: #777; }
    </style>
</head>
<body>
    <h1>{{ $table->title }}</h1>
    @foreach ($table->filters as $filter)
        <p class="filters">{{ $filter['label'] }}: {{ $filter['value'] }}</p>
    @endforeach
    <table>
        <thead>
            <tr>
                @foreach ($table->columns as $column)
                    <th class="{{ ($column['type'] ?? 'text') === 'number' ? 'number' : '' }}">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($table->rows as $row)
                <tr>
                    @foreach ($table->columns as $column)
                        <td class="{{ ($column['type'] ?? 'text') === 'number' ? 'number' : '' }}">{{ $row[$column['key']] ?? '' }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="footer">{{ $date }}</p>
</body>
</html>
