<?php

namespace App\Enums;

enum LineType: string
{
    case Product = 'product';
    case RoomCharge = 'room_charge';
    case Companion = 'companion';
    case Fee = 'fee';
    case Deduction = 'deduction';
}
