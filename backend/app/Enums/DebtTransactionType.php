<?php

namespace App\Enums;

enum DebtTransactionType: string
{
    case Charge = 'charge';
    case Repayment = 'repayment';
    case Adjustment = 'adjustment';
    case WriteOff = 'write_off';
    case Reversal = 'reversal';
}
