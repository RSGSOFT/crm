<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A kind of request the AI recognises in a client chat ("Barcode scanners", "Program problem"),
 * with what must be known before work on it starts. Only instructions for the model: not linked to products.
 */
class TicketCategory extends Model
{
    public const int TEXT_LENGTH = 3000;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => TicketKind::class,
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(ConversationCase::class, 'category_id');
    }
}
