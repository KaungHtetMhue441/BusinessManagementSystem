<?php

namespace App\Enums;

enum PriceType: string
{
    case Purchase = 'purchase';
    case Selling = 'selling';
}
