<?php

namespace App\Models;

use App\Domain\Content\Bilingual;
use App\Domain\Content\SafeImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @phpstan-type Texts array{en: string|null, bn: string|null}
 * @phpstan-type Content array{
 *     title: Texts, intro: Texts, meta_title: Texts, meta_description: Texts, share_image: string|null,
 *     sections: list<array{block: string|null, visible: bool, title: Texts, text: Texts}>
 * }
 */
#[Fillable(['slug', 'kind', 'live', 'draft', 'in_footer', 'published_at', 'updated_by'])]
class Page extends Model
{
    /** Its design is part of the website; staff change texts, order and what is shown. */
    public const string BUILT_IN = 'built_in';

    /** Only text. */
    public const string POLICY = 'policy';

    /** Made by staff. */
    public const string CUSTOM = 'custom';

    /** The designed parts of each built-in page. */
    public const array BLOCKS = [
        'home' => ['carousel', 'numbers', 'categories', 'steps', 'compare', 'areas', 'academy', 'join'],
        'about' => ['numbers', 'story', 'mission', 'values', 'levels', 'journey', 'team', 'partner'],
        'pricing' => ['promises', 'faq', 'start'],
    ];

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return list<string> */
    public function blocks(): array
    {
        return self::BLOCKS[$this->slug] ?? [];
    }

    /**
     * What a visitor reads, in the language of the request.
     *
     * @param  Content  $content
     * @return array<string, mixed>
     */
    public function read(array $content): array
    {
        return [
            'slug' => $this->slug,
            'kind' => $this->kind,
            'title' => Bilingual::say($content['title']),
            'intro' => Bilingual::say($content['intro']),
            'meta_title' => Bilingual::say($content['meta_title']),
            'meta_description' => Bilingual::say($content['meta_description']),
            'share_image' => SafeImage::url($content['share_image']),
            'sections' => collect($content['sections'])->where('visible', true)->values()->map(fn (array $section): array => [
                'block' => $section['block'],
                'title' => Bilingual::say($section['title']),
                'text' => Bilingual::say($section['text']),
            ]),
            'published_at' => $this->published_at,
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['live' => 'array', 'draft' => 'array', 'in_footer' => 'boolean', 'published_at' => 'datetime'];
    }
}
