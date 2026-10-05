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
use Modules\Sales\Filament\Resources\InvoiceResource\Pages;
use Modules\Sales\Filament\Support\DocumentForm;
use Modules\Sales\Filament\Support\DocumentTable;
use Modules\Sales\Models\Invoice;

class InvoiceResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 30;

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
        return false; // drafts are deleted through InvoiceService (edit page action)
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema(DocumentForm::schema([
            Forms\Components\DatePicker::make('issue_date')->label('Invoice date')->required()->default(today())->native(false)->displayFormat('d M Y'),
            Forms\Components\DatePicker::make('due_date')->label('Due date')->native(false)->displayFormat('d M Y')
                ->helperText('Leave blank to use the customer\'s payment terms.'),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->placeholder('Draft')->weight('bold'),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('issue_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('due_date')->label('Due')->date('d M Y')->sortable()
                    ->color(fn (Invoice $record) => $record->status === Invoice::STATUS_OVERDUE ? 'danger' : null),
                DocumentTable::money('total', 'Total'),
                DocumentTable::money('balance_due', 'Balance'),
                DocumentTable::status(Invoice::class),
                Tables\Columns\TextColumn::make('branch.name')->label('Branch')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                DocumentTable::statusFilter(Invoice::class),
                Tables\Filters\Filter::make('overdue')->label('Overdue only')->toggle()
                    ->query(fn (Builder $query) => $query->overdue()),
                DocumentTable::dateFilter('issue_date', 'Invoice date'),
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
                    Infolists\Components\TextEntry::make('number')->label('Invoice no.')->placeholder('Draft (numbered on issue)')->weight('bold'),
                    DocumentTable::statusEntry(Invoice::class),
                    Infolists\Components\TextEntry::make('customer.name')->label('Customer'),
                    Infolists\Components\TextEntry::make('customer_kra_pin')->label('Customer KRA PIN')
                        ->state(fn (Invoice $record) => $record->billToPin())->placeholder('Not provided'),
                    Infolists\Components\TextEntry::make('issue_date')->label('Invoice date')->date('d M Y'),
                    Infolists\Components\TextEntry::make('due_date')->label('Due date')->date('d M Y')->placeholder('From payment terms'),
                    Infolists\Components\TextEntry::make('location.name')->label('Stock location')->placeholder('-'),
                    Infolists\Components\TextEntry::make('reference')->label('Customer reference')->placeholder('-'),
                    Infolists\Components\TextEntry::make('order.number')->label('Sales order')->placeholder('-'),
                    Infolists\Components\TextEntry::make('prices_include_vat')->label('Prices')
                        ->formatStateUsing(fn ($state) => $state ? 'VAT inclusive' : 'VAT exclusive'),
                    Infolists\Components\TextEntry::make('issuer.name')->label('Issued by')->placeholder('-'),
                    Infolists\Components\TextEntry::make('void_reason')->label('Void reason')->visible(fn (Invoice $record) => $record->isVoid()),
                ])
                ->columns(4),
            Infolists\Components\Section::make('Lines')->schema([DocumentTable::linesEntry()]),
            Infolists\Components\Section::make('Totals')
                ->schema([
                    ...DocumentTable::totalsEntries(),
                    DocumentTable::moneyEntry('amount_paid', 'Paid'),
                    DocumentTable::moneyEntry('amount_credited', 'Credited'),
                    DocumentTable::moneyEntry('balance_due', 'Balance due')->weight('bold')->color('danger'),
                    DocumentTable::moneyEntry('cost_total', 'Cost of sales')->visible(fn () => auth()->user()?->can('finance.view')),
                ])
                ->columns(4),
            Infolists\Components\Section::make('Payments')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('activeAllocations')
                        ->hiddenLabel()
                        ->schema([
                            Infolists\Components\TextEntry::make('receipt.number')->label('Receipt'),
                            Infolists\Components\TextEntry::make('receipt.receipt_date')->label('Date')->date('d M Y'),
                            Infolists\Components\TextEntry::make('receipt.method')->label('Method')
                                ->formatStateUsing(fn ($state) => config("vecna.payment_methods.{$state}.label", $state)),
                            Infolists\Components\TextEntry::make('receipt.reference')->label('Reference')->placeholder('-'),
                            DocumentTable::moneyEntry('amount', 'Amount'),
                        ])
                        ->columns(5),
                ])
                ->visible(fn (Invoice $record) => $record->activeAllocations()->exists())
                ->collapsible(),
            Infolists\Components\Section::make('Credit notes')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('creditNotes')
                        ->hiddenLabel()
                        ->schema([
                            Infolists\Components\TextEntry::make('number'),
                            Infolists\Components\TextEntry::make('credit_date')->label('Date')->date('d M Y'),
                            Infolists\Components\TextEntry::make('reason')->formatStateUsing(fn ($state) => \Modules\Sales\Models\CreditNote::REASONS[$state] ?? $state),
                            DocumentTable::moneyEntry('total', 'Amount'),
                            DocumentTable::statusEntry(\Modules\Sales\Models\CreditNote::class),
                        ])
                        ->columns(5),
                ])
                ->visible(fn (Invoice $record) => $record->creditNotes()->exists())
                ->collapsible(),
            Infolists\Components\Section::make('KRA eTIMS')
                ->schema([
                    Infolists\Components\TextEntry::make('etims_cu_serial')->label('CU serial'),
                    Infolists\Components\TextEntry::make('etims_invoice_number')->label('CU invoice no.'),
                    Infolists\Components\TextEntry::make('etims_signed_at')->label('Signed')->dateTime('d M Y H:i'),
                    Infolists\Components\TextEntry::make('etims_qr_url')->label('Verification URL')->url(fn ($state) => $state, true),
                ])
                ->columns(4)
                ->visible(fn (Invoice $record) => filled($record->etims_cu_serial) || filled($record->etims_invoice_number)),
            Infolists\Components\Section::make('Notes')
                ->schema([
                    Infolists\Components\TextEntry::make('notes')->placeholder('-'),
                    Infolists\Components\TextEntry::make('terms')->placeholder('-'),
                ])
                ->columns(2)
                ->collapsible()
                ->collapsed(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer']);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'customer.name'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'view' => Pages\ViewInvoice::route('/{record}'),
            'edit' => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }
}
