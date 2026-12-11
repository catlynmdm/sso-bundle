<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provisioning;

final class ClaimReader
{
    /**
     * Reads a claim by name; dots walk into nested objects (e.g. "realm_access.roles" in Keycloak).
     */
    public static function get(array $claims, string $path): mixed
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        if (array_key_exists($path, $claims)) {
            return $claims[$path];
        }

        $value = $claims;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }

    public static function string(array $claims, string $path): ?string
    {
        $value = self::get($claims, $path);
        if (is_array($value)) {
            $value = reset($value);
        }
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** @return string[] */
    public static function list(array $claims, string $path): array
    {
        $value = self::get($claims, $path);
        if ($value === null) {
            return [];
        }
        if (is_string($value)) {
            // some providers send groups as one comma separated string
            $value = preg_split('/\s*,\s*/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        if (!is_array($value)) {
            return is_scalar($value) ? [(string) $value] : [];
        }

        $out = [];
        array_walk_recursive($value, static function ($item) use (&$out) {
            if (is_scalar($item) && (string) $item !== '') {
                $out[] = (string) $item;
            }
        });

        return array_values(array_unique($out));
    }
}
