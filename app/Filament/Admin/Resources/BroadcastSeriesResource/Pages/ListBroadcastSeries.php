<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BroadcastSeriesResource\Pages;

use App\Filament\Admin\Resources\BroadcastSeriesResource;
use Filament\Resources\Pages\ListRecords;

class ListBroadcastSeries extends ListRecords
{
    protected static string $resource = BroadcastSeriesResource::class;
}
