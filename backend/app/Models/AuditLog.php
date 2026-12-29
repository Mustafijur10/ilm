<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

#[Fillable(['actor_id', 'action', 'subject_type', 'subject_id', 'data', 'ip'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * Never put passwords, codes or full documents in $data.
     *
     * @param  array<string, mixed>  $data
     */
    public static function record(string $action, ?Model $subject = null, array $data = [], ?int $actorId = null): self
    {
        return self::create([
            'actor_id' => $actorId ?? Auth::id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'data' => $data ?: null,
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
