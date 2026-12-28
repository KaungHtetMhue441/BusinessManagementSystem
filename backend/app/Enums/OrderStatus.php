<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case Voided = 'voided';
    case Cancelled = 'cancelled';
}
