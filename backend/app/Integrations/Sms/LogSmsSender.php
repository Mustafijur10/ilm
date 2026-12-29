<?php

namespace App\Integrations\Sms;

/** Stands in for a real SMS company during development and tests. */
final readonly class LogSmsSender implements SmsSender
{
    public function __construct(private string $file) {}

    public function send(string $phone, string $message): void
    {
        $line = json_encode(
            ['at' => now()->toIso8601String(), 'to' => $phone, 'message' => $message],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        file_put_contents($this->file, $line.PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
