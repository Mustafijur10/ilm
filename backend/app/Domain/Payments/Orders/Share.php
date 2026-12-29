<?php

namespace App\Domain\Payments\Orders;

use App\Domain\Payments\Account;

final readonly class Share
{
    /** @param int|null $userId Whose money it is, when ILM only holds it. */
    public function __construct(public Account $account, public int $amountMinor, public ?int $userId = null) {}
}
