<?php

namespace App\Integrations\Payments;

use App\Domain\Payments\Enums\PaymentMethod;

/** Finds the gateway that handles a method. */
class Gateways
{
    public function for(PaymentMethod $method): PaymentGateway
    {
        if (config('ilm.payments.driver') === 'test') {
            if (app()->isProduction()) {
                throw new GatewayError('Test payments cannot be used on the live website.');
            }

            return app(TestGateway::class);
        }

        return app(match ($method) {
            PaymentMethod::Bkash => BkashGateway::class,
            PaymentMethod::Nagad => NagadGateway::class,
            PaymentMethod::Card => SslCommerzGateway::class,
            default => throw new GatewayError("{$method->value} is not an online method."),
        });
    }

    /** Methods whose keys are filled in. The others are not offered to payers. */
    public function isReady(PaymentMethod $method): bool
    {
        if (! $method->isOnline()) {
            return true;
        }

        if (config('ilm.payments.driver') === 'test') {
            return ! app()->isProduction();
        }

        $keys = config('services.'.($method === PaymentMethod::Card ? 'sslcommerz' : $method->value));

        return ! in_array(null, $keys, true) && ! in_array('', $keys, true);
    }
}
