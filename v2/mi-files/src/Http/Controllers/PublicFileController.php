<?php

declare(strict_types=1);

namespace ModernIndigo\Files\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use ModernIndigo\Files\Models\UserFile;
use ModernIndigo\Files\Services\FileHosting;
use Pterodactyl\Models\User;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A file by its link (/f/<token>): seen by anyone when it is public or in a shared folder, by its owner otherwise.
 * Safe pictures, videos and sounds are shown (videos can be sought); every other file is downloaded, always inside a
 * strict sandbox, so nothing in a file can run on the domain of the panel.
 */
class PublicFileController
{
    public function __construct(private readonly FileHosting $hosting) {}

    public function __invoke(Request $request, string $token): BinaryFileResponse
    {
        $file = preg_match('/^[A-Za-z0-9]{24}$/', $token) === 1 ? UserFile::query()->where('token', $token)->first() : null;
        abort_unless($file instanceof UserFile && $this->hosting->enabled() && is_file($this->hosting->path($file)), 404);
        // A private file is seen by its owner, and by anyone while it is in a shared folder.
        $viewer = $request->user();
        abort_if(! $file->public && (! $viewer instanceof User || $viewer->id !== $file->user_id) && ! $this->hosting->inSharedFolder($file), 404);

        // One view per opening, not per piece of a video.
        $range = (string) $request->headers->get('Range', '');
        if ($range === '' || str_starts_with($range, 'bytes=0-')) {
            UserFile::query()->where('id', $file->id)->increment('views');
        }

        $inline = $this->hosting->inline($file) && ! $request->boolean('dl');
        $response = new BinaryFileResponse($this->hosting->path($file), 200, [
            'Content-Type' => $inline ? $file->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; media-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Referrer-Policy' => 'no-referrer',
        ], $file->public, null, false, false);
        // Not kept by caches unless the file itself is public: a folder can stop being shared. Set after the response
        // is made, which would put "public" in front otherwise.
        $response->headers->set('Cache-Control', $file->public ? 'public, max-age=86400' : 'private, no-store');
        $fallback = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', Str::ascii($file->name)) ?: 'file';
        $response->setContentDisposition($inline ? 'inline' : 'attachment', $file->name, $fallback);

        return $response;
    }
}
