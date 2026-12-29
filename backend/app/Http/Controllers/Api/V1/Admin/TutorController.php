<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Permission;
use App\Domain\Safety\Suspensions;
use App\Domain\Tutors\Enums\VerificationLevel;
use App\Domain\Tutors\Enums\VerificationReason;
use App\Domain\Tutors\Enums\VerificationStatus;
use App\Domain\Tutors\TutorVerification;
use App\Http\Controllers\Controller;
use App\Http\Resources\TutorProfileResource;
use App\Http\Resources\VerificationResource;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\DocumentView;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\Verification;
use App\Models\VerificationDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TutorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tab' => ['nullable', Rule::in(['all', 'pending', 'verified', 'suspended'])],
            'area_id' => ['nullable', 'integer'],
            'gender' => ['nullable', Rule::in(['female', 'male'])],
            'q' => ['nullable', 'string', 'max:60'],
        ]);
        $visible = fn (): Builder => User::query()->verifiableBy($request->user());

        $query = $this->tab($visible(), $data['tab'] ?? 'pending')
            ->when($data['gender'] ?? null, fn (Builder $q, string $gender) => $q->where('gender', $gender))
            ->when($data['area_id'] ?? null, function (Builder $q, int|string $id): void {
                $areas = Area::withInside([(int) $id]);
                $q->where(fn (Builder $either) => $either->whereIn('area_id', $areas)
                    ->orWhereHas('tutorProfile.areas', fn (Builder $area) => $area->whereIn('areas.id', $areas)));
            })
            ->when($data['q'] ?? null, function (Builder $q, string $text): void {
                $like = '%'.addcslashes($text, '%_\\').'%';
                $q->where(fn (Builder $either) => $either->where('name', 'like', $like)
                    ->orWhere('phone', 'like', '%'.ltrim(addcslashes($text, '%_\\'), '0').'%'));
            })
            ->with(['tutorProfile.areas', 'tutorProfile.subjects.category', 'tutorProfile.verifications'])
            // Longest waiting first, then newest accounts.
            ->orderByRaw('(select min(v.submitted_at) from verifications v join tutor_profiles p on p.id = v.tutor_profile_id where p.user_id = users.id and v.status = ?) is null', [VerificationStatus::Submitted->value])
            ->orderBy(Verification::query()->selectRaw('min(submitted_at)')
                ->join('tutor_profiles', 'tutor_profiles.id', '=', 'verifications.tutor_profile_id')
                ->whereColumn('tutor_profiles.user_id', 'users.id')
                ->where('verifications.status', VerificationStatus::Submitted->value))
            ->orderByDesc('users.id');

        $page = $query->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(function (User $tutor): array {
                $profile = $tutor->tutorProfile;
                $waiting = $profile?->verifications->firstWhere('status', VerificationStatus::Submitted);

                return [
                    ...$tutor->only(['id', 'name', 'gender', 'status']),
                    'institution' => $profile?->institution,
                    'areas' => $profile?->areas->map->name() ?? [],
                    'subjects' => $profile?->subjects->map(fn ($subject): string => $subject->category->name()) ?? [],
                    'level' => $profile->level ?? 1,
                    'waiting_level' => $waiting?->level,
                    'submitted_at' => $waiting?->submitted_at,
                ];
            }),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'counts' => collect(['all', 'pending', 'verified', 'suspended'])
                ->mapWithKeys(fn (string $tab): array => [$tab => $this->tab($visible(), $tab)->count()]),
        ]);
    }

    public function show(Request $request, int $user): JsonResponse
    {
        $tutor = $this->tutor($request, $user);
        $profile = TutorProfile::for($tutor)->load([...TutorProfileResource::RELATIONS, 'verifications.documents']);
        $views = DocumentView::where('tutor_user_id', $tutor->id)->with('viewer:id,name')->latest('id');

        return response()->json(['data' => [
            ...$tutor->only(['id', 'phone', 'gender', 'status']),
            'home_area' => $tutor->area?->name(),
            'profile' => new TutorProfileResource($profile),
            'verifications' => VerificationResource::collection($profile->verifications),
            'views' => $views->limit(10)->get()->map(fn (DocumentView $view): array => [
                'viewer' => $view->viewer?->name,
                'kind' => $view->kind,
                'at' => $view->created_at,
            ]),
            'can_suspend' => $request->user()->can(Permission::HandleReports->value),
        ]]);
    }

    public function decide(Request $request, int $user, VerificationLevel $level, TutorVerification $verification): Response
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'reupload', 'rejected'])],
            'checks' => ['present', 'array'],
            'checks.*' => ['string', Rule::in($level->checks())],
            'reason' => ['nullable', 'required_unless:decision,approved', Rule::enum(VerificationReason::class)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $verification->decide(
            $request->user(),
            $this->tutor($request, $user),
            $level,
            VerificationStatus::from($data['decision']),
            array_values(array_unique($data['checks'])),
            isset($data['reason']) ? VerificationReason::from($data['reason']) : null,
            $data['note'] ?? null,
        );

        return response()->noContent();
    }

    public function referenceCalled(Request $request, int $user, int $reference): Response
    {
        $person = TutorProfile::for($this->tutor($request, $user))->references()->whereNull('called_at')->findOrFail($reference);
        $person->update(['called_at' => now(), 'called_by' => $request->user()->id]);
        AuditLog::record('reference.called', $person);

        return response()->noContent();
    }

    /** Blocks or reopens an account. The person is refused on their very next request. */
    public function suspend(Request $request, int $user, Suspensions $suspensions): Response
    {
        $data = $request->validate([
            'suspended' => ['required', 'boolean'],
            'note' => ['required_if_accepted:suspended', 'nullable', 'string', 'max:1000'],
        ]);
        $tutor = $this->tutor($request, $user);

        if ($request->boolean('suspended')) {
            $suspensions->start($tutor, $data['note']);
        } else {
            $suspensions->end($tutor);
        }

        return response()->noContent();
    }

    /** A link for this staff member only, for a few minutes. */
    public function documentLink(Request $request, int $document): JsonResponse
    {
        $this->document($request, $document);

        return response()->json(['data' => ['url' => URL::temporarySignedRoute(
            'documents.show',
            now()->addMinutes(config('ilm.documents.link_minutes')),
            ['document' => $document, 'viewer' => $request->user()->id],
            absolute: false,
        )]]);
    }

    public function showDocument(Request $request, int $document): StreamedResponse
    {
        abort_unless((int) $request->query('viewer') === $request->user()->id, 403);
        $file = $this->document($request, $document);
        abort_unless(Storage::disk(TutorVerification::DISK)->exists($file->path), 404);

        DocumentView::create([
            'document_id' => $file->id,
            'tutor_user_id' => $file->verification->tutorProfile->user_id,
            'kind' => $file->kind->value,
            'viewer_id' => $request->user()->id,
            'ip' => $request->ip(),
        ]);

        return Storage::disk(TutorVerification::DISK)->response($file->path, "{$file->kind->value}", [
            'Content-Type' => $file->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            // Browsers refuse to show a PDF inside a sandbox.
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'"
                .($file->mime === 'application/pdf' ? '' : '; sandbox'),
        ]);
    }

    private function tutor(Request $request, int $id): User
    {
        return User::query()->verifiableBy($request->user())->findOrFail($id);
    }

    private function document(Request $request, int $id): VerificationDocument
    {
        $document = VerificationDocument::with('verification.tutorProfile')->findOrFail($id);
        $this->tutor($request, $document->verification->tutorProfile->user_id);

        return $document;
    }

    /** @param Builder<User> $query */
    private function tab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'pending' => $query->whereNot('status', AccountStatus::Suspended)
                ->whereHas('tutorProfile.verifications', fn (Builder $v) => $v->where('status', VerificationStatus::Submitted)),
            'verified' => $query->where('status', AccountStatus::Active)
                ->whereHas('tutorProfile', fn (Builder $profile) => $profile->where('level', '>=', 2)),
            'suspended' => $query->where('status', AccountStatus::Suspended),
            default => $query,
        };
    }
}
