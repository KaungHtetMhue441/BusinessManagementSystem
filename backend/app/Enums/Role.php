<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'SUPER_ADMIN';
    case Admin = 'ADMIN';
    case Manager = 'MANAGER';
    case Cashier = 'CASHIER';
    case Staff = 'STAFF';
    case Accountant = 'ACCOUNTANT';
}
