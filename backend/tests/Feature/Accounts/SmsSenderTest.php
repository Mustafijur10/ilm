<?php

use App\Integrations\Sms\SmsSender;

it('writes SMS to a file during development', function (): void {
    $file = storage_path('logs/sms-test.log');
    @unlink($file);

    app(SmsSender::class)->send('+8801712345678', 'হ্যালো');

    expect(json_decode(file_get_contents($file), true))->toMatchArray(['to' => '+8801712345678', 'message' => 'হ্যালো']);
    unlink($file);
});

it('refuses the fake sender on the live server', function (): void {
    app()->detectEnvironment(fn () => 'production');

    app(SmsSender::class);
})->throws(RuntimeException::class);
