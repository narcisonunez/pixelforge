<?php

namespace App\Models;

use App\Billing\TransactionType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $generation_id
 * @property TransactionType $type
 * @property int $amount_nanos
 * @property int $balance_after_nanos
 * @property CarbonImmutable $created_at
 * @property-read Generation|null $generation
 */
#[Guarded(['id'])]
class CreditTransaction extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
