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
     * Normalize stored dispute media path into a full CORS-safe `/api/v1/media/...` URL
     * for internal storage files, while preserving external URLs (Pexels, Unsplash, etc.).
     */
    public static function normalizeMediaUrl(?string $rawUrl, Request $request): ?string
    {
        $clean = trim((string) ($rawUrl ?? ''));
        if ($clean === '' || preg_match('#^(javascript|data|vbscript):#i', $clean)) {
            return null;
        }

        $requestBase = rtrim((string) $request->getSchemeAndHttpHost(), '/');
        $buildMediaUrl = static function (string $relativePath, string $query = '') use ($requestBase): ?string {
            $normalizedRelative = ltrim(str_replace('\\', '/', $relativePath), '/');
            $normalizedRelative = ltrim((string) preg_replace('#^((api/v1/media|storage)/)+#i', '', $normalizedRelative), '/');
            if ($normalizedRelative === '' || str_contains($normalizedRelative, '..')) {
                return null;
            }

            $base = $requestBase !== ''
                ? $requestBase . '/api/v1/media/' . $normalizedRelative
                : url('/api/v1/media/' . $normalizedRelative);

            return $base . $query;
        };

        if (preg_match('#^https?://#i', $clean)) {
            $parsed = parse_url($clean);
            $path = isset($parsed['path']) ? (string) $parsed['path'] : '';
            $query = isset($parsed['query']) ? '?' . $parsed['query'] : '';
            $host = strtolower((string) ($parsed['host'] ?? ''));

            $requestHost = strtolower((string) $request->getHost());
            $appUrlHost = strtolower((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?? ''));
            $internalHosts = array_values(array_filter(array_unique([
                'localhost',
                '127.0.0.1',
                '0.0.0.0',
                '10.0.2.2',
                $requestHost,
                $appUrlHost,
            ])));

            $isInternalHost = $host !== '' && in_array($host, $internalHosts, true);
            if ($isInternalHost && preg_match('#^/(storage|api/v1/media)/#i', $path)) {
                return $buildMediaUrl($path, $query);
            }

            // External link (e.g. Pexels, Unsplash, CDN) -> keep unchanged
            return $clean;
        }

        return $buildMediaUrl($clean);
    }
}
