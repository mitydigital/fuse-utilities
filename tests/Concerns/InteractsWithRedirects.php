<?php

namespace MityDigital\FuseUtilities\Tests\Concerns;

use Illuminate\Support\Facades\File;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

/**
 * Builds what the Starter Kit provides in a host site: a structured, routable pages collection and,
 * when installed, a redirects collection set up by the install command.
 */
trait InteractsWithRedirects
{
    use PreventsSavingStacheItemsToDisk;

    protected string $redirectsTemporaryDirectory;

    protected function setUpRedirectsEnvironment(): void
    {
        $this->redirectsTemporaryDirectory = sys_get_temp_dir().'/fuse-utilities-redirects-'.uniqid();

        File::ensureDirectoryExists($this->redirectsTemporaryDirectory.'/blueprints');
        Blueprint::setDirectory($this->redirectsTemporaryDirectory.'/blueprints');

        config(['fuse-utilities.redirects.hits.path' => $this->redirectsTemporaryDirectory.'/redirect-hits.json']);
    }

    protected function tearDownRedirectsEnvironment(): void
    {
        File::deleteDirectory($this->redirectsTemporaryDirectory);
    }

    /**
     * @param  array<string, string>  $sites  Site handle => URL
     */
    protected function useSites(array $sites): void
    {
        config(['statamic.editions.pro' => true, 'statamic.system.multisite' => count($sites) > 1]);

        Site::setSites(collect($sites)->map(fn (string $url, string $handle) => [
            'name' => ucfirst($handle),
            'url' => $url,
            'locale' => $handle === 'default' ? 'en_US' : $handle,
        ])->all());
    }

    protected function installRedirects(): void
    {
        $this->artisan('fuse:install-redirects')->assertSuccessful();
    }

    /**
     * @param  array<int, string>  $sites
     */
    protected function makePagesCollection(string $handle = 'pages', array $sites = ['default']): void
    {
        Collection::make($handle)
            ->routes('{parent_uri}/{slug}')
            ->structureContents(['root' => true])
            ->sites($sites)
            ->save();
    }

    protected function makePage(
        string $slug,
        ?EntryContract $parent = null,
        bool $published = true,
        string $collection = 'pages',
        string $site = 'default',
    ): EntryContract {
        $entry = Entry::make()
            ->collection($collection)
            ->locale($site)
            ->slug($slug)
            ->published($published)
            ->data(['title' => ucfirst($slug)]);

        $entry->save();

        Collection::findByHandle($collection)->structure()->in($site)->appendTo($parent?->id(), $entry)->save();

        return Entry::find($entry->id());
    }

    protected function makeRedirect(
        string $source,
        string $destination,
        ?string $sourceEntry = null,
        bool $published = true,
        string $site = 'default',
        int $status = 301,
    ): EntryContract {
        $redirect = Entry::make()
            ->collection('redirects')
            ->locale($site)
            ->published($published)
            ->data(array_filter([
                'title' => $source,
                'redirect' => ['url' => $destination, 'status' => $status],
                'source_entry' => $sourceEntry,
            ]));

        $redirect->save();

        return $redirect;
    }

    /**
     * @return \Illuminate\Support\Collection<int, EntryContract>
     */
    protected function redirects(string $site = 'default'): \Illuminate\Support\Collection
    {
        return Entry::query()->where('collection', 'redirects')->where('site', $site)->get();
    }

    protected function redirectFrom(string $source, string $site = 'default'): ?EntryContract
    {
        return $this->redirects($site)->first(fn (EntryContract $redirect) => $redirect->get('title') === $source);
    }
}
