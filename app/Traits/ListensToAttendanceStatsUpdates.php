<?php

declare(strict_types=1);

namespace App\Traits;

/**
 * Builds the Livewire listener for the gym-private attendance-stats broadcast.
 */
trait ListensToAttendanceStatsUpdates
{
    /**
     * @return array<string, string>
     */
    protected function getAttendanceStatsListeners(int|string|null $gymId, string $action): array
    {
        return ["echo-private:reports.{$gymId},.AttendanceStatsUpdated" => $action];
    }
}
