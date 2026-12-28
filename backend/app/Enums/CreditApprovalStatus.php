<?php

namespace App\Enums;

enum CreditApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Used = 'used';
    case Expired = 'expired';
}
