<?php

namespace App\Filament\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * For admin pages where records are never created, edited or deleted through Filament's own forms.
 * Changes happen only through the page's actions (approve, refund, record payout...), which call the
 * services, so every rule and the audit trail stay in one place.
 */
trait ReadOnlyResource
{
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
