<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DisputeEvidenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $normalizedUrl = self::normalizeMediaUrl($this->file_url, $request);
        $isVideo = $normalizedUrl !== null && (bool) preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/i', $normalizedUrl);

        return [
            'id' => $this->id,
            'dispute_id' => $this->dispute_id,
            'uploader_id' => $this->uploader_id,
            'uploader_role' => $this->uploader_role,
            'evidence_type' => $this->evidence_type,
            'file_url' => $normalizedUrl,
            'evidence_url' => $normalizedUrl,
            'attachment_urls' => $normalizedUrl !== null ? [$normalizedUrl] : [],
            'images' => ($normalizedUrl !== null && ! $isVideo) ? [$normalizedUrl] : [],
            'message_note' => $this->message_note,
            'created_at' => $this->created_at?->toIso8601String(),
            'uploader' => $this->whenLoaded('uploader', function () {
                return [
                    'id' => $this->uploader->id,
                    'display_name' => $this->uploader->display_name,
                    'role' => $this->uploader->role instanceof \BackedEnum ? $this->uploader->role->value : (string) $this->uploader->role,
                ];
            }),
        ];
    }

    /**
     * Normalize stored dispute media path into a full valid URL without duplicate storage/storage/ segments.
     */
    public static function normalizeMediaUrl(?string $rawUrl, Request $request): ?string
    {
        $clean = trim((string) ($rawUrl ?? ''));
        if ($clean === '' || preg_match('#^(javascript|data|vbscript):#i', $clean)) {
            return null;
        }

        $requestBase = rtrim((string) $request->getSchemeAndHttpHost(), '/');

        if (preg_match('#^https?://#i', $clean)) {
            $parsed = parse_url($clean);
            $path = isset($parsed['path']) ? (string) $parsed['path'] : '';
            $query = isset($parsed['query']) ? '?' . $parsed['query'] : '';
            $dedupedPath = preg_replace('#(/storage)+/#i', '/storage/', $path) ?: $path;
            $host = strtolower((string) ($parsed['host'] ?? ''));

            // Rewrite local dev hosts (localhost / 127.0.0.1) to match the active API request host+port
            if ($requestBase !== '' && in_array($host, ['localhost', '127.0.0.1', '0.0.0.0'], true) && preg_match('#^/(storage|api/v1/media)/#i', $dedupedPath)) {
                return $requestBase . $dedupedPath . $query;
            }

            if ($dedupedPath !== $path) {
                $scheme = $parsed['scheme'] ?? 'http';
                $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';

                return "{$scheme}://{$parsed['host']}{$port}{$dedupedPath}{$query}";
            }

            return $clean;
        }

        if (preg_match('#^/?api/v1/media/#i', $clean)) {
            $mediaPath = '/' . ltrim($clean, '/');

            return $requestBase !== '' ? $requestBase . $mediaPath : asset(ltrim($mediaPath, '/'));
        }

        $relativePath = ltrim((string) preg_replace('#^/?(storage/)+#i', '', $clean), '/');
        if ($relativePath === '') {
            return null;
        }

        return $requestBase !== ''
            ? $requestBase . '/storage/' . $relativePath
            : asset('storage/' . $relativePath);
    }
}
