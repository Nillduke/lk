<?php
namespace Tests\Feature;

use Tests\TestCase;

class RobotsCanonicalTest extends TestCase
{
    public function test_preferred_robots_keeps_crawler_preferences_and_sitemap(): void
    {
        $response = $this->get('https://www.eternityinsights.com/robots.txt');
        $response->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $response->assertSee('Content-Signal: search=yes,ai-train=no,use=reference', false);
        $content = str_replace("\r\n", "\n", $response->getContent());
        $this->assertStringContainsString("User-agent: GPTBot\nDisallow: /", $content);
        $this->assertStringContainsString("User-agent: Google-Extended\nDisallow: /", $content);
        $response->assertSee('Sitemap: https://www.eternityinsights.com/sitemap.xml', false);
        $this->assertStringNotContainsString('User-agent: Googlebot', $response->getContent());
        $this->assertStringNotContainsString('{{SITEMAP_URL}}', $response->getContent());
    }

    public function test_origin_redirects_non_www_robots_with_query_preserved(): void
    {
        foreach (['http', 'https'] as $scheme) {
            $this->get($scheme.'://eternityinsights.com/robots.txt?verify=1')
                ->assertStatus(301)->assertRedirect('https://www.eternityinsights.com/robots.txt?verify=1');
        }
    }
}
