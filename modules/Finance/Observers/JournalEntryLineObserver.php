<?php

namespace Modules\Finance\Observers;

use Modules\Finance\Models\JournalEntryLine;
use Modules\Finance\Services\VatCalculationService;

class JournalEntryLineObserver
{
    private VatCalculationService $vatService;

    public function __construct(VatCalculationService $vatService)
    {
        $this->vatService = $vatService;
    }

    public function created(JournalEntryLine $line): void
    {
        $this->processVatForLine($line);
    }

    public function updated(JournalEntryLine $line): void
    {
        // Only process VAT if relevant fields changed
        if ($line->wasChanged(['amount', 'vat_amount', 'vat_rate', 'tax_type'])) {
            $this->processVatForLine($line);
        }
    }

    public function deleted(JournalEntryLine $line): void
    {
        // Clean up VAT transactions when line is deleted
        \Modules\Finance\Models\VatTransaction::where('journal_entry_line_id', $line->id)->delete();
    }

    private function processVatForLine(JournalEntryLine $line): void
    {
        try {
            $this->vatService->updateVatTransactionsForJournalEntry($line);
        } catch (\Exception $e) {
            \Log::error('VAT processing failed for journal entry line ' . $line->id . ': ' . $e->getMessage());
        }
    }
}
