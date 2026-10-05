<x-filament-panels::page>
    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">{{ $report['title'] }}</x-slot>
        <x-slot name="description">{{ $report['subtitle'] ?? '' }}</x-slot>

        <div style="overflow-x: auto">
            @include('finance::partials.report-table', ['report' => $report])
        </div>
    </x-filament::section>
</x-filament-panels::page>
