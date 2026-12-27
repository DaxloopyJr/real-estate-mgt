<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicMediaController extends Controller
{
    public function __invoke(string $path): BinaryFileResponse
    {
        $path = str_replace('\\', '/', $path);
        $allowed = collect(['branding/', 'properties/', 'website/'])
            ->contains(fn (string $prefix) => str_starts_with($path, $prefix));

        abort_unless($allowed && ! str_contains($path, '..'), 404);
        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);
        abort_unless(str_starts_with($disk->mimeType($path) ?: '', 'image/'), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => $disk->mimeType($path),
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
