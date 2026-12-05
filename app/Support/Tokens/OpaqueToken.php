<?php

namespace App\Support\Tokens;

use Illuminate\Support\Str;

final class OpaqueToken
{
    /** @return array{plain: string, hash: string} */
    public static function issue(int $length = 32): array
    {
        $plain = Str::random($length);

        return [
            'plain' => $plain,
            'hash' => hash('sha256', $plain, true), // BINARY(32) sesuai migrasi
        ];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain, true);
    }
}