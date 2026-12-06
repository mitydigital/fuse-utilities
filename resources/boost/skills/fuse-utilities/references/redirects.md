# Redirects

The package keeps old URLs working when an entry is renamed or moved, and lets editors add their own redirects.
Redirects are entries in a flat, non-routable collection (`redirects` by default). The package does nothing until that
collection exists.

## Setting up

Fuse Starter Kit sites ship with the collection. On an older site that already uses the package, run:

```shell
php please fuse:install-redirects
php please fuse:install-redirects --collection=old_urls
```

It creates `content/collections/redirects.yaml` (no route, no tree, slugs not required, no title
format, enabled for every site) and `resources/blueprints/collections/redirects/redirect.yaml`, which imports the
`fuse-utilities::redirect` fieldset. It is safe to run again: it only creates what is missing. It never changes an
existing collection or blueprint. If a collection with the handle exists but has a route, a tree, required slugs or a
title format, it stops, lists the problems and changes nothing. It also warns about search indexes that would include
redirect entries. Commit the files it creates.

Configuration (`config/fuse-utilities.php`, `redirects` key):

| Key | Default | Purpose |
|---|---|---|
| `collection` | `redirects` | The redirects collection handle. Set it when the command used `--collection`. |
| `exclude_collections` | `[]` | Collections whose renamed or moved entries do not get a redirect. |
| `hits.enabled` | `true` | Count how often each redirect is followed. |
| `hits.path` | `storage/app/fuse-utilities/redirect-hits.json` | Where hits are stored. |

## Fields (`fuse-utilities::redirect`)

| Field | Holds |
|---|---|
| `title` (displayed as "Source") | The site-relative path to redirect from, such as `/about/old-page`. Unique per site, validated by `IsRedirectSourceRule`. It is the title so the control panel listing, links and search use it; read it with `Redirects::SOURCE_FIELD`. |
| `redirect.url` | The destination: a link (`entry::{id}`, a path or a URL). |
| `redirect.status` | `301` or `302`. |
| `note` | What the redirect is for. |
| `source_entry` | The entry that moved, when the redirect was created automatically. Empty for manual redirects. |
| `hits`, `last_hit_at` | Computed, read-only, added to the sidebar only when hits are on. Never saved with the entry. |

The entry's site is the redirect's site, and its published state turns it on or off.

## How redirects are followed

Middleware in the `statamic.web` group only looks up a redirect when the response is a 404 for a `GET` or `HEAD`
request, so a live page always wins. The source is matched exactly, ignoring a trailing slash, in the site the request
belongs to. The query string is passed on unless the destination has its own. Unpublished redirects, destinations that
no longer exist or are not published, and redirects to the same URL give the normal 404.

## Automatic redirects

When an entry in a routable collection is saved or its collection tree is saved, the URIs of that collection, and of
collections mounted on its entries, are compared before and after. For every published entry whose URI changed:

- an automatic redirect is created from the old URI to `entry::{id}`, with `source_entry` set. Pointing at the entry
  means renaming it again never creates a chain: old redirects follow it to its current URL;
- automatic redirects from the new URI are deleted when they came from the same entry (it moved back), or when the
  entry is published (it took over the URL). A draft does not take over a redirect that still works;
- the old URL is cleared from the static cache.

Child pages and mounted collections are included. Entries that were not published, the redirects collection and
excluded collections are skipped. Manual redirects (no `source_entry`) are never changed or deleted. When an entry is
deleted, every redirect pointing to it is unpublished, so an editor can point it at a replacement page.

Statamic can leave child page URIs stale in its index after a parent is renamed (its Blink cache holds the old
URIs). The comparison recalculates the URIs of the affected entries without that cache, which also corrects the index.

## Hits

Hits are stored in one JSON file keyed by redirect ID (`hits`, `last_hit_at`), written after the response is sent
under an exclusive lock. It lives in `storage/`, so it is not in git and survives zero-downtime deploys that share
`storage/`. It is lost when moving server unless `storage/app` is copied. The numbers are informational only.
Editing a redirect keeps its count; deleting it removes it.

## Search

Redirect entries are content, so indexes with `searchables` of `all` or `content` include them. Leave them out of
front-end indexes with the package filter:

```php
'default' => [
    'driver' => 'local',
    'searchables' => 'content',
    'filter' => \MityDigital\FuseUtilities\SearchFilters\ExcludeRedirectsFilter::class,
],
```

## Rules

- Never add a route or a tree to the redirects collection, and never nest redirects: each redirect holds its full path.
- Do not create automatic redirects by hand. Create manual redirects in the collection with `source_entry` left empty.
- Do not store hits on the entry or read the hits file directly: use the computed `hits` and `last_hit_at` values.
