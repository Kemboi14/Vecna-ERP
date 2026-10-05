<?php

namespace Modules\Sales\Filament\Resources\CreditNoteResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Sales\Filament\Resources\CreditNoteResource;

class ListCreditNotes extends ListRecords
{
    protected static string $resource = CreditNoteResource::class;

    public function getSubheading(): ?string
    {
        return 'To raise a credit note, open the invoice and click "Credit note".';
    }
}
