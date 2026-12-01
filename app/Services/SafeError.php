<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

class SafeError
{
    /**
     * Sanitize any exception message so raw SQL, passwords, or PHP internals are never exposed to users.
     */
    public static function message(Throwable $e, string $fallback = 'An unexpected error occurred. Please try again.'): string
    {
        Log::error($fallback . ': ' . $e->getMessage(), [
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        $raw = $e->getMessage();

        // Detect SQL errors, foreign key, duplicate key, or missing column
        if (
            str_contains($raw, 'SQLSTATE') ||
            str_contains($raw, 'QueryException') ||
            str_contains($raw, 'syntax error') ||
            str_contains($raw, 'Column not found') ||
            str_contains($raw, 'doesn\'t have a default value') ||
            str_contains($raw, 'foreign key constraint') ||
            str_contains($raw, 'Connection refused')
        ) {
            if (str_contains($raw, 'Duplicate entry') || $e->getCode() == 23000) {
                return 'A record with this identifier already exists in your company.';
            }
            return $fallback;
        }

        // Detect PHP engine / code errors
        if (
            str_contains($raw, 'Call to undefined') ||
            str_contains($raw, 'Undefined variable') ||
            str_contains($raw, 'Attempt to read property') ||
            str_contains($raw, 'must be an instance of') ||
            str_contains($raw, 'vendor/')
        ) {
            return $fallback;
        }

        // If it's already a clean, concise user message without technical jargon
        if (strlen($raw) < 200 && !str_contains($raw, 'SQL') && !str_contains($raw, 'at vendor/')) {
            return $raw;
        }

        return $fallback;
    }
}
