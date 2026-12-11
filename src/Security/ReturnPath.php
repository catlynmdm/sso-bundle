<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Security;

/**
 * Only local paths are allowed as post-login targets, to avoid open redirects.
 */
final class ReturnPath
{
    public static function sanitize(?string $path, string $fallback): string
    {
        $path = trim((string) $path);
        if ($path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\')) {
            return $fallback;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return $fallback;
        }
        $parts = parse_url($path);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return $fallback;
        }

        return $path;
    }
}
