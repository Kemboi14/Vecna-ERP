<x-filament-panels::page>
    <div class="space-y-6">
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <h2 class="text-lg font-semibold mb-4">Payroll Processing</h2>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">
                Process monthly payroll with automatic calculation of earnings, deductions, PAYE, NHIF, and NSSF.
            </p>
            
            <form wire:submit.prevent="processPayroll">
                {{ $this->form }}
                
                @if($this->getPayrollSummary())
                    <div class="mt-6 p-4 bg-blue-50 dark:bg-blue-900/20 rounded-lg">
                        <h3 class="font-semibold text-blue-900 dark:text-blue-100">Summary</h3>
                        <div class="mt-2 text-sm text-blue-800 dark:text-blue-200">
                            <p><strong>Period:</strong> {{ $this->getPayrollSummary()['period'] }}</p>
                            <p><strong>Employees:</strong> {{ $this->getPayrollSummary()['total_employees'] }}</p>
                        </div>
                    </div>
                @endif
                
                <div class="mt-6 flex items-center gap-4">
                    <x-filament::button 
                        type="submit" 
                        color="primary"
                        size="lg"
                        :disabled="$processing"
                    >
                        @if($processing)
                            <x-filament::loading-indicator class="h-5 w-5 mr-2" />
                            Processing...
                        @else
                            <x-heroicon-o-calculator class="h-5 w-5 mr-2" />
                            Process Payroll
                        @endif
                    </x-filament::button>
                </div>
            </form>
        </div>
        
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold mb-4">How Payroll is Calculated</h3>
            <div class="space-y-3 text-sm text-gray-600 dark:text-gray-400">
                <div class="flex items-start gap-3">
                    <x-heroicon-o-check-circle class="h-5 w-5 text-green-500 flex-shrink-0 mt-0.5" />
                    <div>
                        <strong>Earnings:</strong> All active salary components marked as "earnings" + overtime pay (1.5x for hours beyond 8/day)
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <x-heroicon-o-check-circle class="h-5 w-5 text-green-500 flex-shrink-0 mt-0.5" />
                    <div>
                        <strong>PAYE Tax:</strong> Kenya tax brackets (10%-35%) with KES 2,400 personal relief
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <x-heroicon-o-check-circle class="h-5 w-5 text-green-500 flex-shrink-0 mt-0.5" />
                    <div>
                        <strong>NHIF:</strong> Kenya NHIF rates (KES 150 - KES 1,700) based on gross salary
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <x-heroicon-o-check-circle class="h-5 w-5 text-green-500 flex-shrink-0 mt-0.5" />
                    <div>
                        <strong>NSSF:</strong> New 2023 rates with Tier 1 (6% up to KES 7,000) + Tier 2 (6% from KES 7,000-36,000)
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <x-heroicon-o-check-circle class="h-5 w-5 text-green-500 flex-shrink-0 mt-0.5" />
                    <div>
                        <strong>Attendance:</strong> Salary is prorated based on days worked vs total working days in the period
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
