<?php

namespace MityDigital\FuseUtilities\SearchFilters;

use MityDigital\FuseUtilities\Support\Redirects;
use Statamic\Contracts\Entries\Entry;

/**
 * Keeps redirect entries out of a search index: 'filter' => ExcludeRedirectsFilter::class
 */
class ExcludeRedirectsFilter
{
    public function __construct(protected Redirects $redirects) {}

    public function handle(mixed $item): bool
    {
        return ! ($item instanceof Entry && $this->redirects->isRedirect($item));
    }
}
