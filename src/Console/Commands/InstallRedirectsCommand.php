<?php

namespace MityDigital\FuseUtilities\Console\Commands;

use Illuminate\Console\Command;
use MityDigital\FuseUtilities\SearchFilters\ExcludeRedirectsFilter;
use MityDigital\FuseUtilities\Support\Redirects;
use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Site;

/**
 * Sets up redirects on a site that already uses this package. It is safe to run more than once:
 * it only creates what is missing, and never changes an existing collection or blueprint.
 */
class InstallRedirectsCommand extends Command
{
    public const string FIELDSET = 'fuse-utilities::redirect';

    protected $signature = 'fuse:install-redirects
                            {--collection= : The collection handle, when it is not the one in config/fuse-utilities.php}';

    protected $description = 'Create the redirects collection and blueprint used by Fuse Utilities redirects.';

    /**
     * @var array<int, string>
     */
    protected array $created = [];

    /**
     * @var array<int, string>
     */
    protected array $skipped = [];

    /**
     * @var array<int, string>
     */
    protected array $warnings = [];

    public function handle(Redirects $redirects): int
    {
        $this->created = $this->skipped = $this->warnings = [];

        $handle = $this->option('collection') ?: $redirects->collectionHandle();

        if ($collection = Collection::findByHandle($handle)) {
            if ($problems = $this->problems($collection)) {
                $this->components->error("The [{$handle}] collection already exists, but it cannot hold redirects. Nothing was changed.");
                $this->components->bulletList($problems);
                $this->line('  Change these in the control panel or in content/collections/'.$handle.'.yaml, or delete the collection if it has no entries, then run this command again.');

                return self::FAILURE;
            }

            $this->skipped[] = "Collection [{$handle}] already exists.";
            $this->checkSites($collection);
        } else {
            $collection = $this->createCollection($handle);
            $this->created[] = "Collection [{$handle}] in content/collections/{$handle}.yaml";
        }

        $this->ensureBlueprint($collection);
        $this->checkConfig($handle, $redirects);
        $this->checkSearch($handle);
        $this->checkStaticCaching();

        $this->summarise();

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    protected function problems(CollectionContract $collection): array
    {
        $problems = [];

        if ($collection->routes()->filter()->isNotEmpty()) {
            $problems[] = 'It has a route. Redirects must not be pages: remove the route.';
        }

        if ($collection->hasStructure()) {
            $problems[] = 'It is structured (it has a tree). Remove the structure: each redirect holds its full path.';
        }

        if ($collection->requiresSlugs()) {
            $problems[] = 'It requires slugs. Turn off "Require Slugs".';
        }

        if ($collection->titleFormats()->filter()->isNotEmpty()) {
            $problems[] = 'Its titles are generated from a title format. Remove the title format: the title holds the source path.';
        }

        return $problems;
    }

    protected function createCollection(string $handle): CollectionContract
    {
        $collection = Collection::make($handle)
            ->title('Redirects')
            ->icon('arrow-up-right')
            ->routes(null)
            ->requiresSlugs(false)
            ->revisionsEnabled(false)
            ->propagate(false);

        if (Site::multiEnabled()) {
            $collection->sites(Site::all()->keys()->all());
        }

        $collection->save();

        return $collection;
    }

    protected function checkSites(CollectionContract $collection): void
    {
        if (! Site::multiEnabled()) {
            return;
        }

        $missing = Site::all()->keys()->diff($collection->sites());

        if ($missing->isNotEmpty()) {
            $this->warnings[] = 'The collection is not enabled for these sites, so they cannot have redirects: '.$missing->implode(', ').'.';
        }
    }

    protected function ensureBlueprint(CollectionContract $collection): void
    {
        $blueprints = Blueprint::in('collections/'.$collection->handle());

        if ($blueprints->isEmpty()) {
            Blueprint::make('redirect')
                ->setNamespace('collections.'.$collection->handle())
                ->setContents([
                    'title' => 'Redirect',
                    'tabs' => [
                        'main' => [
                            'display' => 'Main',
                            'sections' => [
                                ['fields' => [['import' => self::FIELDSET]]],
                            ],
                        ],
                    ],
                ])
                ->save();

            $this->created[] = "Blueprint in resources/blueprints/collections/{$collection->handle()}/redirect.yaml";

            return;
        }

        $importsFieldset = $blueprints->contains(
            fn ($blueprint) => str_contains(json_encode($blueprint->contents()), '"import":"'.self::FIELDSET.'"')
        );

        if ($importsFieldset) {
            $this->skipped[] = 'Blueprint already imports '.self::FIELDSET.'.';

            return;
        }

        $this->warnings[] = 'The collection has a blueprint that does not import the '.self::FIELDSET.' fieldset, '
            .'so redirects cannot be followed. Import it into the blueprint (it was not overwritten).';
    }

    protected function checkConfig(string $handle, Redirects $redirects): void
    {
        if ($handle === $redirects->collectionHandle()) {
            return;
        }

        $this->warnings[] = "Set 'redirects.collection' to '{$handle}' in config/fuse-utilities.php "
            .'(php artisan vendor:publish --tag=fuse-utilities-config), otherwise redirects stay off.';
    }

    protected function checkSearch(string $handle): void
    {
        foreach ((array) config('statamic.search.indexes', []) as $name => $index) {
            if (! empty($index['filter'])) {
                continue;
            }

            $searchables = (array) ($index['searchables'] ?? []);

            if (array_intersect($searchables, ['all', 'content', 'collection:*', "collection:{$handle}"]) !== []) {
                $this->warnings[] = "The [{$name}] search index includes redirect entries. If they should not appear in "
                    ."its results, add 'filter' => \\".ExcludeRedirectsFilter::class.'::class to the index in config/statamic/search.php.';
            }
        }
    }

    protected function checkStaticCaching(): void
    {
        if (config('statamic.static_caching.strategy')) {
            $this->skipped[] = 'Static caching is on: the old URL of a renamed or moved page is cleared from the static cache.';
        }
    }

    protected function summarise(): void
    {
        foreach ($this->created as $line) {
            $this->components->task('Created '.$line);
        }

        foreach ($this->skipped as $line) {
            $this->components->info($line);
        }

        foreach ($this->warnings as $line) {
            $this->components->warn($line);
        }

        if ($this->created !== []) {
            $this->components->info('Redirects are ready. Commit the new files.');
        }
    }
}
