<?php
namespace Tests\Feature;

use App\Http\Middleware\NormalizeSiteUrl;
use App\Support\CanonicalUrl;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SiteUrlNormalizationTest extends TestCase
{
    public function test_public_variants_redirect_to_https_www_without_a_trailing_path_slash(): void
    {
        $middleware = new NormalizeSiteUrl;
        foreach ([
            'http://eternityinsights.com/contactus/',
            'https://eternityinsights.com/contactus/',
            'https://www.eternityinsights.com/contactus/',
            'http://www.eternityinsights.com/contactus',
        ] as $url) {
            $response = $middleware->handle(Request::create($url.'?q=a%20b&page=2'), fn () => new Response('ok'));
            $this->assertSame(301, $response->getStatusCode());
            $this->assertSame('https://www.eternityinsights.com/contactus?page=2&q=a%20b', $response->headers->get('Location'));
        }
        $response = $middleware->handle(Request::create('https://eternityinsights.com/'), fn () => new Response('ok'));
        $this->assertSame(CanonicalUrl::ORIGIN, $response->headers->get('Location'));
    }

    public function test_preferred_urls_and_local_wamp_urls_do_not_loop_and_posts_keep_their_method(): void
    {
        $middleware = new NormalizeSiteUrl;
        foreach (['https://www.eternityinsights.com/', 'https://www.eternityinsights.com/contactus', 'http://localhost:8098/contactus/'] as $url) {
            $response = $middleware->handle(Request::create($url), fn () => new Response('ok'));
            $this->assertSame(200, $response->getStatusCode());
        }
        $response = $middleware->handle(Request::create('https://eternityinsights.com/contactus/', 'POST', ['message' => 'hello']), fn () => new Response('ok'));
        $this->assertSame(308, $response->getStatusCode());
        $this->assertSame(CanonicalUrl::ORIGIN.'/contactus', $response->headers->get('Location'));
    }

    public function test_canonicals_use_preferred_host_and_clean_paths_and_preserve_amp_and_pagination(): void
    {
        $cases = [
            'http://eternityinsights.com/' => '',
            'https://eternityinsights.com/contactus/?utm_source=google' => '/contactus',
            'https://eternityinsights.com/report/biobanking-market/' => '/report/biobanking-market',
            'https://eternityinsights.com/amp/' => '',
            'https://eternityinsights.com/report/amp/biobanking-market/' => '/report/biobanking-market',
            'https://eternityinsights.com/industry/healthcare/?page=2&utm_source=google' => '/industry/healthcare?page=2',
            'https://eternityinsights.com/industry-news/?page=2' => '/industry-news?page=2',
        ];
        foreach ($cases as $url => $expected) {
            $request = Request::create($url);
            $this->assertSame(CanonicalUrl::ORIGIN.$expected, CanonicalUrl::forRequest($request));
            $this->app->instance('request', $request);
            $this->assertStringContainsString('href="'.e(CanonicalUrl::ORIGIN.$expected).'"', view('include.catalogue-meta')->render());
        }
    }
}
