<?php

namespace Modules\Inventory\Filament\Resources\ProductResource\Pages;

use Modules\Inventory\Filament\Resources\ProductResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;
}
