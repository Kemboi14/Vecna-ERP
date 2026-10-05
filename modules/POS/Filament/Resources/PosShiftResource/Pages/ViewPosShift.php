<?php

namespace Modules\POS\Filament\Resources\PosShiftResource\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Modules\POS\Filament\Resources\PosShiftResource;
use Modules\POS\Services\ShiftService;

/**
 * Z-report (closed shift: snapshot taken at close) or X-report (open shift: live figures).
 */
class ViewPosShift extends ViewRecord
{
    protected static string $resource = PosShiftResource::class;

    protected static string $view = 'pos::filament.shift-report';

    public function getTitle(): string
    {
        return ($this->record->isOpen() ? 'X-report' : 'Z-report') . ' — ' . $this->record->number;
    }

    /** @return array<string, mixed> */
    public function getReport(): array
    {
        return $this->record->isOpen() || empty($this->record->z_report)
            ? app(ShiftService::class)->zReport($this->record)
            : $this->record->z_report;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Print')->icon('heroicon-o-printer')->color('gray')
                ->extraAttributes(['onclick' => 'window.print(); return false;']),
            PosShiftResource::closeAction(Action::class)->after(fn () => $this->record->refresh()),
        ];
    }
}
