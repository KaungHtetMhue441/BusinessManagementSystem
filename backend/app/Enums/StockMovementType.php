<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Opening = 'opening';
    case PurchaseReceipt = 'purchase_receipt';
    case PurchaseReturn = 'purchase_return';
    case Sale = 'sale';
    case SaleReturn = 'sale_return';
    case ManualUsage = 'manual_usage';
    case Adjustment = 'adjustment';
}
