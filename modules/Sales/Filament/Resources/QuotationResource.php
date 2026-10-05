<?php

namespace Modules\Sales\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Sales\Filament\Resources\QuotationResource\Pages;
use Modules\Sales\Filament\Support\DocumentForm;
use Modules\Sales\Filament\Support\DocumentTable;
use Modules\Sales\Models\Quotation;

class QuotationResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Quotation::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-duplicate';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'sales';
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCan(static::managePermission()) && $record->isEditable();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema(DocumentForm::schema([
            Forms\Components\DatePicker::make('issue_date')->label('Quotation date')->required()->default(today())->native(false)->displayFormat('d M Y'),
            Forms\Components\DatePicker::make('valid_until')->label('Valid until')->native(false)->displayFormat('d M Y')
                ->default(today()->addDays(30)),
        ], 'Customer enquiry reference'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('issue_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('valid_until')->label('Valid until')->date('d M Y')->sortable(),
                DocumentTable::money('total', 'Total'),
                DocumentTable::status(Quotation::class),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                DocumentTable::statusFilter(Quotation::class),
                DocumentTable::dateFilter('issue_date', 'Quotation date'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()
                ->schema([
                    Infolists\Components\TextEntry::make('number')->label('Quotation no.')->weight('bold'),
                    DocumentTable::statusEntry(Quotation::class),
                    Infolists\Components\TextEntry::make('customer.name')->label('Customer'),
                    Infolists\Components\TextEntry::make('reference')->label('Customer reference')->placeholder('-'),
                    Infolists\Components\TextEntry::make('issue_date')->label('Date')->date('d M Y'),
                    Infolists\Components\TextEntry::make('valid_until')->label('Valid until')->date('d M Y')->placeholder('-'),
                    Infolists\Components\TextEntry::make('convertedOrder.number')->label('Sales order')->placeholder('-'),
                    Infolists\Components\TextEntry::make('convertedInvoice.number')->label('Invoice')
                        ->state(fn (Quotation $record) => $record->convertedInvoice?->displayNumber())->placeholder('-'),
                    Infolists\Components\TextEntry::make('decline_reason')->label('Decline reason')->visible(fn (Quotation $record) => filled($record->decline_reason)),
                ])
                ->columns(4),
            Infolists\Components\Section::make('Lines')->schema([DocumentTable::linesEntry()]),
            Infolists\Components\Section::make('Totals')->schema(DocumentTable::totalsEntries())->columns(4),
            Infolists\Components\Section::make('Notes')
                ->schema([
                    Infolists\Components\TextEntry::make('notes')->placeholder('-'),
                    Infolists\Components\TextEntry::make('terms')->placeholder('-'),
                ])
                ->columns(2)
                ->collapsible(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListQuotations::route('/'),
            'create' => Pages\CreateQuotation::route('/create'),
            'view' => Pages\ViewQuotation::route('/{record}'),
            'edit' => Pages\EditQuotation::route('/{record}/edit'),
        ];
    }
}
