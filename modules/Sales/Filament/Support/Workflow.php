<?php

namespace Modules\Sales\Filament\Support;

use Filament\Notifications\Notification;

/**
 * Runs a workflow step from the UI and turns domain errors into notifications (never a 500).
 */
final class Workflow
{
    /**
     * @template T
     * @param callable(): T $callback
     * @return T|null
     */
    public static function run(callable $callback, string $success, ?string $body = null): mixed
    {
        try {
            $result = $callback();
        } catch (\DomainException|\RuntimeException|\InvalidArgumentException $e) {
            Notification::make()
                ->danger()
                ->title('Could not complete this action')
                ->body($e->getMessage())
                ->persistent()
                ->send();

            return null;
        }

        Notification::make()->success()->title($success)->body($body)->send();

        return $result ?? true;
    }

    public static function canApprove(): bool
    {
        return (bool) auth()->user()?->can('finance.approve');
    }

    public static function canManage(): bool
    {
        return (bool) auth()->user()?->can('sales.manage');
    }
}
