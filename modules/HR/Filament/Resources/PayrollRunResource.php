<?php

namespace Modules\HR\Filament\Resources;

use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\HR\Filament\Resources\PayrollRunResource\Pages;
use Modules\HR\Filament\Resources\PayrollRunResource\RelationManagers;
use Modules\HR\Models\PayrollRun;

class PayrollRunResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = PayrollRun::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationGroup = 'HR & Payroll';
    protected static ?int $navigationSort = 30;
    protected static ?string $navigationLabel = 'Payroll runs';
    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'hr';
    }

    protected static function managePermission(): string
    {
        return 'payroll.process';
    }

    /** Salary data: payroll processors only. */
    public static function canViewAny(): bool
    {
        return static::userCan('hr.view') && static::userCan('payroll.process');
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function statusColor(?string $state): string
    {
        return match ($state) {
            PayrollRun::STATUS_DRAFT => 'gray',
            PayrollRun::STATUS_APPROVED => 'warning',
            PayrollRun::STATUS_PAID => 'success',
            PayrollRun::STATUS_VOID => 'danger',
            default => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        $money = fn ($state) => Money::format($state);

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('period_start')->label('Period')->date('F Y')->sortable(),
                Tables\Columns\TextColumn::make('pay_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('employee_count')->label('Staff')->alignEnd(),
                Tables\Columns\TextColumn::make('total_gross')->label('Gross')->alignEnd()->formatStateUsing($money),
                Tables\Columns\TextColumn::make('total_paye')->label('PAYE')->alignEnd()->formatStateUsing($money)->toggleable(),
                Tables\Columns\TextColumn::make('total_net')->label('Net pay')->alignEnd()->formatStateUsing($money),
                Tables\Columns\TextColumn::make('total_employer_cost')->label('Employer cost')->alignEnd()->formatStateUsing($money)->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => PayrollRun::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => static::statusColor($state)),
            ])
            ->defaultSort('period', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(PayrollRun::STATUSES),
                Tables\Filters\Filter::make('year')
                    ->form([\Filament\Forms\Components\TextInput::make('year')->numeric()->placeholder((string) now()->year)])
                    ->query(fn (Builder $query, array $data) => $query->when($data['year'] ?? null, fn ($q, $y) => $q->where('period', 'like', "{$y}-%"))),
            ])
            ->actions([Tables\Actions\ViewAction::make()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        $money = fn ($state) => Money::format($state);

        return $infolist->schema([
            Infolists\Components\Section::make()->columns(4)->schema([
                Infolists\Components\TextEntry::make('number'),
                Infolists\Components\TextEntry::make('period_start')->label('Period')->date('F Y'),
                Infolists\Components\TextEntry::make('pay_date')->date('d M Y'),
                Infolists\Components\TextEntry::make('status')->badge()
                    ->formatStateUsing(fn ($state) => PayrollRun::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => static::statusColor($state)),
                Infolists\Components\TextEntry::make('employee_count')->label('Employees'),
                Infolists\Components\TextEntry::make('journalEntry.number')->label('Salary journal')->placeholder('Not posted'),
                Infolists\Components\TextEntry::make('paymentJournalEntry.number')->label('Payment journal')->placeholder('Not paid'),
                Infolists\Components\TextEntry::make('paymentAccount.name')->label('Paid from')->placeholder('—'),
                Infolists\Components\TextEntry::make('void_reason')->label('Void reason')->visible(fn (PayrollRun $r) => $r->status === PayrollRun::STATUS_VOID)->columnSpanFull(),
                Infolists\Components\TextEntry::make('notes')->visible(fn (PayrollRun $r) => filled($r->notes))->columnSpanFull(),
            ]),
            Infolists\Components\Section::make('Totals')->columns(4)->schema([
                Infolists\Components\TextEntry::make('total_gross')->label('Gross pay')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_paye')->label('PAYE')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_nssf_employee')->label('NSSF (employee)')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_nssf_employer')->label('NSSF (employer)')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_shif')->label('SHIF')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_ahl_employee')->label('Housing Levy (employee)')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_ahl_employer')->label('Housing Levy (employer)')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_nita')->label('NITA')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_helb')->label('HELB')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_pension')->label('Pension')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_other_deductions')->label('Other deductions')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_net')->label('Net pay')->weight('bold')->formatStateUsing($money),
                Infolists\Components\TextEntry::make('total_employer_cost')->label('Total employer cost')->weight('bold')->formatStateUsing($money),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\PayslipsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayrollRuns::route('/'),
            'view' => Pages\ViewPayrollRun::route('/{record}'),
        ];
    }
}
