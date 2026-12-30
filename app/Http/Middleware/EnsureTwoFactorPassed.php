<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte protégé par la double authentification doit avoir saisi son code dans CETTE session, quelle que soit la
 * façon dont la session a été ouverte : mot de passe, connexion par le site ou cookie « se souvenir de moi ».
 */
class EnsureTwoFactorPassed
{
    public const SESSION_KEY = '2fa_passed_user_id';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || empty($user->totp_secret)
            || (string) $request->session()->get(self::SESSION_KEY) === (string) $user->getKey()) {
            return $next($request);
        }

        $request->session()->put('2fa_challenge_user_id', $user->getKey());

        if ($request->expectsJson()) {
            abort(403, __('messages.two_factor.required'));
        }

        return redirect()->guest(route('two-factor.challenge'));
    }

    /** À appeler une fois le code vérifié. */
    public static function markPassed(Request $request, int|string $userId): void
    {
        $request->session()->put(self::SESSION_KEY, $userId);
    }
}
