<?php
namespace App\Http\Middleware;

use App\Support\CanonicalUrl;
use Closure;
use Illuminate\Http\Request;

class NormalizeSiteUrl
{
    public function handle(Request $request, Closure $next)
    {
        if (!CanonicalUrl::isPublicHost($request->getHost())) return $next($request);
        $path = $request->getPathInfo();
        $cleanPath = rtrim($path, '/');
        if ($request->getHost() !== 'www.eternityinsights.com' || !$request->isSecure()
            || ($path !== '/' && $path !== $cleanPath)) {
            $query = $request->getQueryString();
            $target = CanonicalUrl::ORIGIN.$cleanPath.($query ? '?'.$query : '');
            // Preserve submitted form/payment bodies when an old URL is posted to.
            return redirect()->away($target, $request->isMethodSafe() ? 301 : 308);
        }
        return $next($request);
    }
}
