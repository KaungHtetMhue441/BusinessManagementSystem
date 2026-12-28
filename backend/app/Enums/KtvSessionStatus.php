<?php

namespace App\Enums;

enum KtvSessionStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
}
