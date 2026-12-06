<?php

use Illuminate\Support\Facades\Validator;
use MityDigital\FuseUtilities\Rules\IsRedirectSourceRule;
use MityDigital\FuseUtilities\Tests\Concerns\InteractsWithRedirects;
use Statamic\Facades\Fieldset;

uses(InteractsWithRedirects::class);

beforeEach(function () {
    $this->setUpRedirectsEnvironment();
    $this->makePagesCollection();
    $this->makePage('home');
    $this->installRedirects();
});

afterEach(function () {
    $this->tearDownRedirectsEnvironment();
});

function validateRedirectSource(mixed $source, ?string $destination = null, ?string $site = null): Illuminate\Contracts\Validation\Validator
{
    return Validator::make(
        ['source' => $source, 'redirect' => ['url' => $destination, 'status' => 301]],
        ['source' => [new IsRedirectSourceRule($site)]]
    );
}

it('passes with a site-relative path', function (string $source) {
    expect(validateRedirectSource($source, '/elsewhere')->passes())->toBeTrue();
})->with(['/old-page', '/parent/old-child', '/file.pdf']);

it('passes when blank', function () {
    expect(validateRedirectSource(null)->passes())->toBeTrue()
        ->and(validateRedirectSource('')->passes())->toBeTrue();
});

it('fails when the source is not a site-relative path', function (string $source) {
    $validator = validateRedirectSource($source, '/elsewhere');

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('source'))->toContain('must be a path that starts with a slash');
})->with([
    'no leading slash' => 'old-page',
    'trailing slash' => '/old-page/',
    'query string' => '/old-page?a=1',
    'fragment' => '/old-page#top',
    'absolute URL' => 'https://example.com/old-page',
    'protocol-relative URL' => '//example.com/old-page',
    'whitespace' => '/old page',
]);

it('fails when a published page lives at the source', function () {
    $this->makePage('about');

    $validator = validateRedirectSource('/about', '/elsewhere');

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('source'))->toBe('The source /about is a live page, so this redirect would never be followed.');
});

it('passes when only a draft lives at the source', function () {
    $this->makePage('about', published: false);

    expect(validateRedirectSource('/about', '/elsewhere')->passes())->toBeTrue();
});

it('only checks live pages in its own site', function () {
    $this->makePage('about');

    expect(validateRedirectSource('/about', '/elsewhere', 'fr')->passes())->toBeTrue();
});

it('fails when the redirect points to its own source', function (string $destination) {
    $validator = validateRedirectSource('/old-page', $destination);

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('source'))->toBe('The redirect cannot point to its own source.');
})->with(['/old-page', '/old-page/', 'http://localhost/old-page']);

it('fails when the redirect points to a draft that lives at its source', function () {
    $draft = $this->makePage('about', published: false);

    expect(validateRedirectSource('/about', 'entry::'.$draft->id())->fails())->toBeTrue();
});

function validateRedirectFields(array $values, ?string $id = null): Illuminate\Contracts\Validation\Validator
{
    $fields = Fieldset::find('fuse-utilities::redirect')->fields()->addValues($values);

    return Validator::make(
        $fields->preProcessValidatables()->values()->all(),
        $fields->validator()->withReplacements(['collection' => 'redirects', 'id' => $id, 'site' => 'default'])->rules()
    );
}

it('validates the redirect fieldset as the control panel does', function () {
    $this->makePage('about');

    expect(validateRedirectFields(['title' => '/old', 'redirect' => ['url' => '/new', 'status' => 301]])->passes())->toBeTrue()
        ->and(validateRedirectFields(['title' => '/about', 'redirect' => ['url' => '/new', 'status' => 301]])->errors()->first('title'))
        ->toBe('The source /about is a live page, so this redirect would never be followed.');
});

it('requires a unique source in the site, except for the redirect being edited', function () {
    $existing = $this->makeRedirect('/old', '/new');
    $values = ['title' => '/old', 'redirect' => ['url' => '/elsewhere', 'status' => 301]];

    expect(validateRedirectFields($values)->fails())->toBeTrue()
        ->and(validateRedirectFields($values, $existing->id())->passes())->toBeTrue();
});
