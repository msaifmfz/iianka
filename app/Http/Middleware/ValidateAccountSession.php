<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ValidateAccountSession
{
    public const string VERSION_KEY = 'auth.account_version';

    public const string CHALLENGE_VERSION_KEY = 'login.account_version';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $session = $request->session();
        $user = $guard->user();

        if (
            ($user instanceof User && (! $user->isActive() || $user->auth_version !== $session->get(self::VERSION_KEY, 0)))
            || ($user === null && $session->has($guard->getName()))
        ) {
            $guard->logoutCurrentDevice();
            $session->invalidate();
            $session->regenerateToken();
        }

        if ($request->routeIs('two-factor.login', 'two-factor.login.store') && $session->has('login.id')) {
            $challengedUser = User::query()->active()->find($session->get('login.id'));

            if ($challengedUser === null || $challengedUser->auth_version !== $session->get(self::CHALLENGE_VERSION_KEY, 0)) {
                $session->forget(['login.id', 'login.remember', self::CHALLENGE_VERSION_KEY]);
            }
        }

        return $next($request);
    }
}
