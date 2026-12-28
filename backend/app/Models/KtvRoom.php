<?php

namespace App\Models;

use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'hourly_rate', 'status'])]
class KtvRoom extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hourly_rate' => 'decimal:2',
            'status' => RoomStatus::class,
        ];
    }

    public function sessionRooms(): HasMany
    {
        return $this->hasMany(KtvSessionRoom::class);
    }
}
