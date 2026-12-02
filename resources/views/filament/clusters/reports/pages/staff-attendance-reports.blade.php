<x-filament-panels::page>
    <div class="space-y-6">
        <form wire:submit.prevent>
            {{ $this->form }}
        </form>

        @php $stats = $this->getSummaryStats(); @endphp

        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
            <x-filament::section class="text-center">
                <div class="text-2xl font-bold">{{ $stats['totals']['staff'] ?? 0 }}</div>
                <div class="mt-1 text-xs text-gray-500">Staff members</div>
            </x-filament::section>
            <x-filament::section class="text-center">
                <div class="text-2xl font-bold text-success-600">{{ $stats['totals']['days_present'] ?? 0 }}</div>
                <div class="mt-1 text-xs text-gray-500">Days present</div>
            </x-filament::section>
            <x-filament::section class="text-center">
                <div class="text-2xl font-bold text-danger-600">{{ $stats['totals']['absent_days'] ?? 0 }}</div>
                <div class="mt-1 text-xs text-gray-500">Absent days (Sundays excluded)</div>
            </x-filament::section>
            <x-filament::section class="text-center">
                <div class="text-2xl font-bold text-info-600">{{ number_format((float) ($stats['totals']['worked_hours'] ?? 0), 2) }}</div>
                <div class="mt-1 text-xs text-gray-500">Worked hours</div>
            </x-filament::section>
        </div>

        <x-filament::section>
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-700">
                        <th class="p-2 text-left">Staff member</th>
                        <th class="p-2 text-left">Role</th>
                        <th class="p-2 text-left">Days present</th>
                        <th class="p-2 text-left">Absent days</th>
                        <th class="p-2 text-left">Worked hours</th>
                        <th class="p-2 text-left">Avg hours/session</th>
                        <th class="p-2 text-left">Sessions</th>
                        <th class="p-2 text-left">Breaks</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stats['rows'] ?? [] as $row)
                        <tr class="border-b border-gray-100 dark:border-gray-800">
                            <td class="p-2">{{ $row['name'] }}</td>
                            <td class="p-2">{{ $row['role'] }}</td>
                            <td class="p-2">{{ $row['days_present'] }}</td>
                            <td class="p-2">{{ $row['absent_days'] }}</td>
                            <td class="p-2">{{ number_format((float) $row['worked_hours'], 2) }}</td>
                            <td class="p-2">{{ number_format((float) $row['average_hours_per_session'], 2) }}</td>
                            <td class="p-2">{{ $row['session_count'] }}</td>
                            <td class="p-2">{{ $row['break_count'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="p-2">No staff attendance in the selected range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-filament::section>
    </div>
</x-filament-panels::page>
