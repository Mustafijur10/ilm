<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['class_test_id', 'enrolment_id', 'started_at', 'ends_at', 'submitted_at', 'answers', 'score'])]
class TestAttempt extends Model
{
    /** @return BelongsTo<ClassTest, $this> */
    public function test(): BelongsTo
    {
        return $this->belongsTo(ClassTest::class, 'class_test_id');
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ends_at' => 'datetime', 'submitted_at' => 'datetime', 'answers' => 'array'];
    }
}
