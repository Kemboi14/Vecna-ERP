<?php

namespace Modules\HR\Filament\Resources\PayrollRunResource\RelationManagers;

use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Core\Support\Money;
use Modules\HR\Models\Payslip;

class PayslipsRelationManager extends RelationManager
{
    protected static string $relationship = 'payslips';
    protected static ?string $title = 'Payslips';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $money = fn ($state) => Money::format($state, null);

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('employee_number')->label('No.')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('employee_name')->label('Employee')->searchable(),
                Tables\Columns\TextColumn::make('gross_pay')->label('Gross')->alignEnd()->formatStateUsing($money),
                Tables\Columns\TextColumn::make('nssf_employee')->label('NSSF')->alignEnd()->formatStateUsing($money),
                Tables\Columns\TextColumn::make('shif')->label('SHIF')->alignEnd()->formatStateUsing($money),
                Tables\Columns\TextColumn::make('ahl_employee')->label('AHL')->alignEnd()->formatStateUsing($money),
                Tables\Columns\TextColumn::make('taxable_pay')->label('Taxable')->alignEnd()->formatStateUsing($money)->toggleable(),
                Tables\Columns\TextColumn::make('paye')->label('PAYE')->alignEnd()->formatStateUsing($money),
                Tables\Columns\TextColumn::make('other_deductions')->label('Other')->alignEnd()->formatStateUsing($money)->toggleable(),
                Tables\Columns\TextColumn::make('net_pay')->label('Net pay')->alignEnd()->weight('bold')->formatStateUsing($money),
                Tables\Columns\TextColumn::make('payment_method')->label('Paid by')->badge()->color('gray'),
                Tables\Columns\IconColumn::make('warnings')->label('')
                    ->state(fn (Payslip $r) => ! empty($r->breakdown['warnings']))
                    ->boolean()->trueIcon('heroicon-o-exclamation-triangle')->trueColor('danger')->falseIcon('')
                    ->tooltip(fn (Payslip $r) => implode(' ', $r->breakdown['warnings'] ?? [])),
            ])
            ->defaultSort('employee_number')
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('pdf')->label('PDF')->icon('heroicon-o-document-arrow-down')
                    ->url(fn (Payslip $r) => route('hr.payslips.pdf', $r), shouldOpenInNewTab: true),
            ]);
    }

    public function infolist(Infolist $infolist): Infolist
    {
        $money = fn ($state) => Money::format($state);
        $entry = fn (string $name, string $label) => Infolists\Components\TextEntry::make($name)->label($label)->formatStateUsing($money);

        return $infolist->schema([
            Infolists\Components\Section::make('Earnings')->columns(4)->schema([
                $entry('basic_salary', 'Basic'), $entry('taxable_allowances', 'Taxable allowances'),
                $entry('non_taxable_allowances', 'Non-taxable allowances'), $entry('gross_pay', 'Gross pay'),
            ]),
            Infolists\Components\Section::make('Statutory')->columns(4)->schema([
                $entry('nssf_tier1_employee', 'NSSF Tier I'), $entry('nssf_tier2_employee', 'NSSF Tier II'),
                $entry('shif', 'SHIF'), $entry('ahl_employee', 'Housing Levy'),
                $entry('pension_deduction', 'Allowable pension'), $entry('taxable_pay', 'Taxable pay'),
                $entry('paye_before_relief', 'Tax charged'), $entry('personal_relief', 'Personal relief'),
                $entry('insurance_relief', 'Insurance relief'), $entry('ahl_relief', 'Housing levy relief'),
                $entry('paye', 'PAYE'),
            ]),
            Infolists\Components\Section::make('Deductions and net')->columns(4)->schema([
                $entry('helb', 'HELB'), $entry('pension_contribution', 'Pension'), $entry('other_deductions', 'Other deductions'),
                $entry('total_deductions', 'Total deductions'), $entry('net_pay', 'Net pay'),
            ]),
            Infolists\Components\Section::make('Employer')->columns(4)->schema([
                $entry('nssf_employer', 'NSSF (employer)'), $entry('ahl_employer', 'Housing Levy (employer)'),
                $entry('nita', 'NITA'), $entry('employer_cost', 'Total cost'),
            ]),
        ]);
    }
}
