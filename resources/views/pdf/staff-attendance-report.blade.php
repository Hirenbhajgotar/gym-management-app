<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Staff Attendance Report — {{ $gym->name }}</title>
    <style>
        body { font-family: sans-serif; font-size: 11px; color: #111; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .meta { color: #555; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; }
        th { background: #f3f4f6; }
    </style>
</head>
<body>
    <h1>Staff Attendance Report</h1>
    <p class="meta">
        {{ $gym->name }} &middot;
        {{ $filters['from'] ?? 'All time' }} to {{ $filters['to'] ?? 'All time' }}
        @if (! empty($filters['role'])) &middot; Role: {{ $filters['role'] }} @endif
    </p>

    <table>
        <thead>
            <tr>
                <th>Staff member</th>
                <th>Role</th>
                <th>Days present</th>
                <th>Absent days</th>
                <th>Worked hours</th>
                <th>Avg hours/session</th>
                <th>Sessions</th>
                <th>Breaks</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['role'] }}</td>
                    <td>{{ $row['days_present'] }}</td>
                    <td>{{ $row['absent_days'] ?? 0 }}</td>
                    <td>{{ number_format((float) $row['worked_hours'], 2) }}</td>
                    <td>{{ number_format((float) $row['average_hours_per_session'], 2) }}</td>
                    <td>{{ $row['session_count'] }}</td>
                    <td>{{ $row['break_count'] }}</td>
                </tr>
            @empty
                <tr><td colspan="7">No staff attendance in the selected range.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
