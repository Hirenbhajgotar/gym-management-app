<?php

declare(strict_types=1);

namespace App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource\Pages;

use App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource;
use App\Services\AttendanceCorrectionService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditGymMemberAttendance extends EditRecord
{
    protected static string $resource = GymMemberAttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $reason = $data['reason'] ?? null;
        unset($data['reason']);

        return resolve(AttendanceCorrectionService::class)->correct(
            $record,
            [...$data, 'reason' => $reason],
            auth()->user()
        );
    }

    protected function getRedirectUrl(): string
    {
        return GymMemberAttendanceResource::getUrl('index');
    }
}
