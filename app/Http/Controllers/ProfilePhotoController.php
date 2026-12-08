<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfilePhotoController extends Controller
{
    public function __invoke(User $user): StreamedResponse
    {
        $path = $user->metadata['profile_photo_path'] ?? null;

        abort_if(! is_string($path) || ! str_starts_with($path, 'profile-photos/'), 404);
        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);
        $mimeType = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };

        return response()->stream(function () use ($disk, $path, $mimeType): void {
            $stream = $disk->readStream($path);
            if (! is_resource($stream)) {
                throw new \RuntimeException('Unable to read student profile photo.');
            }

            try {
                if ($mimeType === 'image/jpeg') {
                    $this->streamJpeg($stream);
                } elseif (fpassthru($stream) === false) {
                    throw new \RuntimeException('Unable to stream student profile photo.');
                }
            } finally {
                fclose($stream);
            }
        }, headers: [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, max-age=900',
        ]);
    }

    /**
     * @param  resource  $stream
     */
    private function streamJpeg($stream): void
    {
        $pending = '';
        $prefix = '';
        $foundStartMarker = false;

        while (! feof($stream)) {
            $chunk = fread($stream, 8192);
            if ($chunk === false) {
                throw new \RuntimeException('Unable to read student profile photo.');
            }
            if ($chunk === '') {
                break;
            }

            if (! $foundStartMarker) {
                $prefix .= $chunk;
                $startMarkerPosition = strpos($prefix, "\xFF\xD8");
                if ($startMarkerPosition === false) {
                    $prefix = substr($prefix, -1);
                    continue;
                }

                $chunk = substr($prefix, $startMarkerPosition);
                $prefix = '';
                $foundStartMarker = true;
            }

            $pending .= $chunk;
            $endMarkerPosition = strpos($pending, "\xFF\xD9");
            if ($endMarkerPosition !== false) {
                echo substr($pending, 0, $endMarkerPosition + 2);

                return;
            }

            $safeLength = strlen($pending) - 1;
            if ($safeLength > 0) {
                echo substr($pending, 0, $safeLength);
                $pending = substr($pending, $safeLength);
            }
        }

        if (! $foundStartMarker) {
            throw new \RuntimeException('Student profile photo has no JPEG start marker.');
        }

        echo $pending."\xFF\xD9";
    }
}
