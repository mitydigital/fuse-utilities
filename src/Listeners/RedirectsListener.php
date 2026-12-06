<?php

namespace MityDigital\FuseUtilities\Listeners;

use Illuminate\Events\Dispatcher;
use MityDigital\FuseUtilities\Support\RedirectHits;
use MityDigital\FuseUtilities\Support\Redirects;
use MityDigital\FuseUtilities\Support\RedirectTracker;
use Statamic\Events\CollectionTreeSaved;
use Statamic\Events\CollectionTreeSaving;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntrySaving;

class RedirectsListener
{
    public function __construct(
        protected Redirects $redirects,
        protected RedirectTracker $tracker,
        protected RedirectHits $hits,
    ) {}

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            EntrySaving::class => 'entrySaving',
            EntrySaved::class => 'entrySaved',
            CollectionTreeSaving::class => 'treeSaving',
            CollectionTreeSaved::class => 'treeSaved',
            EntryDeleted::class => 'entryDeleted',
            EntryBlueprintFound::class => 'blueprintFound',
        ];
    }

    public function entrySaving(EntrySaving $event): void
    {
        if ($this->redirects->isRedirect($event->entry)) {
            return;
        }

        $this->tracker->before($event->entry, $event->entry->collection());
    }

    public function entrySaved(EntrySaved $event): void
    {
        $this->tracker->afterEntry($event->entry);
    }

    public function treeSaving(CollectionTreeSaving $event): void
    {
        $this->tracker->before($event->tree, $event->tree->collection());
    }

    public function treeSaved(CollectionTreeSaved $event): void
    {
        $this->tracker->afterTree($event->tree);
    }

    public function entryDeleted(EntryDeleted $event): void
    {
        if ($this->redirects->isRedirect($event->entry)) {
            $this->hits->forget($event->entry->id());

            return;
        }

        if ($this->redirects->isInstalled()) {
            $this->redirects->unpublishForEntry($event->entry->id());
        }
    }

    /**
     * Hit counts are computed values, so they are only added to the blueprint when they are counted.
     */
    public function blueprintFound(EntryBlueprintFound $event): void
    {
        if (! $this->hits->isEnabled()
            || $event->blueprint->namespace() !== 'collections.'.$this->redirects->collectionHandle()) {
            return;
        }

        $event->blueprint
            ->ensureField('hits', [
                'type' => 'integer',
                'display' => __('Hits'),
                'visibility' => 'computed',
                'listable' => true,
            ], 'sidebar')
            ->ensureField('last_hit_at', [
                'type' => 'text',
                'display' => __('Last hit'),
                'visibility' => 'computed',
                'listable' => true,
            ], 'sidebar');
    }
}
