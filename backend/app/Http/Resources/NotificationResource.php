<?php

namespace App\Http\Resources;

use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserNotification */
class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = $this->data ?? [];

        return [
            'id' => $this->id,
            'title' => $this->event->text('title', $request->user(), $data),
            'body' => $this->event->text('body', $request->user(), $data),
            'path' => $this->event->path($request->user(), $data),
            'read' => $this->read_at !== null,
            'created_at' => $this->created_at,
        ];
    }
}
