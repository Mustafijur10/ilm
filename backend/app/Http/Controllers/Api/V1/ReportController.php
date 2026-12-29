<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Support\AnyPhone;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Content\SafeImage;
use App\Domain\Safety\Enums\ReportType;
use App\Domain\Safety\Reports;
use App\Domain\Tutors\TutorSearch;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/** Anyone may report a problem, with or without an account. */
class ReportController extends Controller
{
    public function __construct(private readonly Reports $reports) {}

    /** The people this person can point at, and the reports sent before. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'people' => $this->reports->peopleOf($user)->map(fn (array $row, string $key): array => [
                'key' => $key,
                'name' => $row['user']->name,
                'placement' => $row['placement']?->reference(),
            ])->values(),
            'sent' => Report::where('reporter_id', $user->id)->latest('id')->limit(20)->get()->map(fn (Report $report): array => [
                'reference' => $report->reference(),
                ...$report->only(['type', 'created_at', 'resolved_at', 'answer']),
            ]),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        $data = $request->validate([
            'type' => ['required', Rule::enum(ReportType::class)],
            'details' => ['required', 'string', 'min:10', 'max:3000'],
            'person' => ['nullable', 'string', 'max:40'],
            'tutor' => ['nullable', 'string', 'max:100'],
            'about' => ['nullable', 'string', 'max:160'],
            'name' => [Rule::requiredIf($user === null), 'nullable', 'string', 'max:120'],
            'phone' => [Rule::requiredIf($user === null), 'nullable', new AnyPhone],
            'files' => ['nullable', 'array', 'max:3'],
            'files.*' => SafeImage::RULES,
        ]);

        $met = $user !== null && isset($data['person']) ? $this->reports->peopleOf($user)[$data['person']] ?? null : null;
        $about = $met['user'] ?? $this->tutor($data['tutor'] ?? null);
        $files = $this->save($data['files'] ?? []);

        try {
            $report = $this->reports->open(ReportType::from($data['type']), [
                'reporter_id' => $user?->id,
                'reporter_name' => $user->name ?? $data['name'],
                'reporter_phone' => $user->phone ?? PhoneNumber::normalize($data['phone']),
                'about_user_id' => $about?->id,
                'about_text' => $data['about'] ?? null,
                'placement_id' => $met['placement']->id ?? null,
                'details' => $data['details'],
            ], $met !== null && $user->status === AccountStatus::Active, $files);
        } catch (Throwable $problem) {
            Storage::disk('local')->delete($files);

            throw $problem;
        }

        return response()->json(['data' => ['reference' => $report->reference()]], 201);
    }

    private function tutor(?string $slug): ?User
    {
        return $slug === null ? null : TutorSearch::visible()->with('user')->where('slug', $slug)->first()?->user;
    }

    /**
     * @param  list<UploadedFile>  $uploads
     * @return list<string>
     */
    private function save(array $uploads): array
    {
        return array_map(fn (UploadedFile $file): string => SafeImage::keepPrivate($file, 'files', 'reports'), array_values($uploads));
    }
}
