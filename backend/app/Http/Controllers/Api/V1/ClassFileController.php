<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Enums\Permission;
use App\Domain\Classes\ClassFile;
use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\ClassMaterial;
use App\Models\Classroom;
use App\Models\Enrolment;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Opens a file for the teacher, the students of the classroom, and staff. */
class ClassFileController extends Controller
{
    public function material(Request $request, ClassMaterial $material): BinaryFileResponse
    {
        $seat = $this->seat($request->user(), $material->classroom);
        abort_unless($seat !== null || $this->runs($request->user(), $material->classroom), 404);
        $seat === null ?: $material->viewers()->syncWithoutDetaching([$seat->id => ['created_at' => now()]]);

        return ClassFile::show($material->path, $material->mime);
    }

    public function assignment(Request $request, Assignment $assignment): BinaryFileResponse
    {
        abort_unless($this->seat($request->user(), $assignment->classroom) !== null || $this->runs($request->user(), $assignment->classroom), 404);

        return ClassFile::show($assignment->path, $assignment->mime);
    }

    public function submission(Request $request, Submission $submission): BinaryFileResponse
    {
        abort_unless($submission->enrolment->user_id === $request->user()->id || $this->runs($request->user(), $submission->assignment->classroom), 404);

        return ClassFile::show($submission->path, $submission->mime);
    }

    private function seat(User $user, Classroom $classroom): ?Enrolment
    {
        return $classroom->enrolments()->inside()->where('user_id', $user->id)->first();
    }

    private function runs(User $user, Classroom $classroom): bool
    {
        return $classroom->tutorProfile->user_id === $user->id || $user->can(Permission::ManageClasses->value);
    }
}
