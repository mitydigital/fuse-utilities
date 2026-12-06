<?php

namespace MityDigital\FuseUtilities\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use MityDigital\FuseUtilities\Support\Redirects;
use Statamic\Facades\Site;

/**
 * A redirect's source: a site-relative path that is not a live page and is not the redirect's own destination.
 *
 * In a blueprint: 'new MityDigital\FuseUtilities\Rules\IsRedirectSourceRule({site})'
 */
class IsRedirectSourceRule implements DataAwareRule, ValidationRule
{
    /**
     * @var array<string, mixed>
     */
    protected array $data = [];

    public function __construct(protected ?string $site = null) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $redirects = app(Redirects::class);

        if (! is_string($value) || ! $redirects->isValidSourcePath($value)) {
            $fail('fuse-utilities::strings.redirect_source_format')->translate();

            return;
        }

        $site = $this->site ?: Site::default()->handle();

        if ($redirects->liveEntryAt($value, $site)) {
            $fail('fuse-utilities::strings.redirect_source_live')->translate(['path' => $value]);

            return;
        }

        $destination = data_get($this->data, 'redirect.url');

        if (is_string($destination) && $redirects->destinationPath($destination, $site) === $value) {
            $fail('fuse-utilities::strings.redirect_source_self')->translate();
        }
    }
}
