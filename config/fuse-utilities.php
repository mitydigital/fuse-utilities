<?php

return [
    'blade' => [
        'render_comments' => (bool) env('RENDER_BLADE_COMMENTS', env('APP_ENV', 'production') !== 'production'),
    ],

    'image' => [
        'default_width' => 350,

        'breakpoints' => [
            'sm' => 640,
            'md' => 768,
            'lg' => 1024,
            'xl' => 1280,
            '2xl' => 1536,
        ],

        'default_fit' => 'crop_focal',
        'densities' => [1, 2],
    ],

    'redirects' => [
        /*
         * The collection that holds redirects. Redirects are off until it exists:
         * run `php please fuse:install-redirects` to create it.
         */
        'collection' => 'redirects',

        /*
         * Collections whose renamed or moved entries do not get a redirect.
         */
        'exclude_collections' => [],

        /*
         * Count how often each redirect is followed, in a JSON file outside of git.
         */
        'hits' => [
            'enabled' => true,
            'path' => storage_path('app/fuse-utilities/redirect-hits.json'),
        ],
    ],
];
