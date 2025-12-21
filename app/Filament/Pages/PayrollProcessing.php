<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Modules\HR\Models\Employee;
use Modules\HR\Models\PayrollRecord;
use Modules\HR\Services\EnhancedPayrollService;
use Illuminate\Support\Facades\DB;

class PayrollProcessing extends Page implements HasForms
{
    use InteractsWithForms;
    
    protected static ?string $navigationIcon = 'heroicon-o-calculator';
    
    protected static ?string $navigationLabel = 'Process Payroll';
    
    protected static ?string $navigationGroup = 'HR Management';
    
    protected static ?int $navigationSort = 4;

    protected static string $view = 'filament.pages.payroll-processing';
    
    public $period_start;
    public $period_end;
    public $selectedEmployees = [];
    public $processing = false;
    
    public function mount(): void
    {
        // Default to current month
        $this->period_start = now()->startOfMonth()->format('Y-m-d');
        $this->period_end = now()->endOfMonth()->format('Y-m-d');
        
        $this->form->fill([
            'period_start' => $this->period_start,
            'period_end' => $this->period_end,
        ]);
    }
    
    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Payroll Period')
                ->schema([
                    Forms\Components\DatePicker::make('period_start')
                        ->label('Period Start Date')
                        ->required()
                        ->default(now()->startOfMonth()),
                    
                    Forms\Components\DatePicker::make('period_end')
                        ->label('Period End Date')
                        ->required()
                        ->after('period_start')
                        ->default(now()->endOfMonth()),
                ])
                ->columns(2),
            
            Forms\Components\Section::make('Select Employees')
                ->schema([
                    Forms\Components\Select::make('selectedEmployees')
                        ->label('Employees')
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->options(fn () => Employee::where('is_active', true)
                            ->limit(100)
                            ->get()
                            ->mapWithKeys(fn ($employee) => [
                                $employee->id => $employee->first_name . ' ' . $employee->last_name . ' (' . $employee->employee_number . ')'
                            ])
                        )
                        ->helperText('Leave empty to process all active employees'),
                ])
                ->description('Select employees to process payroll for. Leave empty to process all active employees.'),
        ]);
    }
    
    public function processPayroll()
    {
        $this->validate([
            'period_start' => 'required|date',
            'period_end' => 'required|date|after:period_start',
        ]);
        
        try {
            $this->processing = true;
            
            $service = new EnhancedPayrollService();
            $results = $service->processPayrollPeriod(
                $this->period_start,
                $this->period_end,
                $this->selectedEmployees ?: null
            );
            
            $successCount = count($results['success']);
            $failCount = count($results['failed']);
            
            if ($successCount > 0) {
                Notification::make()
                    ->success()
                    ->title('Payroll Processed Successfully')
                    ->body("Processed payroll for {$successCount} employee(s)." . 
                           ($failCount > 0 ? " {$failCount} failed." : ''))
                    ->send();
            }
            
            if ($failCount > 0) {
                $errors = collect($results['failed'])->map(function ($item) {
                    return $item['employee']->first_name . ' ' . $item['employee']->last_name . ': ' . $item['error'];
                })->join("\n");
                
                Notification::make()
                    ->warning()
                    ->title('Some Payroll Processing Failed')
                    ->body($errors)
                    ->send();
            }
            
            // Redirect to payroll records list
            return redirect()->route('filament.app.resources.payroll-records.index');
            
        } catch (\Exception $e) {
            Notification::make()
                ->danger()
                ->title('Payroll Processing Failed')
                ->body($e->getMessage())
                ->send();
        } finally {
            $this->processing = false;
        }
    }
    
    public function getPayrollSummary()
    {
        if (!$this->period_start || !$this->period_end) {
            return [];
        }
        
        $query = Employee::where('is_active', true);
        
        if (!empty($this->selectedEmployees)) {
            $query->whereIn('id', $this->selectedEmployees);
        }
        
        $employees = $query->get();
        
        return [
            'total_employees' => $employees->count(),
            'period' => \Carbon\Carbon::parse($this->period_start)->format('M d, Y') . ' - ' . 
                       \Carbon\Carbon::parse($this->period_end)->format('M d, Y'),
        ];
    }
}
