<?php

namespace App\Models;

use App\Enums\CompanionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'phone', 'hourly_rate', 'status'])]
class Companion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hourly_rate' => 'decimal:2',
            'status' => CompanionStatus::class,
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(KtvCompanionEntry::class);
    }
}
