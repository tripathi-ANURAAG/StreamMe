<?php

namespace Tests\Feature;

use Dom\HTMLDocument;
use Tests\TestCase;

class WebPagesTest extends TestCase
{
    public function test_health_and_https_links_behind_a_hosted_proxy(): void
    {
        $this->get('/up')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.2.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443'])
            ->get('http://streamme.example.test/login')->assertOk()
            ->assertSee('https://streamme.example.test/assets/css/streamme.css', false)
            ->assertSee('https://streamme.example.test/assets/js/auth.js', false)
            ->assertSee('https://streamme.example.test/otp/login', false);
    }

    public function test_rendered_pages_use_local_assets_working_icons_and_csrf_fields(): void
    {
        $owner = $this->creator('band');
        $member = $this->creator('viewer');
        $video = $this->video($owner);
        $clip = $this->video($member);
        $video->comments()->create(['user_id' => $member->id, 'body' => 'Great set']);
        $member->notifications()->create(['video_id' => $video->id]);
        $member->watchHistories()->create(['video_id' => $video->id]);
        $member->channels()->create(['name' => 'Extra', 'handle' => 'extra', 'slug' => 'extra']);
        $list = $member->playlists()->create(['title' => 'Shows', 'channel_id' => $member->channel_id]);
        $list->videos()->attach($video);
        $this->checkPages(['/login', '/register', '/forgot-password', '/terms', '/privacy']);
        $this->actingAs($member);
        $this->checkPages([
            '/', '/search?q=band', '/channel/band', "/watch/$video->public_id",
            '/upload', '/history', '/downloads', '/subscriptions', '/liked', '/notifications', '/profile', '/playlists',
            "/playlists/$list->id", '/channels', '/channels/create', '/settings/channel',
            '/studio', '/studio/analytics', '/studio/videos',
            "/studio/videos/$clip->id", "/studio/videos/$clip->id/edit", "/watch/$video->public_id",
            '/channel/viewer?tab=playlists', '/channel/band?tab=about',
        ]);
    }

    private function checkPages(array $paths): void
    {
        $sprite = file_get_contents(public_path('assets/icons.svg'));
        $assets = [];
        foreach ($paths as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR);
            $token = $dom->querySelector('meta[name="csrf-token"]')?->getAttribute('content');
            $this->assertNotEmpty($token, $path);
            foreach ($dom->querySelectorAll('form') as $form) {
                if (strtolower($form->getAttribute('method') ?? 'get') !== 'get') {
                    $this->assertSame($token, $form->querySelector('input[name="_token"]')?->getAttribute('value'), $path);
                }
            }
            foreach ($dom->querySelectorAll('script[src],link[href],img[src],use[href]') as $element) {
                $uri = $element->getAttribute('src') ?? $element->getAttribute('href');
                $file = parse_url($uri, PHP_URL_PATH);
                if (str_starts_with($file, '/assets/')) {
                    $assets[$file] = true;
                    if ($fragment = parse_url($uri, PHP_URL_FRAGMENT)) {
                        $this->assertStringContainsString('id="'.$fragment.'"', $sprite, $path);
                    }
                }
            }
        }
        $this->assertArrayHasKey('/assets/css/streamme.css', $assets);
        $this->assertArrayHasKey(auth()->check() ? '/assets/js/streamme.js' : '/assets/js/auth.js', $assets);
        foreach (array_keys($assets) as $file) {
            $this->assertFileIsReadable(public_path(ltrim($file, '/')));
            $this->assertGreaterThan(0, filesize(public_path(ltrim($file, '/'))));
        }
    }

    public function test_mutations_require_a_valid_session_token_for_cross_site_requests(): void
    {
        $video = $this->video($this->creator('band'));
        $this->actingAs($this->creator('viewer'));
        $path = "/watch/$video->public_id/comments";
        // Exercise the real middleware, which normally bypasses CSRF checks in tests.
        $this->app->instance('env', 'local');
        try {
            $this->postJson($path, ['body' => 'Missing token'], ['Sec-Fetch-Site' => 'cross-site'])->assertStatus(419);
            $this->assertDatabaseCount('comments', 0);
            $page = $this->get("/watch/$video->public_id")->assertOk();
            $form = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
            $token = $form->querySelector('form.comment-form input[name="_token"]')->getAttribute('value');
            $cookie = config('session.cookie');
            $this->withCookie($cookie, $page->getCookie($cookie)->getValue());
            $this->post($path, ['_token' => $token, 'body' => 'Signed request'])->assertRedirect();
            $this->assertDatabaseCount('comments', 1);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
