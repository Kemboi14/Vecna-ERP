<?php

namespace Modules\Inventory\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Header action shared by stock document pages: runs a workflow callback and reports
 * domain errors (insufficient stock, closed period) as notifications instead of errors.
 */
trait PostsStockDocuments
{
    protected function workflowAction(string $name, string $label, string $heading, string $description, callable $handler, callable $visible): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading($heading)
            ->modalDescription($description)
            ->visible($visible)
            ->action(function () use ($handler, $label) {
                try {
                    $handler($this->getRecord());
                } catch (\Throwable $e) {
                    if (! $e instanceof \RuntimeException && ! $e instanceof \InvalidArgumentException) {
                        throw $e;
                    }

                    Notification::make()->danger()->title("{$label} failed")->body($e->getMessage())->persistent()->send();

                    return;
                }

                Notification::make()->success()->title("{$label} completed")->send();
                $this->redirect(static::getResource()::getUrl('view', ['record' => $this->getRecord()]));
            });
    }
}
