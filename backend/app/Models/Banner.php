<?php

namespace App\Models;

use App\Domain\Content\Bilingual;
use App\Domain\Content\SafeImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'placement', 'audience', 'is_live', 'content', 'primary_link', 'secondary_link', 'primary_style', 'form', 'overlay',
    'image', 'image_mobile', 'starts_on', 'ends_on', 'sort',
])]
class Banner extends Model
{
    public const array PLACEMENTS = ['home', 'tutors', 'academy', 'bar'];

    public const array AUDIENCES = ['everyone', 'guardian', 'tutor', 'family'];

    /** What can stand beside the text. */
    public const array FORMS = ['search', 'tutor', 'trial'];

    /** The texts, with their longest length. */
    public const array FIELDS = ['badge' => 80, 'title' => 80, 'highlight' => 80, 'text' => 300, 'primary_label' => 40, 'secondary_label' => 40];

    /** @param Builder<self> $query */
    public function scopeShown(Builder $query): void
    {
        $today = now('Asia/Dhaka')->toDateString();
        $query->where('is_live', true)
            ->where(fn (Builder $start) => $start->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn (Builder $end) => $end->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->orderBy('sort')->orderBy('id');
    }

    /** What staff see: a live banner can still wait for its day, or be over. */
    public function state(): string
    {
        $today = now('Asia/Dhaka')->toDateString();

        return match (true) {
            ! $this->is_live => 'draft',
            $this->starts_on !== null && $this->starts_on->toDateString() > $today => 'scheduled',
            $this->ends_on !== null && $this->ends_on->toDateString() < $today => 'over',
            default => 'live',
        };
    }

    /** @return array<string, mixed> */
    public function read(): array
    {
        return [
            ...$this->only(['id', 'audience', 'primary_link', 'secondary_link', 'primary_style', 'form', 'overlay']),
            ...array_map(Bilingual::say(...), $this->content),
            'image_url' => SafeImage::url($this->image),
            'image_mobile_url' => SafeImage::url($this->image_mobile),
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'content' => 'array', 'is_live' => 'boolean',
            'starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d',
        ];
    }
}
