<?php

use MityDigital\FuseUtilities\Tests\Concerns\InteractsWithRedirects;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;

uses(InteractsWithRedirects::class);

beforeEach(function () {
    $this->setUpRedirectsEnvironment();
});

afterEach(function () {
    $this->tearDownRedirectsEnvironment();
});

it('creates the redirects collection and blueprint', function () {
    $this->artisan('fuse:install-redirects')
        ->expectsOutputToContain('Collection [redirects]')
        ->expectsOutputToContain('redirect.yaml')
        ->assertSuccessful();

    $collection = Collection::findByHandle('redirects');
    $blueprint = Blueprint::find('collections.redirects.redirect');

    expect($collection->routes()->filter())->toBeEmpty()
        ->and($collection->hasStructure())->toBeFalse()
        ->and($collection->requiresSlugs())->toBeFalse()
        ->and($collection->autoGeneratesTitles())->toBeFalse()
        ->and($collection->propagate())->toBeFalse()
        ->and($blueprint->contents()['tabs']['main']['sections'][0]['fields'][0])->toBe(['import' => 'fuse-utilities::redirect'])
        ->and($blueprint->field('title')->display())->toBe('Source');
});

it('enables the collection for every site', function () {
    $this->useSites(['default' => 'http://localhost/', 'fr' => 'http://localhost/fr/']);

    $this->artisan('fuse:install-redirects')->assertSuccessful();

    expect(Collection::findByHandle('redirects')->sites()->all())->toBe(['default', 'fr']);
});

it('changes nothing when it runs again', function () {
    $this->artisan('fuse:install-redirects')->assertSuccessful();
    $blueprint = Blueprint::find('collections.redirects.redirect');
    $blueprint->setContents(array_merge($blueprint->contents(), ['title' => 'Edited']))->save();

    $this->artisan('fuse:install-redirects')
        ->expectsOutputToContain('Collection [redirects] already exists.')
        ->expectsOutputToContain('Blueprint already imports fuse-utilities::redirect.')
        ->doesntExpectOutputToContain('Created')
        ->assertSuccessful();

    expect(Blueprint::find('collections.redirects.redirect')->title())->toBe('Edited');
});

it('stops without changes when the collection cannot hold redirects', function () {
    Collection::make('redirects')->routes('{parent_uri}/{slug}')->structureContents(['root' => false])->titleFormats('{source}')->save();

    $this->artisan('fuse:install-redirects')
        ->expectsOutputToContain('cannot hold redirects')
        ->expectsOutputToContain('It has a route')
        ->expectsOutputToContain('It is structured')
        ->expectsOutputToContain('It requires slugs')
        ->expectsOutputToContain('Its titles are generated from a title format')
        ->assertFailed();

    expect(Collection::findByHandle('redirects')->routes()->first())->toBe('{parent_uri}/{slug}')
        ->and(Blueprint::in('collections/redirects'))->toBeEmpty();
});

it('never overwrites a blueprint that does not import the fieldset', function () {
    Collection::make('redirects')->requiresSlugs(false)->save();
    Blueprint::make('link')->setNamespace('collections.redirects')->setContents([
        'tabs' => ['main' => ['sections' => [['fields' => [['handle' => 'title', 'field' => ['type' => 'text']]]]]]],
    ])->save();

    $this->artisan('fuse:install-redirects')
        ->expectsOutputToContain('does not import the fuse-utilities::redirect fieldset')
        ->assertSuccessful();

    expect(Blueprint::in('collections/redirects')->keys()->all())->toBe(['link'])
        ->and(Blueprint::find('collections.redirects.link')->hasField('redirect'))->toBeFalse();
});

it('warns when a search index includes redirect entries', function () {
    config(['statamic.search.indexes' => [
        'default' => ['driver' => 'local', 'searchables' => 'content'],
        'filtered' => ['driver' => 'local', 'searchables' => 'all', 'filter' => fn () => true],
        'blog' => ['driver' => 'local', 'searchables' => 'collection:blog'],
    ]]);

    $this->artisan('fuse:install-redirects')
        ->expectsOutputToContain('The [default] search index includes redirect entries')
        ->expectsOutputToContain('ExcludeRedirectsFilter::class')
        ->doesntExpectOutputToContain('The [filtered] search index')
        ->doesntExpectOutputToContain('The [blog] search index')
        ->assertSuccessful();
});

it('uses a custom collection handle and says which config to change', function () {
    $this->artisan('fuse:install-redirects', ['--collection' => 'old_urls'])
        ->expectsOutputToContain("Set 'redirects.collection' to 'old_urls'")
        ->assertSuccessful();

    expect(Collection::findByHandle('old_urls'))->not->toBeNull()
        ->and(Collection::findByHandle('redirects'))->toBeNull()
        ->and(Blueprint::find('collections.old_urls.redirect'))->not->toBeNull();
});
