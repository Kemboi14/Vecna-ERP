<?php

namespace Modules\Core\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Modules\Core\Filament\Concerns\ChecksPageAccess;
use Modules\Core\Services\Settings;

/**
 * Company profile and document defaults. Accounting and M-Pesa settings live on the
 * Accounting settings page (Finance module).
 */
class CompanySettings extends Page implements Forms\Contracts\HasForms
{
    use ChecksPageAccess, Forms\Concerns\InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Company profile';

    protected static string $view = 'core::filament.pages.settings-form';

    /** @var array<string, mixed> */
    public ?array $data = [];

    protected const KEYS = [
        'company.name', 'company.legal_name', 'company.kra_pin', 'company.vat_registered', 'company.email',
        'company.phone', 'company.address', 'company.city', 'company.country', 'company.website', 'company.logo_path',
        'company.bank_name', 'company.bank_branch', 'company.bank_account_name', 'company.bank_account_number', 'sales.quotation_validity_days',
        'sales.invoice_terms_days', 'sales.invoice_footer', 'sales.payment_instructions',
        'pos.receipt_footer', 'pos.allow_negative_stock', 'inventory.allow_negative_stock', 'payroll.pay_day',
    ];

    protected static function requiredPermission(): string
    {
        return 'settings.manage';
    }

    public function mount(): void
    {
        $settings = app(Settings::class);
        $state = [];

        foreach (self::KEYS as $key) {
            data_set($state, $key, $settings->get($key));
        }

        $this->form->fill($state);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Business details')
                ->description('Printed on invoices, receipts, payslips and statutory reports.')
                ->schema([
                    Forms\Components\TextInput::make('company.name')->label('Trading name')->required()->maxLength(150),
                    Forms\Components\TextInput::make('company.legal_name')->label('Registered name')->maxLength(150),
                    Forms\Components\TextInput::make('company.kra_pin')->label('KRA PIN')->maxLength(11)
                        ->rules(['nullable', 'regex:/^[AP][0-9]{9}[A-Z]$/i'])
                        ->validationMessages(['regex' => 'A KRA PIN looks like P051234567X.']),
                    Forms\Components\Toggle::make('company.vat_registered')->label('Registered for VAT')->inline(false)
                        ->helperText('When off, invoices are not titled "Tax invoice" and no VAT is charged by default.'),
                    Forms\Components\TextInput::make('company.email')->email()->maxLength(150),
                    Forms\Components\TextInput::make('company.phone')->tel()->maxLength(30),
                    Forms\Components\TextInput::make('company.address')->label('Physical / postal address')->maxLength(255)->columnSpan(2),
                    Forms\Components\TextInput::make('company.city')->maxLength(100),
                    Forms\Components\TextInput::make('company.country')->maxLength(100),
                    Forms\Components\TextInput::make('company.website')->url()->maxLength(150),
                    Forms\Components\FileUpload::make('company.logo_path')->label('Logo')
                        ->image()->disk('public')->directory('branding')->maxSize(1024)
                        ->imageResizeMode('contain')->imageResizeTargetWidth('600'),
                ])->columns(3),
            Forms\Components\Section::make('Bank details (printed on invoices)')->schema([
                Forms\Components\TextInput::make('company.bank_name')->maxLength(100),
                Forms\Components\TextInput::make('company.bank_branch')->maxLength(100),
                Forms\Components\TextInput::make('company.bank_account_name')->maxLength(150),
                Forms\Components\TextInput::make('company.bank_account_number')->maxLength(50),
            ])->columns(4)->collapsible(),
            Forms\Components\Section::make('Sales documents')->schema([
                Forms\Components\TextInput::make('sales.quotation_validity_days')->label('Quotations valid for (days)')
                    ->numeric()->minValue(1)->maxValue(365)->required(),
                Forms\Components\TextInput::make('sales.invoice_terms_days')->label('Default payment terms (days)')
                    ->numeric()->minValue(0)->maxValue(365)->required(),
                Forms\Components\Textarea::make('sales.payment_instructions')->label('Payment instructions')
                    ->rows(3)->helperText('e.g. "M-Pesa Paybill 123456, account = invoice number. Bank: KCB A/C 1234…"'),
                Forms\Components\Textarea::make('sales.invoice_footer')->label('Invoice footer')->rows(2),
            ])->columns(3),
            Forms\Components\Section::make('Point of sale & stock')->schema([
                Forms\Components\Textarea::make('pos.receipt_footer')->label('Receipt footer')->rows(2),
                Forms\Components\Toggle::make('pos.allow_negative_stock')->label('Allow POS sales without stock')->inline(false)
                    ->helperText('Not recommended: costs and stock values become unreliable.'),
                Forms\Components\Toggle::make('inventory.allow_negative_stock')->label('Allow other documents to go below zero')->inline(false),
            ])->columns(3),
            Forms\Components\Section::make('Payroll')->schema([
                Forms\Components\TextInput::make('payroll.pay_day')->label('Usual pay day of month')->numeric()->minValue(1)->maxValue(31),
            ])->columns(3)->collapsible(),
        ]);
    }

    protected function getFormActions(): array
    {
        return [Action::make('save')->label('Save changes')->submit('save')];
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $values = [];

        foreach (self::KEYS as $key) {
            $value = data_get($state, $key);
            $values[$key] = $key === 'company.kra_pin' && $value ? strtoupper($value) : $value;
        }

        app(Settings::class)->setMany($values);

        Notification::make()->success()->title('Company profile saved')->send();
    }
}
