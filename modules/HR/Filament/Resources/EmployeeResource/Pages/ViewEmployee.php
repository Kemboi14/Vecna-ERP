<?php

namespace Modules\HR\Filament\Resources\EmployeeResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Modules\HR\Filament\Resources\EmployeeResource;
use Filament\Infolists;
use Filament\Infolists\Infolist;

class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Personal Information')
                    ->schema([
                        Infolists\Components\TextEntry::make('employee_number'),
                        Infolists\Components\TextEntry::make('full_name')
                            ->label('Name')
                            ->getStateUsing(fn($record) => "{$record->first_name} {$record->middle_name} {$record->last_name}"),
                        Infolists\Components\TextEntry::make('email')
                            ->icon('heroicon-m-envelope')
                            ->copyable(),
                        Infolists\Components\TextEntry::make('phone')
                            ->icon('heroicon-m-phone'),
                        Infolists\Components\TextEntry::make('date_of_birth')
                            ->date(),
                        Infolists\Components\TextEntry::make('gender'),
                        Infolists\Components\TextEntry::make('national_id'),
                    ])->columns(2),

                Infolists\Components\Section::make('Employment Details')
                    ->schema([
                        Infolists\Components\TextEntry::make('department.name')
                            ->badge(),
                        Infolists\Components\TextEntry::make('role.name')
                            ->badge(),
                        Infolists\Components\TextEntry::make('hire_date')
                            ->date(),
                        Infolists\Components\TextEntry::make('employment_status')
                            ->badge()
                            ->color(fn(string $state): string => match ($state) {
                                'Active' => 'success',
                                'On Leave' => 'warning',
                                'Suspended' => 'danger',
                                'Terminated' => 'gray',
                                default => 'gray',
                            }),
                        Infolists\Components\TextEntry::make('employment_type'),
                        Infolists\Components\TextEntry::make('manager.full_name')
                            ->getStateUsing(fn($record) => $record->manager ? "{$record->manager->first_name} {$record->manager->last_name}" : 'N/A'),
                    ])->columns(2),

                Infolists\Components\Section::make('Compensation')
                    ->schema([
                        Infolists\Components\TextEntry::make('basic_salary')
                            ->money('KES'),
                        Infolists\Components\TextEntry::make('housing_allowance')
                            ->money('KES'),
                        Infolists\Components\TextEntry::make('transport_allowance')
                            ->money('KES'),
                        Infolists\Components\TextEntry::make('medical_allowance')
                            ->money('KES'),
                        Infolists\Components\TextEntry::make('total_compensation')
                            ->label('Total Monthly Compensation')
                            ->money('KES')
                            ->getStateUsing(fn($record) => 
                                $record->basic_salary + 
                                $record->housing_allowance + 
                                $record->transport_allowance + 
                                $record->medical_allowance +
                                $record->other_allowances
                            ),
                    ])->columns(3),

                Infolists\Components\Section::make('Statutory Information')
                    ->schema([
                        Infolists\Components\TextEntry::make('tax_pin')
                            ->label('KRA PIN'),
                        Infolists\Components\TextEntry::make('nhif_number')
                            ->label('NHIF Number'),
                        Infolists\Components\TextEntry::make('nssf_number')
                            ->label('NSSF Number'),
                    ])->columns(3),

                Infolists\Components\Section::make('Bank Details')
                    ->schema([
                        Infolists\Components\TextEntry::make('bank_name'),
                        Infolists\Components\TextEntry::make('bank_account_number')
                            ->copyable(),
                        Infolists\Components\TextEntry::make('bank_branch'),
                    ])->columns(3),

                Infolists\Components\Section::make('Emergency Contact')
                    ->schema([
                        Infolists\Components\TextEntry::make('emergency_contact_name'),
                        Infolists\Components\TextEntry::make('emergency_contact_phone')
                            ->icon('heroicon-m-phone'),
                        Infolists\Components\TextEntry::make('emergency_contact_relationship'),
                    ])->columns(3),
            ]);
    }
}
