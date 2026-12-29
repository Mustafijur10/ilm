<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profile photos. Each has a random name, and a changed photo gets a new one. */
class PhotoController extends Controller
{
    public function __invoke(string $name): StreamedResponse
    {
        abort_unless(Storage::disk('public')->exists("photos/{$name}"), 404);

        return Storage::disk('public')->response("photos/{$name}", headers: [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
