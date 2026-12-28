<?php

namespace App\Enums;

enum ProductType: string
{
    case Goods = 'goods';
    case RawMaterial = 'raw_material';
    case MenuItem = 'menu_item';
}
