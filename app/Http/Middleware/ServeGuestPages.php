<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers visitors without a login from a ready page. The database is far from the
 * server and every query is slow, so these visitors get no session either.
 *
 * It must run before the session starts, and guest pages must hold no form token.
 */
class ServeGuestPages
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isGuestPage($request)) {
            return $next($request);
        }
        config(['session.driver' => 'array']);

        // Filters and searches have endless combinations, so only plain addresses are kept.
        $key = $request->getQueryString() === null ? 'guest-page:'.sha1($request->url()) : null;
        $pages = Cache::store(config()->string('comparator.pages.store'));
        $page = $key === null ? null : $pages->get($key);
        if (is_string($page)) {
            return response((string) gzuncompress($page));
        }

        $response = $next($request);
        foreach ($response->headers->getCookies() as $cookie) {
            // A cookie would point to a session that was never stored.
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
        }
        if ($key !== null && $response->getStatusCode() === 200) {
            $pages->put($key, gzcompress((string) $response->getContent()), config()->integer('comparator.pages.seconds'));
        }

        return $response;
    }

    private function isGuestPage(Request $request): bool
    {
        if (! $request->isMethod('GET') || ! $request->routeIs('home', 'site.*') || $request->routeIs('site.favorites*') || Auth::hasUser()) {
            return false;
        }
        foreach ($request->cookies->keys() as $name) {
            if ($name === config('session.cookie') || str_starts_with((string) $name, 'remember_')) {
                return false;
            }
        }

        return true;
    }
}
