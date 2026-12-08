<?php

namespace App\File;

use App\Entity\File\StoredFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Serves a stored file to the browser: PDFs and images inline (read in the browser), anything else as a download.
 * Never run as HTML, never cached by shared caches.
 */
final class FileResponse
{
    private const INLINE_TYPES = ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    public static function create(StoredFile $file, string $content, ?string $fileName = null): Response
    {
        $response = new Response($content, Response::HTTP_OK, ['Content-Type' => (string) $file->getMimeType()]);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            \in_array($file->getMimeType(), self::INLINE_TYPES, true) ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $fileName ?? (string) $file->getOriginalName(),
            'file',
        ));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setPrivate();

        return $response;
    }
}
