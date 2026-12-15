<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

class MemberCookie
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Session::setName($request->getHost() === parse_url(config('services.frontend'), PHP_URL_HOST)
            ? 'readmypact_member'
            : config('session.cookie'));

        return $next($request);
    }
}
