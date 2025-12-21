<?php

namespace App\Filament\Resources\PosShiftResource\Pages;

use App\Filament\Resources\PosShiftResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePosShift extends CreateRecord
{
    protected static string $resource = PosShiftResource::class;
    
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
    
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = $data['user_id'] ?? auth()->id();
        $data['started_at'] = $data['started_at'] ?? now();
        $data['status'] = 'open';
        
        return $data;
    }
}
