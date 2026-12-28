<?php

namespace App\Enums;

enum OrderType: string
{
    case DineIn = 'dine_in';
    case Takeaway = 'takeaway';
    case KtvSession = 'ktv_session';
    case Retail = 'retail';
}
