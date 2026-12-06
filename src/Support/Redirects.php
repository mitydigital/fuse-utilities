<?php

namespace MityDigital\FuseUtilities\Support;

use Illuminate\Support\Collection as LaravelCollection;
use Illuminate\Support\Str;
use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\URL;

class Redirects
{
    public const array STATUSES = [301, 302];

    /**
     * The source path is stored in the entry's title (displayed as "Source"), so the control panel listing,
     * links and search all use it without a second column.
     */
    public const string SOURCE_FIELD = 'title';

    /**
     * The handle of the collection that holds redirects.
     */
    public function collectionHandle(): string
    {
        return (string) config('fuse-utilities.redirects.collection', 'redirects');
    }

    public function collection(): ?CollectionContract
    {
        return Collection::findByHandle($this->collectionHandle());
    }

    /**
     * Redirects are off until the redirects collection exists.
     */
    public function isInstalled(): bool
    {
        return $this->collection() !== null;
    }

    public function isRedirect(EntryContract $entry): bool
    {
        return $entry->collectionHandle() === $this->collectionHandle();
    }

    /**
     * Whether renaming or moving an entry in this collection creates a redirect.
     */
    public function tracksCollection(CollectionContract $collection): bool
    {
        if ($collection->handle() === $this->collectionHandle()) {
            return false;
        }

        if (in_array($collection->handle(), (array) config('fuse-utilities.redirects.exclude_collections', []), true)) {
            return false;
        }

        return $collection->routes()->filter()->isNotEmpty();
    }

    /**
     * Normalise a request path for matching: decoded, with a leading slash and no trailing slash.
     */
    public function normalisePath(string $path): string
    {
        $path = rawurldecode(Str::before(Str::before($path, '?'), '#'));

        return '/'.trim($path, '/');
    }

    /**
     * A source must be a site-relative path: a leading slash, no trailing slash, query string, fragment or domain.
     */
    public function isValidSourcePath(string $path): bool
    {
        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return false;
        }

        if ($path !== '/' && str_ends_with($path, '/')) {
            return false;
        }

        return ! preg_match('/[\s?#]/', $path);
    }

    /**
     * The published entry that lives at the path in the site, if there is one.
     */
    public function liveEntryAt(string $path, string $site): ?EntryContract
    {
        $entry = Entry::findByUri($path, $site);

        if (! $entry || ! $entry->published() || $this->isRedirect($entry)) {
            return null;
        }

        return $entry;
    }

    /**
     * The published redirect for the path in the site.
     */
    public function find(string $path, string $site): ?EntryContract
    {
        return $this->query($path, $site)
            ->first(fn (EntryContract $redirect) => $redirect->published());
    }

    /**
     * The absolute URL a redirect points to, or null when its destination no longer exists.
     */
    public function destinationUrl(EntryContract $redirect): ?string
    {
        $value = $this->destinationValue($redirect);

        if (blank($value)) {
            return null;
        }

        if (str_starts_with($value, 'entry::')) {
            $entry = Entry::find(Str::after($value, 'entry::'));

            return $entry?->published() ? $entry->absoluteUrl() : null;
        }

        if (str_contains($value, '::')) {
            return null;
        }

        return URL::makeAbsolute($value);
    }

    /**
     * The site-relative path a link value points to in the site, when it points inside that site.
     */
    public function destinationPath(?string $value, string $site): ?string
    {
        if (blank($value)) {
            return null;
        }

        if (str_starts_with($value, 'entry::')) {
            $entry = Entry::find(Str::after($value, 'entry::'));

            return $entry && $entry->locale() === $site && $entry->uri() !== null
                ? $this->normalisePath($entry->uri())
                : null;
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return $this->normalisePath($value);
        }

        $siteModel = Site::get($site);

        if ($siteModel && Str::startsWith($value, rtrim($siteModel->absoluteUrl(), '/').'/')) {
            return $this->normalisePath($siteModel->relativePath($value));
        }

        return null;
    }

    public function status(EntryContract $redirect): int
    {
        $status = (int) ($this->redirectData($redirect)['status'] ?? 301);

        return in_array($status, self::STATUSES, true) ? $status : 301;
    }

    /**
     * Automatic redirects were created when an entry moved, and record the entry they came from.
     */
    public function isAutomatic(EntryContract $redirect): bool
    {
        return filled($this->sourceEntryId($redirect));
    }

    /**
     * Create or update the automatic redirect for an entry that moved from one path to another.
     * A manual redirect with the same source is never changed.
     */
    public function recordMove(string $from, string $to, string $site, string $entryId): void
    {
        $existing = $this->query($from, $site);

        if ($existing->contains(fn (EntryContract $redirect) => ! $this->isAutomatic($redirect))) {
            return;
        }

        $destination = 'entry::'.$entryId;
        $redirect = $existing->first();

        if ($redirect
            && $redirect->published()
            && $this->destinationValue($redirect) === $destination
            && $this->sourceEntryId($redirect) === $entryId) {
            return;
        }

        $redirect ??= Entry::make()
            ->collection($this->collectionHandle())
            ->locale($site)
            ->set(self::SOURCE_FIELD, $from)
            ->set('redirect', ['url' => $destination, 'status' => 301]);

        $redirect
            ->set('redirect', array_merge($this->redirectData($redirect), ['url' => $destination]))
            ->set('source_entry', $entryId)
            ->set('note', trans('fuse-utilities::strings.redirect_note_moved', ['from' => $from, 'to' => $to]))
            ->published(true)
            ->save();
    }

    /**
     * Delete the automatic redirects from a path an entry now lives at.
     * They are always deleted when they came from the same entry (it moved back), and otherwise
     * only when the entry is published, so a draft does not take over a redirect that still works.
     */
    public function releasePath(string $path, string $site, string $entryId, bool $isPublished): void
    {
        $this->query($path, $site)
            ->filter(fn (EntryContract $redirect) => $this->isAutomatic($redirect))
            ->filter(fn (EntryContract $redirect) => $isPublished || $this->sourceEntryId($redirect) === $entryId)
            ->each(fn (EntryContract $redirect) => $redirect->delete());
    }

    /**
     * Unpublish every redirect that points to a deleted entry, so an editor can point it elsewhere.
     */
    public function unpublishForEntry(string $entryId): void
    {
        Entry::query()
            ->where('collection', $this->collectionHandle())
            ->get()
            ->filter(fn (EntryContract $redirect) => $redirect->published())
            ->filter(fn (EntryContract $redirect) => $this->destinationValue($redirect) === 'entry::'.$entryId)
            ->each(fn (EntryContract $redirect) => $redirect->published(false)->save());
    }

    /**
     * @return LaravelCollection<int, EntryContract>
     */
    protected function query(string $path, string $site): LaravelCollection
    {
        return Entry::query()
            ->where('collection', $this->collectionHandle())
            ->where('site', $site)
            ->where(self::SOURCE_FIELD, $path)
            ->get();
    }

    /**
     * @return array{url?: string|null, status?: int|string|null}
     */
    protected function redirectData(EntryContract $redirect): array
    {
        return (array) ($redirect->get('redirect') ?? []);
    }

    protected function destinationValue(EntryContract $redirect): ?string
    {
        $value = $this->redirectData($redirect)['url'] ?? null;

        return is_string($value) ? $value : null;
    }

    protected function sourceEntryId(EntryContract $redirect): ?string
    {
        $value = $redirect->get('source_entry');

        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
