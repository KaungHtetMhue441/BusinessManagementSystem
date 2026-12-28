<?php

namespace App\Enums;

enum PaymentPurpose: string
{
    case Order = 'order';
    case DebtRepayment = 'debt_repayment';
    case Purchase = 'purchase';
    case Refund = 'refund';
}
