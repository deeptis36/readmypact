<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireLoginOrigin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/v1/documents', 'api/v1/documents/*')) {
            config(['app.debug' => false]);
        }
        $member = $request->is('api/v1/*');
        $origin = rtrim(config($member ? 'services.frontend' : 'app.url'), '/');
        $path = explode('?', $request->getRequestUri(), 2)[0];

        if (! $member && ($request->getSchemeAndHttpHost() !== $origin || $path !== '/login')) {
            abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'), 404);

            return redirect()->away($origin.'/login');
        }

        abort_unless($request->getSchemeAndHttpHost() === $origin, 404);
        if ($request->isMethod('POST') && $request->headers->has('Origin')) {
            abort_unless($request->header('Origin') === $origin, 403);
        }

        return $next($request);
    }
}
