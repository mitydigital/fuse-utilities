<?php

use Illuminate\Support\Carbon;
use MityDigital\FuseUtilities\Support\RedirectHits;
use MityDigital\FuseUtilities\Tests\Concerns\InteractsWithRedirects;
use Statamic\Facades\Entry;
use Statamic\Facades\Fieldset;

uses(InteractsWithRedirects::class);

beforeEach(function () {
    $this->setUpRedirectsEnvironment();
    $this->hits = app(RedirectHits::class);
});

afterEach(function () {
    $this->tearDownRedirectsEnvironment();
});

it('counts hits and records when the last one happened', function () {
    $this->hits->record('one', Carbon::parse('2026-12-01 09:00:00'));
    $this->hits->record('one', Carbon::parse('2026-12-02 10:30:00'));
    $this->hits->record('two');

    expect($this->hits->get('one'))->toBe(['hits' => 2, 'last_hit_at' => '2026-12-02T10:30:00+00:00'])
        ->and($this->hits->get('two')['hits'])->toBe(1)
        ->and($this->hits->get('unknown'))->toBe(['hits' => 0, 'last_hit_at' => null]);
});

it('forgets a redirect', function () {
    $this->hits->record('one');
    $this->hits->record('two');

    $this->hits->forget('one');

    expect($this->hits->get('one')['hits'])->toBe(0)
        ->and($this->hits->get('two')['hits'])->toBe(1);
});

it('does not lose hits when they are recorded at the same time', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Needs pcntl to record hits from several processes.');
    }

    $children = [];

    foreach (range(1, 8) as $process) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            foreach (range(1, 25) as $hit) {
                $this->hits->record('busy');
            }

            exit(0);
        }

        $children[] = $pid;
    }

    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
    }

    expect($this->hits->get('busy')['hits'])->toBe(200);
});

it('writes nothing when hits are off', function () {
    config(['fuse-utilities.redirects.hits.enabled' => false]);

    $this->hits->record('one');

    expect(file_exists($this->hits->path()))->toBeFalse();
});

describe('in the control panel', function () {
    beforeEach(function () {
        $this->makePagesCollection();
        $this->installRedirects();
    });

    it('shows hits as read-only computed fields', function () {
        $redirect = $this->makeRedirect('/old', '/new');
        $this->hits->record($redirect->id(), Carbon::parse('2026-12-02 10:30:00'));

        $redirect = Entry::find($redirect->id());
        $fields = $redirect->blueprint()->fields()->all();

        expect($redirect->hits)->toBe(1)
            ->and($redirect->last_hit_at)->toBe('2 Dec 2026, 10:30am')
            ->and($fields->get('hits')->visibility())->toBe('computed')
            ->and($fields->get('last_hit_at')->visibility())->toBe('computed');
    });

    it('does not show hits when they are off', function () {
        config(['fuse-utilities.redirects.hits.enabled' => false]);

        $redirect = $this->makeRedirect('/old', '/new');

        expect(Entry::find($redirect->id())->blueprint()->hasField('hits'))->toBeFalse();
    });

    it('keeps the count when the redirect is edited', function () {
        $redirect = $this->makeRedirect('/old', '/new');
        $this->hits->record($redirect->id());

        Entry::find($redirect->id())->set('title', '/older')->save();

        expect($this->hits->get($redirect->id())['hits'])->toBe(1);
    });

    it('does not save hits with the redirect', function () {
        $redirect = $this->makeRedirect('/old', '/new');
        $this->hits->record($redirect->id());

        Entry::find($redirect->id())->save();

        expect(Entry::find($redirect->id())->data()->has('hits'))->toBeFalse()
            ->and(Fieldset::find('fuse-utilities::redirect')->fields()->all()->has('hits'))->toBeFalse();
    });
});
