<?php

namespace Modules\HR\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Filament\Resources\LeaveRequestResource\Pages;
use Modules\HR\Models\Employee;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\LeaveType;
use Modules\HR\Services\LeaveService;

class LeaveRequestResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = LeaveRequest::class;
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationGroup = 'HR & Payroll';
    protected static ?int $navigationSort = 15;
    protected static ?string $navigationLabel = 'Leave requests';

    protected static function module(): string
    {
        return 'hr';
    }

    /** Requests are immutable once submitted; use approve / reject / cancel. */
    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = LeaveRequest::query()->where('status', LeaveRequest::STATUS_PENDING)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function form(Form $form): Form
    {
        $preview = function (Forms\Get $get): string {
            $type = $get('leave_type_id') ? LeaveType::find($get('leave_type_id')) : null;
            $employee = $get('employee_id') ? Employee::find($get('employee_id')) : null;

            if (! $type || ! $get('start_date') || ! $get('end_date')) {
                return 'Choose the employee, leave type and dates.';
            }

            $service = app(LeaveService::class);
            $days = $service->countDays($type, $get('start_date'), $get('end_date'));
            $text = rtrim(rtrim(number_format($days, 2), '0'), '.') . ' ' . ($type->countsWorkingDays() ? 'working' : 'calendar') . ' day(s)';

            if ($employee) {
                $available = $service->available($employee, $type, \Illuminate\Support\Carbon::parse($get('end_date')));
                $text .= ' · ' . rtrim(rtrim(number_format($available, 2), '0'), '.') . ' available';
            }

            return $text;
        };

        return $form->schema([
            Forms\Components\Select::make('employee_id')->label('Employee')->required()->live()
                ->relationship('employee', 'last_name', fn (Builder $query) => $query->active())
                ->getOptionLabelFromRecordUsing(fn (Employee $record) => $record->label)
                ->searchable(['first_name', 'last_name', 'employee_number'])->preload(),
            Forms\Components\Select::make('leave_type_id')->label('Leave type')->required()->live()
                ->options(fn () => LeaveType::query()->active()->orderBy('name')->pluck('name', 'id')),
            Forms\Components\DatePicker::make('start_date')->required()->live()->native(false)->displayFormat('d M Y'),
            Forms\Components\DatePicker::make('end_date')->required()->live()->native(false)->displayFormat('d M Y')->afterOrEqual('start_date'),
            Forms\Components\Placeholder::make('days_preview')->label('Days')->content($preview)->columnSpanFull()
                ->helperText('Weekends and Kenyan public holidays are excluded for working-day leave types.'),
            Forms\Components\Textarea::make('reason')->rows(3)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('employee.full_name')->label('Employee')
                    ->searchable(['first_name', 'last_name', 'employee_number']),
                Tables\Columns\TextColumn::make('leaveType.name')->label('Type'),
                Tables\Columns\TextColumn::make('start_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('end_date')->date('d M Y'),
                Tables\Columns\TextColumn::make('days')->formatStateUsing(fn ($state) => rtrim(rtrim((string) $state, '0'), '.')),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => LeaveRequest::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        LeaveRequest::STATUS_PENDING => 'warning',
                        LeaveRequest::STATUS_APPROVED => 'success',
                        LeaveRequest::STATUS_REJECTED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('approver.name')->label('Decided by')->toggleable(),
                Tables\Columns\TextColumn::make('rejection_reason')->label('Note')->limit(40)->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label('Requested')->date('d M Y')->sortable()->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(LeaveRequest::STATUSES),
                Tables\Filters\SelectFilter::make('leave_type_id')->label('Type')->relationship('leaveType', 'name'),
                Tables\Filters\Filter::make('dates')
                    ->form([
                        Forms\Components\DatePicker::make('from')->native(false),
                        Forms\Components\DatePicker::make('until')->native(false),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('end_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('start_date', '<=', $d))),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (LeaveRequest $r) => $r->isPending() && auth()->user()?->can('hr.manage'))
                    ->requiresConfirmation()
                    ->action(fn (LeaveRequest $r) => static::attempt(fn () => app(LeaveService::class)->approve($r), 'Leave approved')),
                Tables\Actions\Action::make('reject')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (LeaveRequest $r) => $r->isPending() && auth()->user()?->can('hr.manage'))
                    ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(255)])
                    ->action(fn (LeaveRequest $r, array $data) => static::attempt(fn () => app(LeaveService::class)->reject($r, $data['reason']), 'Leave rejected')),
                Tables\Actions\Action::make('cancel')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (LeaveRequest $r) => in_array($r->status, [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED], true) && auth()->user()?->can('hr.manage'))
                    ->form([Forms\Components\TextInput::make('reason')->maxLength(255)])
                    ->requiresConfirmation()
                    ->action(fn (LeaveRequest $r, array $data) => static::attempt(fn () => app(LeaveService::class)->cancel($r, $data['reason'] ?? null), 'Leave cancelled; days returned to the balance')),
            ]);
    }

    protected static function attempt(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->success()->title($success)->send();
        } catch (HRException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeaveRequests::route('/'),
            'create' => Pages\CreateLeaveRequest::route('/create'),
        ];
    }
}
