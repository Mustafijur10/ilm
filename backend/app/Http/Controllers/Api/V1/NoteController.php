<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Note;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Everybody's own notes. Teachers can also show one to a classroom. */
class NoteController extends Controller
{
    private const int MOST = 500;

    public function index(Request $request): JsonResponse
    {
        $classrooms = $this->classrooms($request);
        $shared = Note::with(['classroom', 'user'])->whereNotNull('shared_at')->whereNot('user_id', $request->user()->id)
            ->whereIn('classroom_id', $classrooms->pluck('id'))->latest('shared_at')->limit(100)->get();

        return response()->json(['data' => [
            'own' => Note::with(['classroom', 'user'])->where('user_id', $request->user()->id)->latest('updated_at')->get()->map($this->row(...)),
            'shared' => $shared->map($this->row(...)),
            'classrooms' => $classrooms->map->only(['id', 'title'])->values(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_if($request->user()->hasMany(Note::class)->count() >= self::MOST, 422);
        $note = Note::create([...$this->data($request), 'user_id' => $request->user()->id]);

        return response()->json(['data' => ['id' => $note->id]], 201);
    }

    public function update(Request $request, Note $note): Response
    {
        $this->mine($request, $note)->update($this->data($request, $note));

        return response()->noContent();
    }

    public function destroy(Request $request, Note $note): Response
    {
        $this->mine($request, $note)->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function data(Request $request, ?Note $note = null): array
    {
        $teaches = $request->user()->tutorProfile !== null;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:20000'],
            'classroom_id' => ['nullable', 'required_if:shared,true', 'integer', Rule::in($this->classrooms($request)->pluck('id')->push($note?->classroom_id)->filter()->all())],
            'shared' => ['boolean', ...($teaches ? [] : ['declined'])],
        ]);

        return [
            ...collect($data)->only(['title', 'body', 'classroom_id'])->all(),
            'shared_at' => ($data['shared'] ?? false) ? $note->shared_at ?? now() : null,
        ];
    }

    private function mine(Request $request, Note $note): Note
    {
        abort_unless($note->user_id === $request->user()->id, 404);

        return $note;
    }

    /** @return Collection<int, Classroom> */
    private function classrooms(Request $request): Collection
    {
        $user = $request->user();

        return $user->tutorProfile !== null
            ? Classroom::where('tutor_profile_id', $user->tutorProfile->id)->latest('id')->get()
            : Classroom::whereIn('id', $user->enrolments()->inside()->select('classroom_id'))->latest('id')->get();
    }

    /** @return array<string, mixed> */
    private function row(Note $note): array
    {
        return [
            ...$note->only(['id', 'title', 'body', 'classroom_id', 'updated_at']),
            'shared' => $note->shared_at !== null,
            'classroom' => $note->classroom?->title,
            'author' => $note->user->name,
        ];
    }
}
