<?php

namespace App\Integrations\Payments;

use RuntimeException;

/** The gateway could not be reached or refused our request. */
class GatewayError extends RuntimeException {}
