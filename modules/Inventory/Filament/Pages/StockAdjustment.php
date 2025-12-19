<?php

namespace Modules\Inventory\Filament\Pages;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Models\Stock;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Location;

class StockAdjustment extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrows-up-down';

    protected static ?string $navigationLabel = 'Stock Adjustment';

    protected static ?string $navigationGroup = 'Inventory';

    protected static string $view = 'inventory::filament.pages.stock-adjustment';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Adjustment Details')
                    ->schema([
                        Forms\Components\Select::make('product_id')
                            ->label('Product')
                            ->options(Product::pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(fn ($state, callable $set) => $set('current_quantity', Stock::where('product_id', $state)->sum('quantity'))),
                        Forms\Components\Placeholder::make('current_quantity')
                            ->label('Current Total Quantity')
                            ->content(fn ($get) => $get('current_quantity') ?? 0),
                        Forms\Components\Select::make('location_id')
                            ->label('Location')
                            ->options(Location::pluck('name', 'id'))
                            ->required(),
                        Forms\Components\Radio::make('adjustment_type')
                            ->label('Adjustment Type')
                            ->options([
                                'increase' => 'Increase',
                                'decrease' => 'Decrease',
                            ])
                            ->required()
                            ->default('increase')
                            ->reactive(),
                        Forms\Components\TextInput::make('quantity')
                            ->label('Quantity')
                            ->numeric()
                            ->required()
                            ->minValue(1),
                        Forms\Components\Textarea::make('reason')
                            ->label('Reason')
                            ->rows(3)
                            ->required(),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function create(): void
    {
        $data = $this->form->getState();

        $stock = Stock::where('product_id', $data['product_id'])
            ->where('location_id', $data['location_id'])
            ->first();

        if (! $stock) {
            $stock = Stock::create([
                'product_id' => $data['product_id'],
                'location_id' => $data['location_id'],
                'quantity' => 0,
                'cost_price' => Product::find($data['product_id'])->purchase_price,
            ]);
        }

        $oldQty = $stock->quantity;
        $newQty = $data['adjustment_type'] === 'increase'
            ? $oldQty + $data['quantity']
            : $oldQty - $data['quantity'];

        if ($newQty < 0) {
            $this->addError('quantity', 'Cannot decrease below zero.');
            return;
        }

        $stock->update(['quantity' => $newQty]);

        StockMovement::create([
            'product_id' => $data['product_id'],
            'location_id' => $data['location_id'],
            'type' => $data['adjustment_type'] === 'increase' ? 'adjustment_in' : 'adjustment_out',
            'quantity' => $data['quantity'],
            'reference' => 'Manual Adjustment',
            'notes' => $data['reason'],
        ]);

        $this->form->fill();
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('adjust')
                ->label('Adjust Stock')
                ->action('create')
                ->icon('heroicon-o-check'),
        ];
    }
}
