<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cache Settings
    |--------------------------------------------------------------------------
    |
    | Caching is optional and disabled by default: decoding a typical icon set
    | is cheaper than a cache round trip. Enable it only for very large sets.
    | Cache entries are stored per icon type and are versioned with the source
    | file's modification time and size, so publishing a new file invalidates
    | them automatically.
    |
    */
    'cache'     => [
        'key'     => 'svg_icons.icons',
        'enabled' => env('SVG_ICONS_CACHE_ENABLED', false),
        'ttl'     => env('SVG_ICONS_CACHE_TTL', 2592000), // 30 days
    ],


    /*
    |--------------------------------------------------------------------------
    | Icon Sets
    |--------------------------------------------------------------------------
    |
    | Every key is an icon type (letters, numbers, underscores or hyphens).
    | A string value is the path of a JSON file ({"icon-name": "<path .../>"}).
    | Use null to resolve the file automatically: first the published copy in
    | public/vendor/icons/{type}.json, then the bundled copy shipped with the
    | package. A configured path that does not exist also falls back to the
    | bundled copy.
    |
    */
    'path'      => [
        'solid'   => null,
        'outline' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Component View
    |--------------------------------------------------------------------------
    |
    | Optional view used by <x-icon>. It receives the sanitized icon markup as
    | $path plus the usual component data. If the view does not exist, the
    | built-in "icon::svg" view is used.
    |
    */
    'component' => 'components.icon',

    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    |
    | Icon files may be published and edited by users, so their markup is
    | treated as untrusted. With "sanitize" enabled (recommended) only plain
    | shape elements and presentation attributes survive; anything else makes
    | that single icon unavailable and is logged. Disable it only when every
    | icon file is fully trusted.
    |
    | max_file_size: largest icon JSON file that will be read, in bytes.
    | max_icon_size: largest markup of a single icon, in bytes.
    |
    */
    'security'  => [
        'sanitize'      => true,
        'max_file_size' => 2097152, // 2 MB
        'max_icon_size' => 32768,   // 32 KB
    ],
];
