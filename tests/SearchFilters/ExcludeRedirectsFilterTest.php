<?php

use MityDigital\FuseUtilities\SearchFilters\ExcludeRedirectsFilter;
use MityDigital\FuseUtilities\Tests\Concerns\InteractsWithRedirects;

uses(InteractsWithRedirects::class);

beforeEach(function () {
    $this->setUpRedirectsEnvironment();
    $this->makePagesCollection();
    $this->installRedirects();
});

afterEach(function () {
    $this->tearDownRedirectsEnvironment();
});

it('keeps pages and leaves out redirects', function () {
    $filter = app(ExcludeRedirectsFilter::class);

    expect($filter->handle($this->makePage('home')))->toBeTrue()
        ->and($filter->handle($this->makeRedirect('/old', '/new')))->toBeFalse();
});
