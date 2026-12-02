<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Weekly opening interval in the resource's local time.
 *
 * @property int $id
 * @property int $resource_id
 * @property int $weekday ISO 8601, 1 = Monday
 * @property string $opens_at HH:MM:SS
 * @property string $closes_at HH:MM:SS
 */
#[Fillable(['weekday', 'opens_at', 'closes_at'])]
final class OpeningHour extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<Resource, $this> */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }
}
