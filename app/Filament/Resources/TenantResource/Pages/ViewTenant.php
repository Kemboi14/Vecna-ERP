<?php

namespace App\Filament\Resources\TenantResource\Pages;

use App\Filament\Resources\TenantResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Filament\Infolists;
use Filament\Infolists\Infolist;

class ViewTenant extends ViewRecord
{
    protected static string $resource = TenantResource::class;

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
                Infolists\Components\Section::make('Business Details')
                    ->schema([
                        Infolists\Components\TextEntry::make('business_name')
                            ->label('Business Name'),
                        Infolists\Components\TextEntry::make('business_type')
                            ->badge()
                            ->label('Type'),
                        Infolists\Components\TextEntry::make('business_registration_number')
                            ->label('Registration Number'),
                        Infolists\Components\TextEntry::make('kra_pin')
                            ->label('KRA PIN'),
                    ])
                    ->columns(2),

                Infolists\Components\Section::make('Owner Information')
                    ->schema([
                        Infolists\Components\TextEntry::make('owner_name')
                            ->label('Name'),
                        Infolists\Components\TextEntry::make('owner_email')
                            ->label('Email')
                            ->copyable(),
                        Infolists\Components\TextEntry::make('owner_phone')
                            ->label('Phone')
                            ->copyable(),
                    ])
                    ->columns(3),

                Infolists\Components\Section::make('Subscription')
                    ->schema([
                        Infolists\Components\TextEntry::make('subscription_plan')
                            ->badge()
                            ->label('Plan'),
                        Infolists\Components\TextEntry::make('subscription_status')
                            ->badge()
                            ->label('Status'),
                        Infolists\Components\TextEntry::make('subscription_amount')
                            ->money('KES')
                            ->label('Amount'),
                        Infolists\Components\TextEntry::make('subscription_frequency')
                            ->label('Frequency'),
                        Infolists\Components\TextEntry::make('subscription_start_date')
                            ->date()
                            ->label('Start Date'),
                        Infolists\Components\TextEntry::make('subscription_end_date')
                            ->date()
                            ->label('End Date'),
                    ])
                    ->columns(3),

                Infolists\Components\Section::make('Loyalty Configuration')
                    ->schema([
                        Infolists\Components\TextEntry::make('loyalty_enabled')
                            ->badge()
                            ->formatStateUsing(fn ($state) => $state ? 'Enabled' : 'Disabled')
                            ->color(fn ($state) => $state ? 'success' : 'gray')
                            ->label('Loyalty Points'),
                        Infolists\Components\TextEntry::make('loyalty_points_per_100_kes')
                            ->label('Points per KES 100'),
                        Infolists\Components\TextEntry::make('loyalty_point_value')
                            ->money('KES')
                            ->label('Point Value'),
                        Infolists\Components\TextEntry::make('loyalty_expiry_months')
                            ->suffix(' months')
                            ->label('Points Expiry'),
                    ])
                    ->columns(4),
            ]);
    }
}
