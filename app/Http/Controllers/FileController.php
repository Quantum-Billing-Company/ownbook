<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Sends a post's documents. PDFs open in the browser's viewer; every other type downloads.
 * The stored file is never run or shown as a web page.
 */
class FileController extends Controller
{
    public function show(Attachment $attachment, string $name): BinaryFileResponse
    {
        abort_unless($attachment->disk === 'private' && $attachment->kind === 'file', 404);

        $post = $attachment->post;
        abort_unless($post && ($post->isPublished() || auth()->user()?->is_owner), 404);

        $path = storage_path('app/private/'.$attachment->path);
        abort_unless(is_file($path) && ! str_contains($attachment->path, '..'), 404);

        $inline = $attachment->extension() === 'pdf';

        $response = new BinaryFileResponse($path, 200, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
            'Referrer-Policy' => 'no-referrer',
        ], true, null, false, false);

        if (! $inline) {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        }

        $response->setContentDisposition(
            $inline ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $attachment->safeName(),
            preg_replace('/[^A-Za-z0-9._-]+/', '_', $attachment->safeName()) ?: 'file'
        );

        return $response;
    }
}
