<?php

namespace Modules\POS\Filament\Pages;

use Filament\Pages\Page;

class Pos extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static string $view = 'pos::filament.pages.pos';

    protected static ?string $title = 'Point of Sale';
}
