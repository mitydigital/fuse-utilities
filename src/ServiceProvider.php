<?php

namespace MityDigital\FuseUtilities;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use MityDigital\FuseUtilities\Console\Commands\GenerateTailwindCommand;
use MityDigital\FuseUtilities\Console\Commands\InstallRedirectsCommand;
use MityDigital\FuseUtilities\Contracts\ImageUrlGenerator;
use MityDigital\FuseUtilities\Fieldtypes\SettingsFeatures;
use MityDigital\FuseUtilities\Http\Middleware\HandleRedirects;
use MityDigital\FuseUtilities\Listeners\PreventDeletingMountsListener;
use MityDigital\FuseUtilities\Listeners\RedirectsListener;
use MityDigital\FuseUtilities\Support\Bard;
use MityDigital\FuseUtilities\Support\Dialog;
use MityDigital\FuseUtilities\Support\Forms;
use MityDigital\FuseUtilities\Support\Image;
use MityDigital\FuseUtilities\Support\RedirectHits;
use MityDigital\FuseUtilities\Support\Redirects;
use MityDigital\FuseUtilities\Support\RedirectTracker;
use MityDigital\FuseUtilities\Support\Scripts;
use MityDigital\FuseUtilities\Support\StatamicImageUrlGenerator;
use MityDigital\FuseUtilities\Support\StructuredMetadata;
use MityDigital\FuseUtilities\Support\Theme;
use Statamic\Contracts\Entries\Entry;
use Statamic\Events\EntryDeleting;
use Statamic\Facades\Collection;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    protected $commands = [
        GenerateTailwindCommand::class,
        InstallRedirectsCommand::class,
    ];

    protected $fieldtypes = [
        SettingsFeatures::class,
    ];

    protected $listen = [
        EntryDeleting::class => [
            PreventDeletingMountsListener::class,
        ],
    ];

    protected $subscribe = [
        RedirectsListener::class,
    ];

    protected $middlewareGroups = [
        'statamic.web' => [
            HandleRedirects::class,
        ],
    ];

    protected $publishables = [
        __DIR__.'/../resources/assets' => '',
    ];

    protected $vite = [
        'input' => [
            'resources/js/cp.js',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    public function register()
    {
        $this->bootSupport();
    }

    public function bootAddon()
    {
        $this->publishes([
            __DIR__.'/../resources/assets' => public_path('vendor/fuse-utilities/'),
        ], 'fuse-utilities-assets');

        $this->publishes([
            __DIR__.'/../resources/fieldsets' => resource_path('fieldsets/vendor/fuse-utilities'),
        ], 'fuse-utilities-fieldsets');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/fuse-utilities'),
        ], 'fuse-utilities-views');

        $this->bootBlade();
        $this->bootRedirects();
    }

    protected function bootBlade()
    {
        Blade::directive('comment', function (?string $expression): string {
            if (blank($expression)) {
                return "<?php if (config('fuse-utilities.blade.render_comments')): ?>";
            }

            return "<?php if (config('fuse-utilities.blade.render_comments')) {
                echo '<!-- '.str_replace('--', '—', e((string) {$expression})).' -->';
            } ?>";
        });

        Blade::directive('endcomment', function (): string {
            return '<?php endif; ?>';
        });
    }

    /**
     * Hit counts are read from their own file, so they are computed values and never saved with the redirect.
     */
    protected function bootRedirects()
    {
        $handle = $this->app->make(Redirects::class)->collectionHandle();

        Collection::computed($handle, 'hits', function (Entry $redirect): ?int {
            $hits = $this->app->make(RedirectHits::class);

            return $hits->isEnabled() && $redirect->id() ? $hits->get($redirect->id())['hits'] : null;
        });

        Collection::computed($handle, 'last_hit_at', function (Entry $redirect): ?string {
            $hits = $this->app->make(RedirectHits::class);
            $lastHitAt = $hits->isEnabled() && $redirect->id() ? $hits->get($redirect->id())['last_hit_at'] : null;

            return $lastHitAt
                ? Carbon::parse($lastHitAt)->setTimezone(config('statamic.system.display_timezone') ?? config('app.timezone'))->format('j M Y, g:ia')
                : null;
        });
    }

    protected function bootSupport()
    {
        $this->app->bind(ImageUrlGenerator::class, StatamicImageUrlGenerator::class);
        $this->app->scoped(Bard::class);
        $this->app->scoped(Dialog::class);
        $this->app->scoped(Forms::class);
        $this->app->scoped(Image::class);
        $this->app->scoped(Redirects::class);
        $this->app->scoped(RedirectHits::class);
        $this->app->scoped(RedirectTracker::class);
        $this->app->scoped(Scripts::class);
        $this->app->scoped(StructuredMetadata::class);
        $this->app->scoped(Theme::class);
    }
}
