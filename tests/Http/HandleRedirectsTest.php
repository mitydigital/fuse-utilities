<?php

use MityDigital\FuseUtilities\Support\RedirectHits;
use MityDigital\FuseUtilities\Tests\Concerns\InteractsWithRedirects;
use Statamic\Facades\Entry;
use Statamic\Testing\Concerns\FakesViews;

uses(InteractsWithRedirects::class, FakesViews::class);

beforeEach(function () {
    $this->setUpRedirectsEnvironment();
    $this->makePagesCollection();
    $this->makePage('home');
});

afterEach(function () {
    $this->tearDownRedirectsEnvironment();
});

it('does nothing when redirects are not installed', function () {
    $this->get('/old-page')->assertNotFound();
});

describe('when redirects are installed', function () {
    beforeEach(function () {
        $this->installRedirects();
    });

    it('follows a redirect to a URL with its status', function (int $status) {
        $this->makeRedirect('/old-page', '/new-page', status: $status);

        $this->get('/old-page')->assertRedirect('http://localhost/new-page')->assertStatus($status);
    })->with([301, 302]);

    it('follows a redirect to an entry', function () {
        $page = $this->makePage('about');
        $this->makeRedirect('/old-about', 'entry::'.$page->id());

        $this->get('/old-about')->assertRedirect('http://localhost/about')->assertStatus(301);
    });

    it('matches the source with a trailing slash and keeps the query string', function () {
        $this->makeRedirect('/old-page', '/new-page');

        $this->get('/old-page/?utm_source=email')->assertRedirect('http://localhost/new-page?utm_source=email');
    });

    it('lets a live page win over a redirect', function () {
        $this->withFakeViews();
        $this->viewShouldReturnRaw('layout', '{{ template_content }}');
        $this->viewShouldReturnRaw('default', 'The about page');
        $this->makePage('about');
        $this->makeRedirect('/about', '/elsewhere');

        $this->get('/about')->assertOk()->assertSee('The about page');
    });

    it('ignores an unpublished redirect', function () {
        $this->makeRedirect('/old-page', '/new-page', published: false);

        $this->get('/old-page')->assertNotFound();
    });

    it('returns not found when the destination entry no longer exists or is not published', function () {
        $draft = $this->makePage('draft', published: false);
        $this->makeRedirect('/old-draft', 'entry::'.$draft->id());
        $this->makeRedirect('/old-missing', 'entry::missing');

        $this->get('/old-draft')->assertNotFound();
        $this->get('/old-missing')->assertNotFound();
    });

    it('does not redirect to the same URL', function () {
        $this->makeRedirect('/loop', '/loop/');

        $this->get('/loop')->assertNotFound();
    });

    it('only follows redirects for GET and HEAD requests', function () {
        $this->makeRedirect('/old-page', '/new-page');

        $this->post('/old-page')->assertStatus(404);
    });

    it('goes straight to the current URL of an entry that was renamed more than once', function () {
        $page = $this->makePage('one');
        $page->slug('two')->save();
        Entry::find($page->id())->slug('three')->save();

        $this->get('/one')->assertRedirect('http://localhost/three');
        $this->get('/two')->assertRedirect('http://localhost/three');
    });

    it('records a hit', function () {
        $redirect = $this->makeRedirect('/old-page', '/new-page');

        $this->get('/old-page');
        $this->get('/old-page');

        $hits = app(RedirectHits::class)->get($redirect->id());

        expect($hits['hits'])->toBe(2)
            ->and($hits['last_hit_at'])->not->toBeNull();
    });

    it('records nothing when hits are off', function () {
        config(['fuse-utilities.redirects.hits.enabled' => false]);
        $this->makeRedirect('/old-page', '/new-page');

        $this->get('/old-page')->assertRedirect('http://localhost/new-page');

        expect(file_exists(config('fuse-utilities.redirects.hits.path')))->toBeFalse();
    });
});
