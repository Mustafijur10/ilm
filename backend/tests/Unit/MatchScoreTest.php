<?php

use App\Domain\Tutors\MatchScore;

it('scores only what was asked for', function (array $factors, ?int $percent): void {
    expect(MatchScore::percent($factors))->toBe($percent);
})->with([
    'everything fits' => [['subject' => 1, 'location' => 1, 'time' => 1, 'budget' => 1, 'qualification' => 1, 'experience' => 1, 'reviews' => 1], 100],
    'nothing fits' => [['subject' => 0, 'location' => 0], 0],
    'the weights of the plan' => [['subject' => 1, 'location' => 0, 'time' => 0, 'budget' => 0, 'qualification' => 0, 'experience' => 0, 'reviews' => 0], 25],
    'unknown factors are left out' => [['subject' => 1, 'location' => 0.5, 'reviews' => null], 78],
    'more than enough counts as enough' => [['subject' => 1, 'experience' => 4], 100],
    'no wish, no match' => [['qualification' => 1, 'experience' => 1], null],
]);
