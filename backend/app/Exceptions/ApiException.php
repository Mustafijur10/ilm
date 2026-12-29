<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;

/** An expected refusal. The frontend translates `code`. */
class ApiException extends Exception implements ShouldntReport
{
    /** @param array<string, mixed> $extra */
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status = 422,
        public readonly array $extra = [],
    ) {
        parent::__construct($errorCode);
    }

    public function render(): JsonResponse
    {
        return response()->json(
            ['code' => $this->errorCode, 'message' => $this->errorCode, ...$this->extra],
            $this->status,
        );
    }
}
