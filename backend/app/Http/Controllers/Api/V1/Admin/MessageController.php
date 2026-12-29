<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Messages from the contact page. */
class MessageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(['new', 'answered'])]])['tab'] ?? 'new';
        $page = ContactMessage::with('answerer:id,name')
            ->when($tab === 'new', fn ($query) => $query->whereNull('answered_at')->orderBy('id'))
            ->when($tab === 'answered', fn ($query) => $query->whereNotNull('answered_at')->orderByDesc('answered_at'))
            ->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (ContactMessage $message): array => [
                ...$message->only(['id', 'name', 'phone', 'role', 'topic', 'message', 'locale', 'note', 'answered_at', 'created_at']),
                'answered_by' => $message->answerer?->name,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'waiting' => ContactMessage::whereNull('answered_at')->count(),
        ]);
    }

    public function answer(Request $request, int $message): Response
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $message = ContactMessage::whereNull('answered_at')->findOrFail($message);
        $message->update(['note' => $data['note'] ?? null, 'answered_at' => now(), 'answered_by' => $request->user()->id]);
        AuditLog::record('message.answered', $message);

        return response()->noContent();
    }
}
