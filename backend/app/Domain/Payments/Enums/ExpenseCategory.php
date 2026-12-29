<?php

namespace App\Domain\Payments\Enums;

use App\Domain\Payments\Account;

enum ExpenseCategory: string
{
    case Salaries = 'salaries';
    case Coordinators = 'coordinators';
    case Marketing = 'marketing';
    case Software = 'software';
    case Office = 'office';
    case Other = 'other';

    public function account(): Account
    {
        return Account::from("cost_{$this->value}");
    }
}
