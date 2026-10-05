<?php

namespace Modules\POS\Filament\Pages;

use Filament\Pages\Page;
use Modules\Core\Filament\Concerns\ChecksPageAccess;

/**
 * The till screen. Hosts the pos-terminal Livewire component.
 */
class Pos extends Page
{
    use ChecksPageAccess;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $navigationGroup = 'Point of Sale';

    protected static ?string $navigationLabel = 'POS Terminal';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'pos-terminal';

    protected static ?string $title = 'POS Terminal';

    protected static string $view = 'pos::filament.pages.pos';

    protected ?string $maxContentWidth = 'full';

    protected static function requiredPermission(): string
    {
        return 'pos.manage';
    }
}
