<?php

namespace App\Models;

use App\Enums\KtvSessionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['order_id', 'status', 'started_at', 'ended_at'])]
class KtvSession extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => KtvSessionStatus::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(KtvSessionRoom::class);
    }

    public function companionEntries(): HasMany
    {
        return $this->hasMany(KtvCompanionEntry::class);
    }
}
