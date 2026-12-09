<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicMediaController extends Controller
{
    private const ALLOWED_DIRECTORIES = [
        'profiles',
        'covers',
        'annonces',
    ];

    public function __invoke(string $path): StreamedResponse
    {
        $normalizedPath = str_replace('\\', '/', ltrim($path, '/'));
        $directory = explode('/', $normalizedPath, 2)[0] ?? '';

        abort_if(
            str_contains($normalizedPath, '..')
            || ! in_array($directory, self::ALLOWED_DIRECTORIES, true)
            || ! Storage::disk('public')->exists($normalizedPath),
            404
        );

        return Storage::disk('public')->response($normalizedPath, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
