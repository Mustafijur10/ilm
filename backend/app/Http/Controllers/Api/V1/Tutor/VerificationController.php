<?php

namespace App\Http\Controllers\Api\V1\Tutor;

use App\Domain\Tutors\Enums\DocumentKind;
use App\Domain\Tutors\Enums\VerificationLevel;
use App\Domain\Tutors\TutorVerification;
use App\Http\Controllers\Controller;
use App\Http\Resources\VerificationResource;
use App\Models\TutorProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class VerificationController extends Controller
{
    public function __construct(private readonly TutorVerification $verification) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $profile = TutorProfile::for($request->user());

        return VerificationResource::collection($profile->verifications()->with('documents')->get())
            ->additional(['level' => $profile->level]);
    }

    public function upload(Request $request, VerificationLevel $level): Response
    {
        $kinds = array_column($level->kinds(), 'value');
        $kind = DocumentKind::from($request->validate(['kind' => ['required', Rule::in($kinds)]])['kind']);
        $request->validate(['file' => [
            'required', 'file', 'mimes:'.implode(',', $kind->mimes()), "max:{$kind->maxKilobytes()}",
        ]]);

        $this->verification->addDocument(TutorProfile::for($request->user()), $level, $kind, $request->file('file'));

        return response()->noContent(201);
    }

    public function removeDocument(Request $request, int $document): Response
    {
        $this->verification->removeDocument(TutorProfile::for($request->user()), $document);

        return response()->noContent();
    }

    public function submit(Request $request, VerificationLevel $level): Response
    {
        $this->verification->submit(TutorProfile::for($request->user()), $level);

        return response()->noContent();
    }
}
