<?php

namespace App\Integrations\Payments;

final readonly class StartedPayment
{
    public function __construct(public string $url, public ?string $session = null) {}
}
