<?php

use App\Domain\Accounts\Support\PhoneNumber;

it('accepts the ways people write a number', function (string $typed, string $expected): void {
    expect(PhoneNumber::normalize($typed))->toBe($expected);
})->with([
    ['01712345678', '+8801712345678'],
    ['017 1234-5678', '+8801712345678'],
    ['8801712345678', '+8801712345678'],
    ['+880 1712 345678', '+8801712345678'],
    ['008801712345678', '+8801712345678'],
    ['০১৭১২৩৪৫৬৭৮', '+8801712345678'],
    ['+44 7911 123456', '+447911123456'],
]);

it('refuses numbers that cannot work', function (?string $typed): void {
    expect(PhoneNumber::normalize($typed))->toBeNull();
})->with([null, '', '0171234567', '01212345678', '+8801212345678', '7911123456', 'name@example.com', '+0123456789']);

it('hides the middle of a number', function (): void {
    expect(PhoneNumber::mask('+8801712345421'))->toBe('+880 17•• ••• 421');
});
