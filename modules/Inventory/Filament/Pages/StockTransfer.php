<?php

namespace Modules\Inventory\Filament\Pages;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Filament\Actions\Action;
use Modules\Inventory\Models\Stock;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Location;

class StockTransfer extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrow-right';

    protected static ?string $navigationLabel = 'Stock Transfer';

    protected static ?string $navigationGroup = 'Inventory';

    protected static string $view = 'inventory::filament.pages.stock-transfer';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Transfer Details')
                    ->schema([
                        Forms\Components\Select::make('product_id')
                            ->label('Product')
                            ->options(Product::pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set) {
                                $stock = Stock::where('product_id', $state)
                                    ->where('location_id', $get('from_location_id'))
                                    ->first();
                                $set('available_quantity', $stock?->quantity ?? 0);
                            }),
                        Forms\Components\Select::make('from_location_id')
                            ->label('From Location')
                            ->options(Location::pluck('name', 'id'))
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set) {
                                $productId = $get('product_id');
                                $stock = Stock::where('product_id', $productId)
                                    ->where('location_id', $state)
                                    ->first();
                                $set('available_quantity', $stock?->quantity ?? 0);
                            }),
                        Forms\Components\Placeholder::make('available_quantity')
                            ->label('Available Quantity')
                            ->content(fn ($get) => $get('available_quantity') ?? 0),
                        Forms\Components\Select::make('to_location_id')
                            ->label('To Location')
                            ->options(Location::pluck('name', 'id'))
                            ->required()
                            ->different('from_location_id'),
                        Forms\Components\TextInput::make('quantity')
                            ->label('Quantity to Transfer')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->maxValue(fn ($get) => $get('available_quantity') ?? 1),
                        Forms\Components\Textarea::make('notes')
                            ->label('Notes')
                            ->rows(2),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function transfer(): void
    {
        $data = $this->form->getState();

        $fromStock = Stock::where('product_id', $data['product_id'])
            ->where('location_id', $data['from_location_id'])
            ->firstOrFail();

        $toStock = Stock::where('product_id', $data['product_id'])
            ->where('location_id', $data['to_location_id'])
            ->first();

        if (! $toStock) {
            $toStock = Stock::create([
                'product_id' => $data['product_id'],
                'location_id' => $data['to_location_id'],
                'quantity' => 0,
                'cost_price' => $fromStock->cost_price,
            ]);
        }

        $qty = $data['quantity'];

        $fromStock->decrement('quantity', $qty);
        $toStock->increment('quantity', $qty);

        StockMovement::create([
            'product_id' => $data['product_id'],
            'location_id' => $data['from_location_id'],
            'type' => 'transfer_out',
            'quantity' => $qty,
            'reference' => 'Transfer to ' . Location::find($data['to_location_id'])->name,
            'notes' => $data['notes'] ?? null,
        ]);

        StockMovement::create([
            'product_id' => $data['product_id'],
            'location_id' => $data['to_location_id'],
            'type' => 'transfer_in',
            'quantity' => $qty,
            'reference' => 'Transfer from ' . Location::find($data['from_location_id'])->name,
            'notes' => $data['notes'] ?? null,
        ]);

        $this->form->fill();
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('transfer')
                ->label('Transfer Stock')
                ->action('transfer')
                ->icon('heroicon-o-arrow-right'),
        ];
    }
}
