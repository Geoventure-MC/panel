<?php

namespace App\Http\Middleware;

use App\Models\OptionsGeneral;
use App\Services\SocialAuthService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyLauncherSocialToken
{
    public function __construct(private readonly SocialAuthService $auth)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!(OptionsGeneral::first()?->social_enabled ?? true)) {
            return response()->json(['error' => 'Les amis et groupes sont désactivés pour le moment.', 'disabled' => true], 503, [], JSON_UNESCAPED_UNICODE);
        }

        $token = $request->bearerToken();
        $site = $request->header('X-Social-Site');

        $result = $this->auth->authenticate($site, $token);
        if (!$result['ok']) {
            return response()->json([
                'error' => $result['error'],
            ], $result['status'], [], JSON_UNESCAPED_SLASHES);
        }

        $request->attributes->set('social_profile', $result['profile']);

        return $next($request);
    }
}
