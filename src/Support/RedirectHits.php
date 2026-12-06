<?php

namespace MityDigital\FuseUtilities\Support;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

use function Illuminate\Support\defer;

/**
 * Counts how often each redirect is followed, in a JSON file in storage so that it never touches git.
 * Writes hold an exclusive lock and replace the file in one step, so simultaneous hits are not lost.
 */
class RedirectHits
{
    public function isEnabled(): bool
    {
        return (bool) config('fuse-utilities.redirects.hits.enabled', true);
    }

    public function path(): string
    {
        return (string) config('fuse-utilities.redirects.hits.path', storage_path('app/fuse-utilities/redirect-hits.json'));
    }

    /**
     * Record a hit after the response has been sent.
     */
    public function recordLater(string $redirectId): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        defer(fn () => $this->record($redirectId));
    }

    public function record(string $redirectId, ?Carbon $at = null): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->update(function (array $hits) use ($redirectId, $at): array {
            $hits[$redirectId] = [
                'hits' => (int) ($hits[$redirectId]['hits'] ?? 0) + 1,
                'last_hit_at' => ($at ?? Carbon::now())->toIso8601String(),
            ];

            return $hits;
        });
    }

    /**
     * @return array{hits: int, last_hit_at: ?string}
     */
    public function get(string $redirectId): array
    {
        $hit = $this->read()[$redirectId] ?? [];

        return [
            'hits' => (int) ($hit['hits'] ?? 0),
            'last_hit_at' => $hit['last_hit_at'] ?? null,
        ];
    }

    public function forget(string $redirectId): void
    {
        if (! File::exists($this->path())) {
            return;
        }

        $this->update(function (array $hits) use ($redirectId): array {
            unset($hits[$redirectId]);

            return $hits;
        });
    }

    /**
     * @return array<string, array{hits: int, last_hit_at: string}>
     */
    protected function read(): array
    {
        if (! File::exists($this->path())) {
            return [];
        }

        $hits = json_decode((string) File::get($this->path()), true);

        return is_array($hits) ? $hits : [];
    }

    /**
     * @param  Closure(array<string, array{hits: int, last_hit_at: string}>): array<string, array{hits: int, last_hit_at: string}>  $callback
     */
    protected function update(Closure $callback): void
    {
        $path = $this->path();

        File::ensureDirectoryExists(dirname($path));

        $lock = fopen($path.'.lock', 'c');

        if ($lock === false) {
            return;
        }

        try {
            flock($lock, LOCK_EX);

            $temporary = $path.'.'.uniqid('', true).'.tmp';

            File::put($temporary, json_encode($callback($this->read()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            rename($temporary, $path);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
