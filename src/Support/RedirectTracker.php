<?php

namespace MityDigital\FuseUtilities\Support;

use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Contracts\Structures\CollectionTree;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\StaticCaching\Cacher;

/**
 * Records entry URIs before a save and compares them afterwards, so every entry whose URI changed
 * (the saved entry, its child pages, and collections mounted on its collection) gets a redirect.
 */
class RedirectTracker
{
    /**
     * @var array<int, array<string, array{uri: array<string, ?string>, published: array<string, bool>, site: array<string, string>}>>
     */
    protected array $snapshots = [];

    public function __construct(protected Redirects $redirects) {}

    /**
     * Record the URIs of the collection (and the collections mounted on it) before it changes.
     */
    public function before(object $subject, CollectionContract $collection): void
    {
        $handles = $this->watchedCollections($collection);

        if ($handles === []) {
            return;
        }

        $this->snapshots[spl_object_id($subject)] = collect($handles)
            ->mapWithKeys(fn (string $handle) => [$handle => $this->indexes($handle)])
            ->all();
    }

    /**
     * After an entry is saved: refresh the URIs of the entry, its child pages, and collections mounted on them.
     */
    public function afterEntry(EntryContract $entry): void
    {
        if (! $this->hasSnapshot($entry)) {
            return;
        }

        $ids = collect([$entry->id()])
            ->merge($entry->page()?->flattenedPages()->pluck('id') ?? [])
            ->filter()
            ->values()
            ->all();

        $refresh = [$entry->collectionHandle() => $ids];

        foreach (array_keys($this->snapshots[spl_object_id($entry)]) as $handle) {
            if ($handle !== $entry->collectionHandle()
                && in_array(Collection::findByHandle($handle)?->mount()?->id(), $ids, true)) {
                $refresh[$handle] = null;
            }
        }

        $this->after($entry, $refresh);
    }

    /**
     * After a tree is saved: refresh the URIs of its collection and the collections mounted on it.
     */
    public function afterTree(CollectionTree $tree): void
    {
        if (! $this->hasSnapshot($tree)) {
            return;
        }

        $refresh = collect(array_keys($this->snapshots[spl_object_id($tree)]))
            ->mapWithKeys(fn (string $handle) => [$handle => null])
            ->all();

        $this->after($tree, $refresh);
    }

    protected function hasSnapshot(object $subject): bool
    {
        return array_key_exists(spl_object_id($subject), $this->snapshots);
    }

    /**
     * Compare the URIs after the change, then create, update and delete redirects.
     *
     * @param  array<string, array<int, string>|null>  $refresh  Collection handle => entry IDs (null for all)
     */
    protected function after(object $subject, array $refresh): void
    {
        $key = spl_object_id($subject);
        $before = $this->snapshots[$key];
        unset($this->snapshots[$key]);

        $this->refreshUris($refresh);

        $movedUrls = [];

        foreach ($before as $handle => $old) {
            $new = $this->indexes($handle);

            foreach ($new['uri'] as $id => $uri) {
                $id = (string) $id;
                $previous = $old['uri'][$id] ?? null;

                if ($previous === $uri || $uri === null) {
                    continue;
                }

                $site = $new['site'][$id] ?? Site::default()->handle();

                $this->redirects->releasePath($uri, $site, $id, (bool) ($new['published'][$id] ?? false));

                if ($previous === null || ! ($old['published'][$id] ?? false)) {
                    continue;
                }

                $this->redirects->recordMove($previous, $uri, $site, $id);

                if ($siteModel = Site::get($site)) {
                    $movedUrls[] = rtrim($siteModel->absoluteUrl(), '/').$previous;
                }
            }
        }

        $this->invalidateStaticCache($movedUrls);
    }

    /**
     * The collection itself and any collection mounted on one of its entries, when they are tracked.
     *
     * @return array<int, string>
     */
    protected function watchedCollections(CollectionContract $collection): array
    {
        if (! $this->redirects->isInstalled()) {
            return [];
        }

        return Collection::all()
            ->filter(fn (CollectionContract $candidate) => $candidate->handle() === $collection->handle()
                || $candidate->mount()?->collectionHandle() === $collection->handle())
            ->filter(fn (CollectionContract $candidate) => $this->redirects->tracksCollection($candidate))
            ->map(fn (CollectionContract $candidate) => $candidate->handle())
            ->values()
            ->all();
    }

    /**
     * Statamic updates child page URIs while their old URIs are still in its Blink cache, so they can stay
     * stale until the parent is saved again. Recalculate them without the cache before comparing.
     *
     * @param  array<string, array<int, string>|null>  $refresh
     */
    protected function refreshUris(array $refresh): void
    {
        foreach ($refresh as $handle => $ids) {
            $collection = Collection::findByHandle($handle);

            if (! $collection) {
                continue;
            }

            Stache::store('entries')->store($handle)->withoutBlinkingEntryUris(function () use ($collection, $ids) {
                Blink::store('entry-uris')->flush();
                Blink::store('structure-uris')->flush();

                $collection->updateEntryUris($ids);
            });
        }
    }

    /**
     * @return array{uri: array<string, ?string>, published: array<string, bool>, site: array<string, string>}
     */
    protected function indexes(string $handle): array
    {
        $store = Stache::store('entries')->store($handle);

        return [
            'uri' => $store->index('uri')->items()->all(),
            'published' => $store->index('published')->items()->all(),
            'site' => $store->index('site')->items()->all(),
        ];
    }

    /**
     * Statamic clears an entry's new URL from the static cache, but not the URL it moved from.
     *
     * @param  array<int, string>  $urls
     */
    protected function invalidateStaticCache(array $urls): void
    {
        if ($urls === [] || ! config('statamic.static_caching.strategy')) {
            return;
        }

        app(Cacher::class)->invalidateUrls(array_values(array_unique($urls)));
    }
}
