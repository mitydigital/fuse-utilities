<?php

use MityDigital\FuseUtilities\Tests\Concerns\InteractsWithRedirects;

uses(InteractsWithRedirects::class);

beforeEach(function () {
    $this->setUpRedirectsEnvironment();
    $this->useSites(['default' => 'http://localhost/', 'fr' => 'http://localhost/fr/']);
    $this->makePagesCollection(sites: ['default', 'fr']);
    $this->makePage('home');
    $this->makePage('home', site: 'fr');
    $this->installRedirects();
});

afterEach(function () {
    $this->tearDownRedirectsEnvironment();
});

it('creates the redirect in the site of the entry that moved', function () {
    $page = $this->makePage('apropos', site: 'fr');

    $page->slug('a-propos')->save();

    expect($this->redirectFrom('/apropos', 'fr'))->not->toBeNull()
        ->and($this->redirectFrom('/apropos'))->toBeNull();
});

it('follows a redirect only in its own site', function () {
    $page = $this->makePage('apropos', site: 'fr');
    $page->slug('a-propos')->save();

    $this->get('/fr/apropos')->assertRedirect('http://localhost/fr/a-propos');
    $this->get('/apropos')->assertNotFound();
});
