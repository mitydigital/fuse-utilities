<?php

use MityDigital\FuseUtilities\Support\RedirectHits;
use MityDigital\FuseUtilities\Tests\Concerns\InteractsWithRedirects;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\StaticCaching\Cacher;

uses(InteractsWithRedirects::class);

beforeEach(function () {
    $this->setUpRedirectsEnvironment();
    $this->makePagesCollection();
    $this->home = $this->makePage('home');
});

afterEach(function () {
    $this->tearDownRedirectsEnvironment();
});

describe('when redirects are not installed', function () {
    it('creates nothing when an entry is renamed', function () {
        $page = $this->makePage('about');

        $page->slug('about-us')->save();

        expect(Collection::findByHandle('redirects'))->toBeNull()
            ->and(Entry::query()->where('collection', 'redirects')->count())->toBe(0);
    });
});

describe('when redirects are installed', function () {
    beforeEach(function () {
        $this->installRedirects();
    });

    it('creates a redirect to the entry when its slug changes', function () {
        $page = $this->makePage('about');

        $page->slug('about-us')->save();

        $redirect = $this->redirectFrom('/about');

        expect($redirect)->not->toBeNull()
            ->and($redirect->get('redirect')['url'])->toBe('entry::'.$page->id())
            ->and($redirect->get('source_entry'))->toBe($page->id())
            ->and($redirect->get('title'))->toBe('/about')
            ->and($redirect->published())->toBeTrue()
            ->and($this->redirects())->toHaveCount(1);
    });

    it('creates redirects for child pages when a parent is renamed', function () {
        $parent = $this->makePage('parent');
        $child = $this->makePage('child', $parent);

        $parent->slug('new-parent')->save();

        expect(Entry::find($child->id())->uri())->toBe('/new-parent/child')
            ->and($this->redirectFrom('/parent')->get('redirect')['url'])->toBe('entry::'.$parent->id())
            ->and($this->redirectFrom('/parent/child')->get('redirect')['url'])->toBe('entry::'.$child->id());
    });

    it('creates redirects when a page is moved to a new parent in the tree', function () {
        $first = $this->makePage('first');
        $second = $this->makePage('second');
        $child = $this->makePage('child', $first);

        Collection::findByHandle('pages')->structure()->in('default')->move($child->id(), $second->id())->save();

        expect(Entry::find($child->id())->uri())->toBe('/second/child')
            ->and($this->redirectFrom('/first/child')->get('redirect')['url'])->toBe('entry::'.$child->id());
    });

    it('creates redirects for a collection mounted on a renamed entry', function () {
        $blogPage = $this->makePage('blog');

        Collection::make('blog')->routes('{mount}/{slug}')->mount($blogPage->id())->save();
        $post = tap(Entry::make()->collection('blog')->slug('hello')->data(['title' => 'Hello']))->save();

        $blogPage->slug('news')->save();

        expect(Entry::find($post->id())->uri())->toBe('/news/hello')
            ->and($this->redirectFrom('/blog/hello')->get('redirect')['url'])->toBe('entry::'.$post->id());
    });

    it('deletes the automatic redirect when an entry moves back', function () {
        $page = $this->makePage('about');

        $page->slug('about-us')->save();
        Entry::find($page->id())->slug('about')->save();

        expect($this->redirectFrom('/about'))->toBeNull()
            ->and($this->redirectFrom('/about-us')->get('redirect')['url'])->toBe('entry::'.$page->id());
    });

    it('updates an automatic redirect instead of adding another', function () {
        $first = $this->makePage('first');
        $first->slug('first-moved')->save();
        $existing = $this->redirectFrom('/first');

        // A draft keeps the redirect, is then published, and later moves away from the path.
        $second = $this->makePage('first', published: false);
        Entry::find($second->id())->published(true)->save();
        Entry::find($second->id())->slug('second')->save();

        expect($this->redirects()->filter(fn ($redirect) => $redirect->get('title') === '/first'))->toHaveCount(1)
            ->and($this->redirectFrom('/first')->id())->toBe($existing->id())
            ->and($this->redirectFrom('/first')->get('redirect')['url'])->toBe('entry::'.$second->id())
            ->and($this->redirectFrom('/first')->get('source_entry'))->toBe($second->id());
    });

    it('keeps redirects that are pointed at the entry when it is renamed again', function () {
        $page = $this->makePage('one');

        $page->slug('two')->save();
        Entry::find($page->id())->slug('three')->save();

        expect($this->redirectFrom('/one')->get('redirect')['url'])->toBe('entry::'.$page->id())
            ->and($this->redirectFrom('/two')->get('redirect')['url'])->toBe('entry::'.$page->id());
    });

    it('deletes an automatic redirect when a published page takes its path', function () {
        $first = $this->makePage('first');
        $first->slug('first-moved')->save();

        $this->makePage('first');

        expect($this->redirectFrom('/first'))->toBeNull();
    });

    it('keeps an automatic redirect when a draft takes its path', function () {
        $first = $this->makePage('first');
        $first->slug('first-moved')->save();

        $this->makePage('first', published: false);

        expect($this->redirectFrom('/first'))->not->toBeNull();
    });

    it('never changes or deletes a manual redirect', function () {
        $manual = $this->makeRedirect('/about', '/somewhere-else');
        $page = $this->makePage('contact');

        $page->slug('about')->save();
        Entry::find($page->id())->slug('contact')->save();

        $redirect = $this->redirectFrom('/about');

        expect($redirect->id())->toBe($manual->id())
            ->and($redirect->get('redirect')['url'])->toBe('/somewhere-else')
            ->and($this->redirects())->toHaveCount(1);
    });

    it('does not create a redirect for an entry that was not published', function () {
        $page = $this->makePage('draft', published: false);

        $page->slug('draft-renamed')->save();

        expect($this->redirects())->toHaveCount(0);
    });

    it('does not create a redirect for an excluded collection', function () {
        config(['fuse-utilities.redirects.exclude_collections' => ['pages']]);
        $page = $this->makePage('about');

        $page->slug('about-us')->save();

        expect($this->redirects())->toHaveCount(0);
    });

    it('does not create a redirect when nothing about the URI changes', function () {
        $page = $this->makePage('about');

        $page->set('title', 'About us')->save();

        expect($this->redirects())->toHaveCount(0);
    });

    it('unpublishes redirects that point to a deleted entry', function () {
        $page = $this->makePage('about');
        $page->slug('about-us')->save();
        $manual = $this->makeRedirect('/team', 'entry::'.$page->id());

        Entry::find($page->id())->delete();

        expect($this->redirectFrom('/about')->published())->toBeFalse()
            ->and(Entry::find($manual->id())->published())->toBeFalse();
    });

    it('forgets the hits of a deleted redirect', function () {
        $redirect = $this->makeRedirect('/old', '/new');
        app(RedirectHits::class)->record($redirect->id());

        $redirect->delete();

        expect(app(RedirectHits::class)->get($redirect->id())['hits'])->toBe(0);
    });

    it('clears the old URL from the static cache', function () {
        config(['statamic.static_caching.strategy' => 'half']);
        $cacher = Mockery::mock(Cacher::class)->shouldIgnoreMissing();
        $cacher->shouldReceive('invalidateUrls')->once()->with(['http://localhost/about']);
        $this->app->instance(Cacher::class, $cacher);

        $page = $this->makePage('about');
        $page->slug('about-us')->save();
    });
});
