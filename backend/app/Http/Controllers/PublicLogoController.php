<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicLogoController extends Controller
{
    private const ALLOWED_FILENAME_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(jpg|jpeg|png|webp)$/i';

    private const EXTENSION_MIME_MAP = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function show(string $filename): BinaryFileResponse
    {
        if (preg_match(self::ALLOWED_FILENAME_REGEX, $filename) !== 1) {
            abort(404);
        }

        $normalizedFilename = strtolower($filename);
        $path = "logos/{$normalizedFilename}";
        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($normalizedFilename, PATHINFO_EXTENSION));
        $fallbackMime = self::EXTENSION_MIME_MAP[$extension] ?? 'application/octet-stream';
        $detectedMime = $disk->mimeType($path);

        $mimeType = in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true)
            ? $detectedMime
            : $fallbackMime;

        return response()->file($disk->path($path), [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
