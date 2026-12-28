<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['ktv_session_id', 'ktv_room_id', 'hourly_rate', 'started_at', 'ended_at', 'billed_minutes'])]
class KtvSessionRoom extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hourly_rate' => 'decimal:2',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'billed_minutes' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(KtvSession::class, 'ktv_session_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(KtvRoom::class, 'ktv_room_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
