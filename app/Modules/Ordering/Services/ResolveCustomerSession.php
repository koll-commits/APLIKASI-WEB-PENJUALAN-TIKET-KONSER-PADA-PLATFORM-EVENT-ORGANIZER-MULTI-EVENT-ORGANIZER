<?php

namespace App\Modules\Ordering\Services;

use App\Models\CustomerSession;
use App\Support\Tokens\OpaqueToken;
use Illuminate\Http\Request;

class ResolveCustomerSession
{
    public const COOKIE_NAME = 'stagetix_session';

    public function current(Request $request): ?CustomerSession
    {
        $plain = $request->cookie(self::COOKIE_NAME);
        if (! is_string($plain) || $plain === '') {
            return null;
        }

        return $this->fromToken($plain);
    }

    public function fromToken(string $plain): ?CustomerSession
    {
        if ($plain === '') {
            return null;
        }

        return CustomerSession::query()
            ->where('session_token_hash', OpaqueToken::hash($plain))
            ->where('status', 'active')
            ->where(function ($q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->first();
    }
}