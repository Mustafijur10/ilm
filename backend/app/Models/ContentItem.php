<?php

namespace App\Models;

use App\Domain\Content\Bilingual;
use App\Domain\Content\SafeImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A question with its answer, a team member, or a milestone. */
#[Fillable(['kind', 'group', 'content', 'image', 'sort', 'is_visible'])]
class ContentItem extends Model
{
    /** The texts of each kind, with their longest length. */
    public const array FIELDS = [
        'faq' => ['question' => 200, 'answer' => 2000],
        'team' => ['name' => 80, 'role' => 120],
        'milestone' => ['date' => 40, 'title' => 80, 'text' => 300],
    ];

    /** Where a question is shown, and whether a milestone is behind us. */
    public const array GROUPS = [
        'faq' => ['fees', 'guardians', 'tutors', 'families'],
        'team' => [],
        'milestone' => ['done', 'planned'],
    ];

    /** @return array<string, mixed> */
    public function read(): array
    {
        return [
            'id' => $this->id,
            'group' => $this->group,
            'image_url' => SafeImage::url($this->image),
            ...array_map(Bilingual::say(...), $this->content),
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['content' => 'array', 'is_visible' => 'boolean'];
    }
}
