<?php

namespace App\Integrations\Sms;

interface SmsSender
{
    /** @param string $phone International format, e.g. +8801712345678 */
    public function send(string $phone, string $message): void;
}
