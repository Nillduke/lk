<?php
namespace App\Support;

use Illuminate\Http\Request;

class CanonicalUrl
{
    public const ORIGIN = 'https://www.eternityinsights.com';

    public static function isPublicHost(string $host): bool
    {
        return in_array(strtolower($host), ['eternityinsights.com', 'www.eternityinsights.com'], true);
    }

    public static function forRequest(Request $request): string
    {
        $origin = self::isPublicHost($request->getHost()) ? self::ORIGIN : rtrim($request->root(), '/');
        $path = rtrim($request->getPathInfo(), '/');
        // AMP documents always identify their regular HTML counterpart.
        if ($path === '/amp') $path = '';
        elseif (str_starts_with($path, '/report/amp/')) $path = '/report/'.substr($path, 12);

        $keys = [];
        if ($path === '/all-reports' || str_starts_with($path, '/industry/')) {
            $keys = ['page', 'per_page', 'keySectors', 'keyRegionsCovered', 'selectPrice', 'selectPeriod', 'q'];
        } elseif ($path === '/industry-news' || $path === '/searchfor') {
            $keys = ['page', 'q', 's'];
        }
        $query = array_filter($request->only($keys), fn ($value, $key) => is_scalar($value)
            && trim((string) $value) !== '' && ($key === 'q' || $value !== 'all'), ARRAY_FILTER_USE_BOTH);
        if (isset($query['page'])) {
            $page = filter_var($query['page'], FILTER_VALIDATE_INT);
            if ($page > 1) $query['page'] = $page;
            else unset($query['page']);
        }
        if (isset($query['per_page'])) {
            $perPage = (int) $query['per_page'];
            if (in_array($perPage, [20, 25, 50, 100], true)) $query['per_page'] = $perPage;
            else unset($query['per_page']);
        }
        ksort($query);
        return $origin.$path.($query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
    }
}
