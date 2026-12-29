<?php

namespace App\Domain\Tutors;

use App\Models\TutorProfile;

/** How well a tutor fits a request, out of 100. */
final class MatchScore
{
    private const array WEIGHTS = [
        'subject' => 25,
        'location' => 20,
        'time' => 15,
        'budget' => 15,
        'qualification' => 10,
        'experience' => 10,
        'reviews' => 5,
    ];

    /** What someone can ask for. The other factors only say how strong a tutor is. */
    private const array WISHES = ['subject', 'location', 'time', 'budget'];

    /**
     * Factors that were not asked for, or are not known yet, are left out, so
     * they neither help nor harm. Without any wish there is nothing to match.
     *
     * @param  array<string, float|null>  $factors  From 0 to 1.
     */
    public static function percent(array $factors): ?int
    {
        $known = array_filter(array_intersect_key($factors, self::WEIGHTS), fn (?float $value): bool => $value !== null);

        if (array_intersect_key($known, array_flip(self::WISHES)) === []) {
            return null;
        }

        $earned = $possible = 0;

        foreach ($known as $name => $value) {
            $earned += self::WEIGHTS[$name] * min(1, max(0, $value));
            $possible += self::WEIGHTS[$name];
        }

        return (int) round(100 * $earned / $possible);
    }

    /** @return array{qualification: float, experience: float, reviews: float|null} What does not depend on the request. */
    public static function strength(TutorProfile $tutor): array
    {
        return [
            'qualification' => ($tutor->level - 1) / 4,
            'experience' => min(1, ($tutor->experience_years ?? 0) / 5),
            'reviews' => $tutor->rating === null ? null : $tutor->rating / 5,
        ];
    }

    /**
     * The points staff see for each factor; null when it is not known.
     *
     * @param  array<string, float|null>  $factors
     * @return array<string, array{points: int|null, of: int}>
     */
    public static function points(array $factors): array
    {
        return array_map(fn (string $name): array => [
            'points' => isset($factors[$name]) ? (int) round(self::WEIGHTS[$name] * $factors[$name]) : null,
            'of' => self::WEIGHTS[$name],
        ], array_combine(array_keys(self::WEIGHTS), array_keys(self::WEIGHTS)));
    }
}
